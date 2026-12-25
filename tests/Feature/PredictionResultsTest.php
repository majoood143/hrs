<?php

namespace Tests\Feature;

use App\Filament\Forms\ViewFormInsights;
use App\Filament\Forms\ViewPredictionResults;
use App\Models\RaceResult;
use App\Services\Forms\PredictionResults;
use App\Services\Forms\PredictionResultsPdf;
use Filament\Facades\Filament;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Packstub\FormBuilder\Models\Form;
use Packstub\FormBuilder\Models\FormSubmission;
use Tests\Concerns\FakesRacingSource;
use Tests\Concerns\MakesOrderForms;
use Tests\TestCase;

/**
 * The entries of a race prediction form ranked by the official results. In the faked source every race
 * has the results of 9178 (3216 won, 3825 second, 3125 third) except 10005, which says it has results
 * but lists none.
 */
class PredictionResultsTest extends TestCase
{
    use FakesRacingSource;
    use MakesOrderForms;

    private bool $allowed = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareFormSite();
        (require database_path('migrations/2026_12_25_000001_create_race_results_table.php'))->up();
        config(['racing.base_url' => 'http://racing.test']);
        $this->fakeRacingSource();
        Carbon::setTestNow('2026-10-17 14:00:00');

        Gate::before(fn () => $this->allowed);
        $this->actingAs(new class(['name' => 'Admin', 'email' => 'admin@example.com']) extends Authenticatable
        {
            protected $guarded = [];
        });
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_points_follow_the_finishing_place(): void
    {
        $form = $this->predictionForm(['race_1' => 1, 'race_2' => 2]);
        // 14 and 15 dead-heated for fourth; 99 did not run
        $this->saved(1, [11 => 1, 12 => 2, 13 => 3, 14 => 4, 15 => 4, 16 => 5, 17 => 6]);

        foreach ([11, 12, 13, 14, 15, 16, 17, 99] as $horse) {
            $this->entry($form, "Horse {$horse}", ['race_1' => (string) $horse, 'race_2' => '11']);
        }

        $rows = collect($this->results()->ranking($form))->keyBy('name');

        $this->assertSame(
            ['Horse 11' => 5, 'Horse 12' => 4, 'Horse 13' => 3, 'Horse 14' => 2, 'Horse 15' => 2, 'Horse 16' => 1, 'Horse 17' => 0, 'Horse 99' => 0],
            $rows->map(fn (array $row) => $row['points']['race_1'])->sortKeys()->all(),
        );
        // no result yet: no points, and nothing in the total
        $this->assertNull($rows['Horse 11']['points']['race_2']);
        $this->assertSame(5, $rows['Horse 11']['total']);
        $this->assertSame(1, $this->results()->finished($form));
    }

    public function test_level_entries_rank_by_winners_picked_then_by_who_came_first(): void
    {
        $form = $this->predictionForm(['race_1' => 1, 'race_2' => 2]);
        $this->saved(1, [11 => 1, 12 => 2, 13 => 3, 14 => 4, 16 => 5]);
        $this->saved(2, [21 => 1, 22 => 2, 23 => 3, 24 => 4, 26 => 5]);

        $this->entry($form, 'Late', ['race_1' => '12', 'race_2' => '24'], '2026-10-16 12:00:00');
        $this->entry($form, 'Early', ['race_1' => '14', 'race_2' => '22'], '2026-10-16 09:00:00');
        $this->entry($form, 'Winner picked', ['race_1' => '11', 'race_2' => '26'], '2026-10-16 15:00:00');
        $this->entry($form, 'Best', ['race_1' => '11', 'race_2' => '22'], '2026-10-16 16:00:00');

        $rows = $this->results()->ranking($form);

        $this->assertSame(['Best', 'Winner picked', 'Early', 'Late'], array_column($rows, 'name'));
        $this->assertSame([9, 6, 6, 6], array_column($rows, 'total'));
        $this->assertSame([1, 2, 3, 4], array_column($rows, 'rank'));
    }

