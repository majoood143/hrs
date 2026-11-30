<?php

namespace Tests\Feature\Api\V1;

use App\Enums\StableRole;
use App\Models\BookingSlot;
use App\Models\Stable;
use App\Models\User;
use App\Services\Stables\SlotGenerator;
use App\Services\Stables\StableTeam;
use Illuminate\Support\Carbon;
use Tests\Concerns\PreparesStableBookings;
use Tests\TestCase;

/**
 * A stable's team in the app's My stable: people the owner added (manager, front desk / trainer)
 * sign in with their phone and run the bookings, but the server never sends them the money (the
 * stable's share, commission, balance, income) nor lets them do what their role does not allow.
 * "Now" is Sunday 2026-10-04 09:30 in Muscat; the stable opens Tuesdays at 10:00.
 */
class OwnerTeamTest extends TestCase
{
    use PreparesStableBookings;

    private User $owner;

    private Stable $stable;

    private BookingSlot $slot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareStableBookings(['enabled_gateways' => ['demo'], 'sms.driver' => 'demo', 'module_pos_enabled' => true]);
        (require database_path('migrations/2026_09_11_145142_create_personal_access_tokens_table.php'))->up();
        (require database_path('migrations/2026_10_13_120000_create_mobile_announcements_table.php'))->up();
        (require database_path('migrations/2026_11_30_000001_add_stable_pos.php'))->up();
        Carbon::setTestNow('2026-10-04 05:30:00');

        $this->owner = $this->makeOwner();
        $this->stable = $this->makeStable($this->owner, ['slug' => 'desert-riders']);
        $this->stable->forceFill(['pos_enabled' => true, 'booking_settings' => ['payment_options' => ['at_stable']]])->save();
        $offering = $this->makeOffering($this->stable, ['max_riders' => 3]);
        $this->makeFee('percentage', 5.0);
        app(SlotGenerator::class)->sync($this->makeSchedule($offering, [2], ['10:00']));
        $this->slot = BookingSlot::query()->where('date', '2026-10-06')->sole();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function as(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    /** Added by the owner, then signed in with the code sent to their phone. */
    private function member(StableRole $role, string $phone): string
    {
        app(StableTeam::class)->add($this->stable, 'Hamad '.$role->value, $phone, $role->value.'@example.com', $role, $this->owner);
        $this->app['auth']->forgetGuards();
        $code = $this->postJson('/api/v1/owner/auth/request', ['phone' => $phone, 'channel' => 'sms'])->assertOk()->json('demo_code');

        return $this->postJson('/api/v1/owner/auth/verify', ['phone' => $phone, 'code' => $code])
            ->assertOk()
            ->assertJsonPath('owner.stables.0.role', $role->value)
            ->assertJsonPath('owner.stables.0.permissions', $role->permissions())
            ->json('token');
    }

    private function ownerToken(): string
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/v1/owner/auth/login', ['email' => 'owner@example.com', 'password' => 'secret-password'])->assertOk()->json('token');
    }

    private function customerBooks(string $phone = '92223333'): string
    {
        $this->app['auth']->forgetGuards();
        $code = $this->postJson('/api/v1/auth/request', ['phone' => $phone, 'channel' => 'sms'])->json('demo_code');
        $token = $this->postJson('/api/v1/auth/verify', ['phone' => $phone, 'code' => $code])->json('token');

        return $this->as($token)->postJson("/api/v1/bookings/slots/{$this->slot->id}", [
            'name' => 'Aisha',
            'payment_option' => 'at_stable',
            'riders' => [['name' => 'Rider 1', 'age' => 12, 'level' => 'beginner']],
        ])->assertCreated()->json('data.reference');
    }

    public function test_front_desk_staff_run_the_bookings_without_seeing_the_money(): void
    {
        $reference = $this->customerBooks();
        $staff = $this->member(StableRole::Staff, '92001122');
        $base = '/api/v1/owner/stables/desert-riders';

        $this->as($staff)->getJson($base)->assertOk()
            ->assertJsonPath('today', '2026-10-04')
            ->assertJsonPath('this_month.stable_share', null)
            ->assertJsonPath('this_month.commission', null)
            ->assertJsonPath('this_month.profit', null)
            ->assertJsonPath('balance', null)
            ->assertJsonPath('commission_rate', null);
        $this->as($this->ownerToken())->getJson($base)->assertOk()->assertJsonPath('balance.direction', 'settled');

        $this->as($staff)->getJson("{$base}/bookings/{$reference}")->assertOk()
            ->assertJsonPath('data.total.amount', '16.538')
            ->assertJsonPath('data.stable_share', null)
            ->assertJsonPath('data.commission', null)
            ->assertJsonPath('data.can_cancel', false);
        $this->as($staff)->getJson("/api/v1/owner/check-in/{$reference}")->assertOk()->assertJsonPath('data.stable_share', null);
        $this->as($staff)->getJson("{$base}/slots")->assertOk();

        $refused = [
            ['get', "{$base}/income", []],
            ['post', "{$base}/bookings/{$reference}/cancel", ['reason' => 'Closed']],
            ['post', "{$base}/slots/{$this->slot->id}/close", []],
            ['post', "{$base}/closures", ['starts_on' => '2026-10-20', 'ends_on' => '2026-10-20']],
            ['get', "{$base}/pos", []],
            ['get', "{$base}/pos/sales", []],
        ];

        foreach ($refused as [$method, $url, $body]) {
            $this->as($staff)->json($method, $url, $body)->assertForbidden()->assertJsonPath('code', 'not_allowed');
        }

        $this->assertSame('confirmed', $this->stable->bookings()->sole()->status->value);
        $this->assertTrue($this->slot->fresh()->is_open);
    }

