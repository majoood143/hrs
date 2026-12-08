<?php

namespace Tests\Feature;

use App\Enums\StableApprovalStatus;
use App\Filament\Resources\ContentReportResource\Pages\ListContentReports;
use App\Models\ContentReport;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Tests\Concerns\PreparesStableBookings;
use Tests\TestCase;

/** "Report or correct this information" on a stable, from its website page and from the app. */
class StableReportTest extends TestCase
{
    use PreparesStableBookings;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareStableBookings();

        foreach ([
            '2026_11_01_000002_create_content_reports_table',
            '2026_11_19_000001_add_install_id_to_content_reports',
            '2026_12_08_000001_add_phone_to_content_reports',
        ] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
    }

    public function test_the_website_form_needs_the_captcha_and_text_and_changes_nothing_itself(): void
    {
        $stable = $this->makeStable(attributes: ['phone' => '96890000000']);
        $captcha = str_repeat('a', config('filament-captcha.length', 5));
        $page = route('stables.show', $stable->slug);
        $send = fn (array $fields) => $this->withSession(['filament_captcha_code' => $captcha])
            ->post(route('stables.report', $stable->slug), $fields + ['reason' => 'wrong_info', 'details' => 'The phone is now 91234567', 'phone' => '٩١٢٣٤٥٦٧', 'captcha' => $captcha]);

        $this->get($page)->assertOk()->assertSee(__('stables.report.button'));

        $send(['captcha' => 'wrong'])->assertSessionHasErrors('captcha')->assertRedirect($page.'#report');
        $send(['captcha' => ['a']])->assertSessionHasErrors('captcha');
        $send(['details' => ''])->assertSessionHasErrors('details');
        $this->assertSame(0, ContentReport::count());

        $send([])->assertSessionHasNoErrors()->assertRedirect($page.'#report');
        $this->get($page)->assertOk()->assertSee(__('stables.report.sent'));

        $report = ContentReport::sole();
        $this->assertSame(['stables', $stable->id, 'wrong_info', '91234567'], [$report->section, $report->post_id, $report->reason, $report->phone]);
        $this->assertSame('96890000000', $stable->fresh()->phone);

        // the same text again adds nothing, another correction does
        $send([]);
        $send(['details' => 'It opens on Friday too']);
        $this->assertSame(2, ContentReport::count());
    }

    public function test_the_app_sends_corrections_of_visible_stables_only(): void
    {
        $stable = $this->makeStable();
        $report = ['section' => 'stables', 'id' => $stable->id, 'reason' => 'wrong_info', 'details' => 'Moved to Barka', 'phone' => '91234567'];

        $this->postJson('/api/v1/reports', $report)->assertCreated()->assertJson(['message' => __('stables.report.sent')]);
        $this->postJson('/api/v1/reports', ['details' => null] + $report)->assertUnprocessable()->assertJsonValidationErrors('details');

        $hidden = $this->makeStable($this->makeOwner('b@example.com', '96891234568'), ['slug' => 'hidden'], StableApprovalStatus::Pending);
        $this->postJson('/api/v1/reports', ['id' => $hidden->id] + $report)->assertNotFound();
        $this->post(route('stables.report', 'hidden'))->assertNotFound();
        $this->assertSame(1, ContentReport::count());
    }

    public function test_the_admin_list_names_the_stable_and_links_to_it(): void
    {
        $stable = $this->makeStable();
        $report = ContentReport::create(['section' => 'stables', 'post_id' => $stable->id, 'reason' => 'wrong_info', 'details' => 'Moved', 'phone' => '91234567', 'status' => 'open']);
        $gone = ContentReport::create(['section' => 'stables', 'post_id' => 9999, 'reason' => 'other', 'details' => 'x', 'status' => 'open']);

        Gate::before(fn () => true);
        $this->actingAs($this->makeAdminUser());
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->assertStringEndsWith('/stables/'.$stable->slug, (string) $report->adminUrl());
        $this->assertNull($gone->adminUrl());

        Livewire::test(ListContentReports::class)
            ->assertCanSeeTableRecords([$report, $gone])
            ->assertSee($stable->name)
            ->assertSee('91234567');
    }
}