    public function test_renamed_name_and_mobile_fields_are_still_found(): void
    {
        $form = $this->predictionForm(['race_1' => 1], name: 'full_name', mobile: 'phone_number');
        $form->submissions()->create(['data' => ['full_name' => 'Ali', 'phone_number' => '91234567', 'race_1' => '11']]);

        $row = $this->results()->ranking($form)[0];

        $this->assertSame(['Ali', '91234567'], [$row['name'], $row['mobile']]);
    }

    public function test_the_command_saves_each_finished_race_once(): void
    {
        $this->predictionForm(['race_1' => 10005, 'race_2' => 10030])->update(['closes_at' => '2026-10-17 09:00:00', 'is_active' => false]);
        $this->predictionForm(['race_2' => 10030], slug: 'same-race');
        $this->predictionForm(['race_1' => 9000], slug: 'old', date: '2026-10-09');
        $this->predictionForm(['race_1' => 9001], slug: 'tomorrow', date: '2026-10-18');

        $this->artisan('forms:race-results')->assertSuccessful();

        // 10005 lists no places yet, 9000 is older than a week and 9001 is still to run
        $this->assertSame([10030], RaceResult::pluck('race_id')->all());
        $places = RaceResult::sole()->places;
        $this->assertSame([1, 2, 3], [$places[3216], $places[3825], $places[3125]]);

        // saved: not asked for again, and not replaced
        RaceResult::sole()->update(['places' => [1 => 1]]);
        $this->artisan('forms:race-results')->assertSuccessful();
        $this->assertSame([1 => 1], RaceResult::sole()->places);
    }

    public function test_the_page_ranks_the_entries_and_a_search_keeps_their_rank(): void
    {
        $form = $this->predictionForm(['race_1' => 1, 'race_2' => 2]);
        $this->saved(1, [11 => 1, 12 => 2]);
        $this->entry($form, 'Salim', ['race_1' => '12', 'race_2' => '11']);
        $this->entry($form, 'Ali', ['race_1' => '11', 'race_2' => '11']);

        Livewire::test(ViewPredictionResults::class, ['record' => $form->getRouteKey()])
            ->assertSuccessful()
            ->assertSee(__('admin_race_predictions.results.finished', ['done' => 1, 'total' => 2]))
            ->assertSeeInOrder(['Ali', 'Salim'])
            ->searchTable('sali')
            ->assertSee('Salim')
            ->assertDontSee('Ali</', false)
            ->assertTableColumnStateSet('rank', 2, (string) $form->submissions()->firstWhere('data->name', 'Salim')->id);

        app()->setLocale('ar');
        Livewire::test(ViewPredictionResults::class, ['record' => $form->getRouteKey()])
            ->assertSuccessful()
            ->assertSee('نتائج المتوقعين');
    }

    public function test_refresh_replaces_a_corrected_result_even_on_an_old_form(): void
    {
        $form = $this->predictionForm(['race_1' => 9000], date: '2026-04-02');
        $this->saved(9000, [3825 => 1, 3216 => 2]);
        $this->entry($form, 'Ali', ['race_1' => '3216']);
        $this->assertSame(4, $this->results()->ranking($form)[0]['total']);

        Livewire::test(ViewPredictionResults::class, ['record' => $form->getRouteKey()])
            ->callAction('refreshResults')
            ->assertNotified(__('admin_race_predictions.results.refreshed'));

        $this->assertSame(5, $this->results()->ranking($form)[0]['total']);
    }

    public function test_refresh_keeps_what_is_saved_when_the_source_has_nothing_to_give(): void
    {
        $form = $this->predictionForm(['race_1' => 10005]);
        $this->saved(10005, [11 => 1]);

        $this->assertSame(0, $this->results()->refresh($form));
        $this->assertSame([11 => 1], RaceResult::sole()->places);

        $this->replaceRacingFake(fn () => Http::response('down', 500));
        Livewire::test(ViewPredictionResults::class, ['record' => $form->getRouteKey()])
            ->callAction('refreshResults')
            ->assertNotified(__('admin_race_predictions.editor.unavailable'));
        $this->artisan('forms:race-results')->assertSuccessful(); // already saved: nothing to ask

        $this->assertSame([11 => 1], RaceResult::sole()->places);
    }