    public function test_a_manager_runs_the_day_and_the_desk_but_cannot_refund_or_see_the_split(): void
    {
        $reference = $this->customerBooks();
        $manager = $this->member(StableRole::Manager, '92001133');
        $base = '/api/v1/owner/stables/desert-riders';

        $this->as($manager)->getJson("{$base}/income")->assertForbidden()->assertJsonPath('code', 'not_allowed');
        $this->as($manager)->getJson($base)->assertOk()->assertJsonPath('this_month.stable_share', null)->assertJsonPath('balance', null);
        $this->as($manager)->postJson("{$base}/closures", ['starts_on' => '2026-10-20', 'ends_on' => '2026-10-20'])->assertCreated();
        $this->as($manager)->postJson("{$base}/bookings/{$reference}/cancel", ['reason' => 'The horse is lame'])->assertOk()
            ->assertJsonPath('data.status.value', 'cancelled');

        $this->as($manager)->getJson("{$base}/pos/quote?slot_id={$this->slot->id}&riders=1")->assertOk()
            ->assertJsonPath('total.amount', '15.750')
            ->assertJsonPath('commission', null);
        $this->as($this->ownerToken())->getJson("{$base}/pos/quote?slot_id={$this->slot->id}&riders=1")->assertOk()
            ->assertJsonPath('commission.amount', '1.500');

        $number = $this->as($manager)->postJson("{$base}/pos/sales", [
            'slot_id' => $this->slot->id,
            'riders' => ['Omar'],
            'name' => 'Khalid Al Balushi',
            'phone' => '92345678',
            'payments' => [['method' => 'cash', 'amount' => '15.750']],
        ])->assertCreated()
            ->assertJsonPath('data.sold_by', 'Hamad manager')
            ->assertJsonPath('data.can_refund', false)
            ->json('data.number');

        $this->as($manager)->getJson("{$base}/pos/sales")->assertOk()
            ->assertJsonPath('totals.sales.amount', '15.750')
            ->assertJsonPath('totals.commission', null)
            ->assertJsonPath('totals.stable_share', null);
        $this->as($manager)->postJson("{$base}/pos/sales/{$number}/refund", ['reason' => 'Changed their mind'])
            ->assertForbidden()->assertJsonPath('code', 'not_allowed');
        $this->as($this->ownerToken())->getJson("{$base}/pos/sales")->assertOk()
            ->assertJsonPath('data.0.can_refund', true)
            ->assertJsonPath('totals.commission.amount', '1.500');
    }

    public function test_removing_a_member_ends_their_access_at_once(): void
    {
        $staff = $this->member(StableRole::Staff, '92001122');
        $this->as($staff)->getJson('/api/v1/owner/stables/desert-riders')->assertOk();

        app(StableTeam::class)->remove($this->stable, User::query()->where('phone', '96892001122')->sole(), $this->owner);

        // in no stable any more: signed out of the app too
        $this->as($staff)->getJson('/api/v1/owner/stables/desert-riders')->assertUnauthorized();
    }

    public function test_the_owner_runs_the_team_from_the_app(): void
    {
        $owner = $this->ownerToken();
        $team = '/api/v1/owner/stables/desert-riders/team';

        $this->as($owner)->getJson($team)->assertOk()
            ->assertJsonPath('roles.1.value', 'manager')
            ->assertJsonPath('data.0.role.value', 'owner')
            ->assertJsonPath('data.0.is_me', true)
            ->assertJsonCount(1, 'data');

        $this->as($owner)->withHeaders(['Accept-Language' => 'ar'])->postJson($team, ['name' => 'Hamad', 'phone' => '12', 'email' => 'nope', 'role' => 'boss'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'role'])
            ->assertJsonPath('errors.role.0', fn (string $m) => ! preg_match('/[A-Za-z]/', $m));
        $this->as($owner)->postJson($team, ['name' => 'Hamad', 'phone' => '12', 'email' => 'hamad@example.com', 'role' => 'staff'])
            ->assertUnprocessable()->assertJsonValidationErrors('phone');

        $id = $this->as($owner)->postJson($team, ['name' => 'Hamad Al Rawahi', 'phone' => '9200 1122', 'email' => 'hamad@example.com', 'role' => 'staff'])
            ->assertCreated()
            ->assertJsonPath('data.phone', '96892001122')
            ->assertJsonPath('data.role.value', 'staff')
            ->assertJsonPath('data.is_me', false)
            ->json('data.id');

        $this->as($owner)->postJson("{$team}/{$id}", ['role' => 'manager'])->assertOk()->assertJsonPath('data.role.value', 'manager');
        $this->as($owner)->postJson("{$team}/{$this->owner->id}", ['role' => 'staff'])->assertUnprocessable()->assertJsonValidationErrors('role');

        // a manager cannot touch the team
        $this->app['auth']->forgetGuards();
        $code = $this->postJson('/api/v1/owner/auth/request', ['phone' => '92001122', 'channel' => 'sms'])->json('demo_code');
        $manager = $this->postJson('/api/v1/owner/auth/verify', ['phone' => '92001122', 'code' => $code])->assertOk()->json('token');
        $this->as($manager)->getJson($team)->assertForbidden()->assertJsonPath('code', 'not_allowed');
        $this->as($manager)->deleteJson("{$team}/{$this->owner->id}")->assertForbidden();

        $this->as($owner)->deleteJson("{$team}/{$id}")->assertOk();
        $this->as($owner)->getJson($team)->assertOk()->assertJsonCount(1, 'data');
        $this->as($owner)->deleteJson("{$team}/{$id}")->assertNotFound();
    }
}
