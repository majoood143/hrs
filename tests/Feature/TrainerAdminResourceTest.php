<?php

namespace Tests\Feature;

use App\Filament\Resources\TrainerResource\Pages\EditTrainer;
use App\Filament\Resources\TrainerResource\Pages\ListTrainers;
use App\Models\Trainer;
use Filament\Facades\Filament;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\PreparesMobileApi;
use Tests\Concerns\PreparesMobileApiDirectory;
use Tests\TestCase;

/** The admin Trainers screen: Arabic labels, the disciplines and the racing check. */
class TrainerAdminResourceTest extends TestCase
{
    use PreparesMobileApi;
    use PreparesMobileApiDirectory;

    private Trainer $trainer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareMobileApi();
        $this->prepareDirectoryTables();
        $this->withoutVite();
        Storage::fake('public');
        $ids = $this->seedLocations();

        $this->trainer = Trainer::query()->forceCreate([
            'en_name' => 'Hamed Trainer', 'ar_name' => 'حامد المدرب', 'types' => ['flat_racing'],
            'country_id' => $ids['oman'], 'region_id' => $ids['muscat'], 'city_id' => $ids['seeb'],
            'status' => 'pending', 'contact_number' => '+96891234567', 'racing_trainer_id' => 77,
        ]);

        Gate::before(fn () => true);
        $this->actingAs(new class(['name' => 'Admin']) extends Authenticatable
        {
            protected $guarded = [];
        });
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_the_arabic_admin_lists_names_types_and_statuses(): void
    {
        App::setLocale('ar');

        Livewire::test(ListTrainers::class)
            ->assertOk()
            ->assertSee('حامد المدرب')
            ->assertSee('سباقات السرعة')
            ->assertSee('بانتظار الموافقة')
            ->assertDontSee('Hamed Trainer');
    }

    public function test_types_and_the_racing_check_are_saved(): void
    {
        Livewire::test(EditTrainer::class, ['record' => $this->trainer->getKey()])
            ->assertOk()
            ->fillForm(['types' => ['flat_racing', 'endurance'], 'racing_verified' => true, 'status' => 'active'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->trainer->refresh();
        $this->assertSame(['flat_racing', 'endurance'], $this->trainer->types);
        $this->assertSame(77, $this->trainer->verified_racing_id);
    }

    public function test_the_list_switch_changes_the_status_but_not_of_a_pending_post(): void
    {
        $id = (string) $this->trainer->getKey();
        $page = Livewire::test(ListTrainers::class);

        $page->call('updateTableColumnState', 'is_active', $id, true);
        $this->assertSame('pending', $this->trainer->refresh()->status);

        $this->trainer->update(['status' => 'active']);

        $page->call('updateTableColumnState', 'is_active', $id, false);
        $this->assertSame('inactive', $this->trainer->refresh()->status);

        $page->call('updateTableColumnState', 'is_active', $id, true);
        $this->assertSame('active', $this->trainer->refresh()->status);
    }

    public function test_the_status_button_switches_the_status_and_save_keeps_it(): void
    {
        $page = Livewire::test(EditTrainer::class, ['record' => $this->trainer->getKey()])
            ->assertActionHidden('toggleStatus')
            ->callAction('approvePost')
            ->assertFormSet(['status' => 'active'])
            ->assertActionVisible('toggleStatus')
            ->fillForm(['en_name' => 'Unsaved Name'])
            ->callAction('toggleStatus')
            ->assertFormSet(['status' => 'inactive', 'en_name' => 'Unsaved Name']);

        $this->assertSame('inactive', $this->trainer->refresh()->status);
        $this->assertSame('Hamed Trainer', $this->trainer->en_name);

        $page->call('save')->assertHasNoFormErrors();

        $this->trainer->refresh();
        $this->assertSame('inactive', $this->trainer->status);
        $this->assertSame('Unsaved Name', $this->trainer->en_name);
    }
}