    public function test_only_who_may_view_a_prediction_form_opens_the_page(): void
    {
        $other = $this->makeForm();
        $this->assertTrue(ViewFormInsights::canAccess(['record' => $other]));
        $this->assertFalse(ViewPredictionResults::canAccess(['record' => $other]));
        Livewire::test(ViewPredictionResults::class, ['record' => $other->getRouteKey()])->assertForbidden();

        $form = $this->predictionForm(['race_1' => 1]);
        $this->assertTrue(ViewPredictionResults::canAccess(['record' => $form]));

        $this->allowed = false;
        Livewire::test(ViewPredictionResults::class, ['record' => $form->getRouteKey()])->assertForbidden();
    }

    public function test_the_pdf_hides_mobile_numbers_unless_asked_for_in_full(): void
    {
        $form = $this->predictionForm(['race_1' => 1, 'race_2' => 2]);
        $this->saved(1, [11 => 1]);
        $entry = $this->entry($form, 'Ali', ['race_1' => '11', 'race_2' => '11']);
        $entry->update(['data' => ['mobile' => '+968 9123 4567'] + $entry->data]);
        $pdf = app(PredictionResultsPdf::class);

        $document = $pdf->document($form, fullNumbers: false);
        $this->assertSame([['1', 'Ali', '9•••••67', '5', '–', '5']], $document->rows());
        $this->assertCount(6, $document->headings);
        $this->assertSame('1 of 2', $document->facts[__('admin_race_predictions.results.pdf.finished')]);
        $this->assertSame('+968 9123 4567', $pdf->document($form, fullNumbers: true)->rows()[0][2]);

        $this->assertSame(['9•••••67', '9•••••67', '•••••', ''], array_map(PredictionResultsPdf::mask(...), ['91234567', '٩١٢٣٤٥٦٧', '123', '']));
    }

    public function test_the_page_downloads_the_pdf_in_the_language_picked(): void
    {
        $form = $this->predictionForm(['race_1' => 1]);
        $this->entry($form, 'Ali', ['race_1' => '11']);

        foreach (['en', 'ar'] as $locale) {
            Livewire::test(ViewPredictionResults::class, ['record' => $form->getRouteKey()])
                ->callAction('downloadPdf', ['language' => $locale, 'full_numbers' => false])
                ->assertHasNoActionErrors()
                ->assertFileDownloaded("predictions-results-2026-10-17-{$locale}.pdf");
        }
    }

    private function results(): PredictionResults
    {
        return app(PredictionResults::class);
    }

    /** @param  array<string, int>  $races  field key => race id */
    private function predictionForm(array $races, string $slug = 'predictions', string $date = '2026-10-17', string $name = 'name', string $mobile = 'mobile'): Form
    {
        $fields = [$this->fieldItem('text', $name, 'Name'), $this->fieldItem('phone', $mobile, 'Mobile')];

        foreach ($races as $key => $raceId) {
            $fields[] = $this->fieldItem('race_winner', $key, "Race {$key} - R48 - 1600M", true, ['race_date' => $date, 'race_id' => $raceId, 'choices' => []]);
        }

        return Form::create(['name' => ['en' => 'Predictions', 'ar' => 'توقعات'], 'slug' => $slug, 'fields' => $fields, 'settings' => ['min_seconds' => 0]]);
    }

    /** @param  array<int, int>  $places */
    private function saved(int $raceId, array $places): void
    {
        RaceResult::create(['race_id' => $raceId, 'race_date' => '2026-10-17', 'places' => $places]);
    }

    /** @param  array<string, string>  $picks */
    private function entry(Form $form, string $name, array $picks, string $at = '2026-10-16 10:00:00'): FormSubmission
    {
        $entry = $form->submissions()->make(['data' => ['name' => $name, 'mobile' => '9'.random_int(1000000, 9999999)] + $picks]);
        $entry->forceFill(['created_at' => $at])->save();

        return $entry;
    }
}
