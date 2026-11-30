<?php

namespace Tests\Feature;

use App\Enums\StableRole;
use App\Filament\Stable\Pages\Team;
use App\Filament\Stable\Resources\StableBookings\Pages\ListStableBookings;
use App\Models\BookingSlot;
use App\Models\Stable;
use App\Models\User;
use App\Services\Stables\SlotGenerator;
use App\Services\Stables\StableTeam;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\PreparesStableBookings;
use Tests\TestCase;

/**
 * The stable's team in the /stable panel: the owner adds people by phone with a role, and each role
 * opens only its screens (staff: bookings; managers: also the schedule and setup; never the money,
 * the settings or the team). A stable always keeps an owner.
 */
class StableTeamTest extends TestCase
{
    use PreparesStableBookings;

    private User $owner;

    private Stable $stable;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareStableBookings(['sms.driver' => 'demo']);
        (require database_path('migrations/2026_09_11_145142_create_personal_access_tokens_table.php'))->up();
        $this->withoutVite();
        Carbon::setTestNow('2026-10-04 05:30:00');

        $this->owner = $this->makeOwner();
        $this->stable = $this->makeStable($this->owner);
        $offering = $this->makeOffering($this->stable, ['en_name' => 'Pony ride']);
        app(SlotGenerator::class)->sync($this->makeSchedule($offering, [2], ['10:00']));
        $this->book(BookingSlot::query()->firstOrFail(), 2);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function url(string $path = ''): string
    {
        return '/stable/'.$this->stable->slug.$path;
    }

    private function add(StableRole $role, string $phone = '92001122', string $email = 'hamad@example.com'): User
    {
        return app(StableTeam::class)->add($this->stable, 'Hamad Al Rawahi', $phone, $email, $role, $this->owner);
    }

    public function test_the_owner_adds_a_member_who_is_told_by_sms_and_logged(): void
    {
        $this->actingAs($this->owner);
        Filament::setCurrentPanel('stable');
        Filament::setTenant($this->stable);
        Filament::bootCurrentPanel();

        Livewire::test(Team::class)
            ->callTableAction('add', data: ['name' => 'Hamad Al Rawahi', 'phone' => '9200 1122', 'email' => 'hamad@example.com', 'role' => 'manager'])
            ->assertHasNoTableActionErrors();

        $member = User::query()->where('email', 'hamad@example.com')->sole();
        $this->assertSame('96892001122', $member->phone);
        $this->assertTrue($member->isStableOwner());
        $this->assertNotNull($member->phone_verified_at);
        $this->assertSame(StableRole::Manager, $member->stableRole($this->stable->id));
        $this->assertStringContainsString('(Manager)', (string) DB::table('notification_logs')->where('type', 'stable_team')->value('message'));
        $this->assertSame('team_added', DB::table('activity_log')->where('causer_id', $this->owner->id)->latest('id')->value('event'));

        $this->get($this->url('/team'))->assertOk()->assertSee('Hamad Al Rawahi')->assertSee('Manager');
    }

    public function test_each_role_opens_only_its_screens(): void
    {
        $staff = $this->add(StableRole::Staff);
        $manager = $this->add(StableRole::Manager, '92001133', 'manager@example.com');

        $this->actingAs($staff);
        $this->get($this->url())->assertOk()->assertDontSee('Commission');
        $this->get($this->url('/stable-bookings'))->assertOk();
        Filament::setCurrentPanel('stable');
        Filament::setTenant($this->stable);
        Filament::bootCurrentPanel();
        Livewire::test(ListStableBookings::class)->assertTableColumnHidden('commission')->assertTableColumnHidden('stable_share');
        foreach (['/team', '/statement', '/insights', '/booking-settings', '/change-log', '/stable-offerings', '/stable-schedules', '/stable-closures', '/booking-slots'] as $path) {
            $this->assertSame(403, $this->get($this->url($path))->status(), $path);
        }

        $this->get($this->url('/profile'))->assertNotFound(); // Filament hides a tenant profile it may not edit

        $this->flushSession();
        $this->actingAs($manager);
        foreach (['/stable-bookings', '/stable-offerings', '/stable-schedules', '/stable-closures', '/booking-slots'] as $path) {
            $this->assertSame(200, $this->get($this->url($path))->status(), $path);
        }
        foreach (['/team', '/statement', '/insights', '/booking-settings'] as $path) {
            $this->assertSame(403, $this->get($this->url($path))->status(), $path);
        }

        $this->flushSession();
        $this->actingAs($this->owner);
        $this->get($this->url('/stable-bookings'))->assertOk();
        Livewire::test(ListStableBookings::class)->assertTableColumnVisible('commission');
        $this->get($this->url('/statement'))->assertOk();
    }

    public function test_the_team_rules(): void
    {
        $team = app(StableTeam::class);

        // someone with a stable account joins with it (no second account)
        $other = $this->makeOwner('other@example.com', '96892009999');
        $this->assertTrue($team->add($this->stable, 'Ignored', '92009999', 'ignored@example.com', StableRole::Staff)->is($other));
        $this->assertSame(1, User::query()->where('phone', '96892009999')->count());

        $this->assertRefused(fn () => $team->add($this->stable, 'Again', '92009999', 'x@example.com', StableRole::Staff), 'phone', 'already in the team');

        // an admin's number, or an email someone else uses, cannot be taken over
        User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'secret-password', 'type' => 'admin', 'phone' => '96892007777']);
        $this->assertRefused(fn () => $team->add($this->stable, 'A', '92007777', 'new@example.com', StableRole::Staff), 'phone', 'cannot join');
        $this->assertRefused(fn () => $team->add($this->stable, 'B', '92006666', 'admin@example.com', StableRole::Staff), 'email', 'already used');
        $this->assertRefused(fn () => $team->add($this->stable, 'C', '12', 'c@example.com', StableRole::Staff), 'phone');

        // the last owner can neither step down nor leave; with a second owner they can
        $this->assertRefused(fn () => $team->changeRole($this->stable, $this->owner, StableRole::Manager), 'role', 'at least one owner');
        $this->assertRefused(fn () => $team->remove($this->stable, $this->owner), 'role', 'at least one owner');
        $team->changeRole($this->stable, $other, StableRole::Owner);
        $team->remove($this->stable, $this->owner);
        $this->assertNull($this->owner->fresh()->stableRole($this->stable->id));
    }

    private function assertRefused(callable $change, string $field, ?string $says = null): void
    {
        try {
            $change();
            $this->fail('Expected the team change to be refused.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
            if ($says) {
                $this->assertStringContainsString($says, $e->errors()[$field][0]);
            }
        }
    }
}
