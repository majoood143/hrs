<?php

namespace Tests\Feature;

use App\Events\PublicPostSubmitted;
use App\Models\Trainer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\PreparesMobileApi;
use Tests\Concerns\PreparesMobileApiDirectory;
use Tests\Concerns\PreparesSiteLayout;
use Tests\TestCase;

/** The website's trainers board, a trainer's page and the "add yourself" form. */
class TrainerWebsiteTest extends TestCase
{
    use PreparesMobileApi;
    use PreparesMobileApiDirectory;
    use PreparesSiteLayout;

    /** @var array<string, int> */
    private array $ids;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareSiteLayout();
        $this->prepareMobileApi();
        $this->prepareDirectoryTables();
        $this->ids = $this->seedLocations();

        Storage::fake('public');
        Event::fake([PublicPostSubmitted::class]);
    }

    public function test_the_board_filters_by_type_and_hides_pending_trainers(): void
    {
        $this->trainer(['en_name' => 'Hamed Flat', 'types' => ['flat_racing']]);
        $this->trainer(['en_name' => 'Said Endurance', 'types' => ['endurance']]);
        $this->trainer(['en_name' => 'Waiting Trainer', 'status' => 'pending']);

        $this->get(route('trainers.index'))
            ->assertOk()
            ->assertSee('Hamed Flat')
            ->assertSee('Said Endurance')
            ->assertDontSee('Waiting Trainer');

        $this->get(route('trainers.index', ['type' => 'endurance']))
            ->assertOk()
            ->assertSee('Said Endurance')
            ->assertDontSee('Hamed Flat');
    }

    public function test_a_trainer_page_links_the_racing_record_only_once_checked(): void
    {
        $checked = $this->trainer(['en_name' => 'Hamed', 'racing_trainer_id' => 77, 'racing_verified' => true]);
        $unchecked = $this->trainer(['en_name' => 'Said', 'racing_trainer_id' => 88]);
        Cache::put('racing:people:trainer:en', [
            ['id' => 77, 'name' => 'HAMED', 'rank' => 4, 'wins' => 12, 'runs' => 40],
            ['id' => 88, 'name' => 'SAID', 'rank' => 9, 'wins' => 5, 'runs' => 51],
        ]);

        $this->get(route('trainers.show', $checked))
            ->assertOk()
            ->assertSee('Hamed')
            ->assertSee(route('racing.profile', ['entity' => 'trainer', 'id' => 77]))
            ->assertSee(__('trainers.insights_title'))
            ->assertSee('#4')
            ->assertSee('30%');

        $this->get(route('trainers.show', $unchecked))
            ->assertOk()
            ->assertDontSee(route('racing.profile', ['entity' => 'trainer', 'id' => 88]))
            ->assertDontSee(__('trainers.insights_title'));

        $this->assertSame(1, $checked->fresh()->views_count);
        $this->get(route('trainers.show', $this->trainer(['status' => 'pending'])))->assertNotFound();
    }

    public function test_the_form_needs_the_captcha_and_leaves_the_racing_link_to_an_admin(): void
    {
        $captcha = str_repeat('a', config('filament-captcha.length', 5));
        $fields = [
            'en_name' => 'Hamed', 'ar_name' => 'حامد', 'types' => ['flat_racing', 'dressage'], 'city_id' => $this->ids['seeb'],
            'contact_number' => '91234567', 'racing_trainer_id' => 77,
        ];

        $this->get(route('trainers.create'))
            ->assertOk()
            ->assertSee(__('trainers.post_page_title'))
            ->assertSee(__('trainers.select_country'))
            ->assertSee(__('trainers.location_hint'))
            ->assertSee('data-location-tree', false)
            ->assertSee('"name":"Seeb"', false);

        $this->withSession(['filament_captcha_code' => $captcha])
            ->post(route('trainers.store'), $fields + ['captcha' => 'wrong'])
            ->assertSessionHasErrors('captcha');

        $this->withSession(['filament_captcha_code' => $captcha])
            ->post(route('trainers.store'), $fields + ['captcha' => $captcha])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('trainers.index'));

        $trainer = Trainer::sole();
        $this->assertSame(['flat_racing', 'dressage'], $trainer->types);
        $this->assertSame('91234567', $trainer->contact_number);
        $this->assertNull($trainer->racing_trainer_id);
        $this->assertNull($trainer->cover_photo);
    }

    /** @param  array<string, mixed>  $values */
    private function trainer(array $values): Trainer
    {
        return Trainer::query()->forceCreate($values + [
            'en_name' => 'Coach', 'ar_name' => 'مدرب', 'types' => ['other'], 'country_id' => $this->ids['oman'],
            'region_id' => $this->ids['muscat'], 'city_id' => $this->ids['seeb'], 'contact_number' => '99887766', 'status' => 'active',
        ]);
    }
}
