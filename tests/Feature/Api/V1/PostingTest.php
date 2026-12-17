<?php

namespace Tests\Feature\Api\V1;

use App\Events\PublicPostSubmitted;
use App\Models\ContentReport;
use App\Models\Customer;
use App\Models\HorseSalePost;
use App\Models\Jockey;
use App\Models\ToolSalePost;
use App\Models\Trainer;
use App\Models\TransferPost;
use App\Services\WhatsApp\WhatsAppHealth;
use App\Support\Api\PostingLimit;
use App\Support\MobileApp\MobilePosting;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\PreparesMobileApi;
use Tests\Concerns\PreparesMobileApiDirectory;
use Tests\TestCase;
use WallaceMartinss\FilamentEvolution\Models\WhatsappInstance;
use WallaceMartinss\FilamentEvolution\Services\EvolutionClient;

/**
 * Posting from the app: a phone verified by a code (WhatsApp first, SMS as the backup) instead of
 * the website's captcha, then the website's own post creation.
 */
class PostingTest extends TestCase
{
    use PreparesMobileApi;
    use PreparesMobileApiDirectory;

    private const PHONE = '99887766';

    /** @var array<string, int> */
    private array $ids;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareMobileApi();
        $this->prepareDirectoryTables();

        foreach ([
            '2026_09_11_145142_create_personal_access_tokens_table',
            '2026_09_23_000001_create_customers_tables',
            '2026_11_14_000001_add_profile_to_customers',
            '2026_11_14_000002_create_app_events_table',
            '2026_09_23_000002_create_notification_logs_table',
            '2026_09_26_140451_create_whatsapp_instances_table',
            // after the directory tables: it changes the farriers' and transfers' status too
            '2026_10_13_000001_add_pending_status_to_public_posts',
            '2026_11_01_000002_create_content_reports_table',
            '2026_11_19_000001_add_install_id_to_content_reports',
            '2026_12_08_000001_add_phone_to_content_reports',
        ] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }

        config(['filament-evolution.api.base_url' => 'https://evo.test', 'filament-evolution.api.api_key' => 'test-key']);
        app()->forgetInstance(EvolutionClient::class);

        $this->settings();
        $this->ids = $this->seedLocations();
        $this->ids['type'] = DB::table('types')->insertGetId(['en_name' => 'Arabian', 'ar_name' => 'عربي']);
        $this->ids['gender'] = DB::table('genders')->insertGetId(['en_name' => 'Mare', 'ar_name' => 'فرس']);

        Storage::fake('public');
        Event::fake([PublicPostSubmitted::class]);
    }

    // ── Codes ─────────────────────────────────────────────────────────────────

    public function test_the_code_goes_by_whatsapp_in_both_languages_and_never_into_the_log(): void
    {
        WhatsappInstance::create(['name' => 'muhra', 'number' => '96890000001', 'status' => 'open']);
        Http::fake(['evo.test/*' => Http::response(['key' => ['id' => 'MSG-1']], 201)]);

        $this->postJson('/api/v1/verification/request', ['phone' => self::PHONE])
            ->assertOk()
            ->assertJson(['channel' => 'whatsapp', 'resend_in' => 60, 'expires_in' => 300, 'demo_code' => null]);

        Http::assertSent(function (Request $request) {
            $text = (string) $request['text'];

            return $request->url() === 'https://evo.test/message/sendText/muhra'
                && str_contains($text, 'your verification code is')
                && str_contains($text, 'رمز التحقق الخاص بك')
                && preg_match('/\b\d{6}\b/', $text) === 1;
        });

        $log = DB::table('notification_logs')->where('channel', 'whatsapp')->sole();
        $this->assertSame('otp', $log->type);
        $this->assertNull($log->message, 'a code never lands in the log');
    }

    public function test_when_whatsapp_cannot_send_the_code_goes_by_sms(): void
    {
        WhatsappInstance::create(['name' => 'muhra', 'number' => '96890000001', 'status' => 'open']);
        Http::fake(['evo.test/*' => Http::response(['message' => 'instance not connected'], 400)]);

        $this->postJson('/api/v1/verification/request', ['phone' => self::PHONE])
            ->assertOk()
            ->assertJsonPath('channel', 'sms')
            ->assertJsonPath('demo_code', fn ($code) => preg_match('/^\d{6}$/', (string) $code) === 1);

        $this->assertSame(['whatsapp' => 'failed', 'sms' => 'sent'], DB::table('notification_logs')->orderBy('id')->pluck('status', 'channel')->all());
    }

    /** What the last WhatsApp check found (whatsapp:check), with an instance that says it is connected. */
    private function whatsAppCheck(string $state, int $minutesAgo = 0, ?int $faultMinutesAgo = null): void
    {
        WhatsappInstance::query()->firstOrCreate(['name' => 'muhra'], ['number' => '96890000001', 'status' => 'open']);
        Http::fake(['evo.test/*' => Http::response(['key' => ['id' => 'MSG-1']], 201)]);
        Cache::forever(WhatsAppHealth::CACHE_KEY, [
            'state' => $state, 'checked_at' => now()->subMinutes($minutesAgo)->toIso8601String(), 'instance' => 'muhra', 'version' => null,
            'bad_checks' => 1, 'alerted' => false,
        ]);

        foreach ($faultMinutesAgo === null ? [] : [1, 2] as $ignored) {
            DB::table('notification_logs')->insert([
                'channel' => 'whatsapp', 'type' => 'test', 'recipient' => '96891234567', 'status' => 'failed',
                'response' => json_encode(['fault' => true]), 'created_at' => now()->subMinutes($faultMinutesAgo),
            ]);
        }
    }

    private function codeChannel(): ?string
    {
        return $this->postJson('/api/v1/verification/request', ['phone' => self::PHONE])->json('channel');
    }

    public function test_codes_skip_whatsapp_while_it_is_down(): void
    {
        $this->whatsAppCheck('unreachable');

        $this->getJson('/api/v1/app-config')->assertJsonPath('data.verification', ['whatsapp' => false, 'sms' => true]);
        $this->assertSame('sms', $this->codeChannel());
        Http::assertNothingSent();
    }

    public function test_an_old_whatsapp_check_is_ignored(): void
    {
        $this->whatsAppCheck('unreachable', minutesAgo: 16);

        $this->assertSame('whatsapp', $this->codeChannel());
    }

    public function test_codes_skip_whatsapp_right_after_failed_sends(): void
    {
        $this->whatsAppCheck('sending_fails', faultMinutesAgo: 9);

        $this->assertSame('sms', $this->codeChannel());
    }

    public function test_whatsapp_is_tried_again_some_time_after_failed_sends(): void
    {
        $this->whatsAppCheck('sending_fails', faultMinutesAgo: 11);

        $this->assertSame('whatsapp', $this->codeChannel());
    }

    public function test_whatsapp_is_still_tried_when_sms_cannot_send(): void
    {
        $this->settings(['sms.driver' => '']);
        $this->whatsAppCheck('unreachable');

        $this->assertSame('whatsapp', $this->codeChannel());
    }

    public function test_sms_is_used_when_asked_for_when_no_instance_is_connected_or_when_whatsapp_codes_are_off(): void
    {
        Http::fake();

        // No instance connected.
        $this->postJson('/api/v1/verification/request', ['phone' => '91111111'])->assertOk()->assertJsonPath('channel', 'sms');

        WhatsappInstance::create(['name' => 'muhra', 'number' => '96890000001', 'status' => 'open']);
        $this->postJson('/api/v1/verification/request', ['phone' => '92222222', 'channel' => 'sms'])->assertOk()->assertJsonPath('channel', 'sms');

        $this->settings(['whatsapp.codes' => false]);
        $this->postJson('/api/v1/verification/request', ['phone' => '93333333'])->assertOk()->assertJsonPath('channel', 'sms');

        Http::assertNothingSent();
    }

    public function test_asking_again_too_soon_a_bad_phone_and_no_way_to_send_are_refused(): void
    {
        $this->postJson('/api/v1/verification/request', ['phone' => self::PHONE])->assertOk();
        $this->postJson('/api/v1/verification/request', ['phone' => self::PHONE])
            ->assertStatus(429)
            ->assertJsonPath('retry_after', fn ($seconds) => $seconds > 0 && $seconds <= 60);

        $this->postJson('/api/v1/verification/request', ['phone' => '12'])->assertUnprocessable()->assertJsonValidationErrors('phone');

        $this->settings(['sms.driver' => '']);
        $this->postJson('/api/v1/verification/request', ['phone' => '95555555'])->assertStatus(503);
    }

    public function test_a_right_code_gives_a_posting_token_and_a_wrong_one_does_not(): void
    {
        $code = $this->requestCode();

        $this->postJson('/api/v1/verification/verify', ['phone' => self::PHONE, 'code' => $code === '000000' ? '111111' : '000000'], ['Accept-Language' => 'ar'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.code.0', __('api.verification.wrong', [], 'ar'));

        $this->postJson('/api/v1/verification/verify', ['phone' => '+968 9988 7766', 'code' => $code])
            ->assertOk()
            ->assertJsonPath('phone', '+96899887766')
            ->assertJsonPath('posting_token', fn ($token) => is_string($token) && strlen($token) > 40);

        // A code works once.
        $this->postJson('/api/v1/verification/verify', ['phone' => self::PHONE, 'code' => $code])
            ->assertUnprocessable()
            ->assertJsonPath('errors.code.0', __('api.verification.expired', [], 'en'));
    }

    public function test_app_config_says_which_channels_can_send_codes(): void
    {
        $this->getJson('/api/v1/app-config')->assertJsonPath('data.verification', ['whatsapp' => false, 'sms' => true]);

        WhatsappInstance::create(['name' => 'muhra', 'number' => '96890000001', 'status' => 'open']);
        $this->getJson('/api/v1/app-config')->assertJsonPath('data.verification', ['whatsapp' => true, 'sms' => true]);
    }

    // ── Posting ───────────────────────────────────────────────────────────────

    public function test_a_verified_phone_posts_a_horse_with_its_photos_like_the_website(): void
    {
        $token = $this->postingToken();

        $this->post('/api/v1/horses-for-sale', [
            'posting_token' => $token,
            'en_name' => 'Desert Wind',
            'ar_name' => 'ريح الصحراء',
            'type_id' => $this->ids['type'],
            'gender_id' => $this->ids['gender'],
            'city_id' => $this->ids['seeb'],
            'price' => '1500',
            'price_negotiable' => '1',
            'cover_photo' => UploadedFile::fake()->image('cover.jpg'),
            'images' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
            'passport_document' => UploadedFile::fake()->create('passport.pdf', 100, 'application/pdf'),
            // Ignored: the contact number is the verified phone.
            'contact_number' => '91234567',
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Desert Wind')
            ->assertJsonPath('data.contact_number', '+96899887766')
            ->assertJsonPath('data.price_negotiable', true)
            ->assertJsonPath('data.region.name', 'Muscat')
            ->assertJsonCount(3, 'data.image_urls')
            ->assertJsonPath('meta.pending_review', false);

        $post = HorseSalePost::sole();
        $this->assertSame('active', $post->status);
        $this->assertSame((int) $this->ids['oman'], (int) $post->country_id);
        Storage::disk('public')->assertExists($post->cover_photo);
        Storage::disk('public')->assertExists($post->passport_document);
        Event::assertDispatched(PublicPostSubmitted::class, fn ($event) => $event->post->is($post));
    }

    public function test_a_price_or_text_too_big_for_the_database_is_refused_and_nothing_is_stored(): void
    {
        $this->post('/api/v1/horses-for-sale', $this->horseForm(['price' => '1000000000', 'description_ar' => str_repeat('ح', 5001)]), ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['price', 'description_ar']);

        $this->assertSame(0, HorseSalePost::query()->count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_a_post_that_cannot_be_saved_leaves_no_photos_and_no_alert(): void
    {
        HorseSalePost::creating(fn () => throw new \RuntimeException('database down'));

        $this->withoutExceptionHandling();

        try {
            $this->post('/api/v1/horses-for-sale', $this->horseForm(), ['Accept' => 'application/json']);
            $this->fail('the insert should have failed');
        } catch (\RuntimeException $e) {
            $this->assertSame('database down', $e->getMessage());
        }

        $this->assertSame([], Storage::disk('public')->allFiles());
        Event::assertNotDispatched(PublicPostSubmitted::class);
    }

    public function test_tools_farriers_and_transfers_can_be_posted_too(): void
    {
        $token = $this->postingToken();

        $this->post('/api/v1/tools-for-sale', [
            'posting_token' => $token, 'en_name' => 'Saddle', 'ar_name' => 'سرج', 'category' => 'saddlery_tack', 'condition' => 'used',
            'city_id' => $this->ids['seeb'], 'price' => '120', 'cover_photo' => UploadedFile::fake()->image('saddle.jpg'),
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.category.value', 'saddlery_tack');

        $this->post('/api/v1/farriers', [
            'posting_token' => $token, 'en_name' => 'Ali', 'ar_name' => 'علي', 'city_id' => $this->ids['seeb'], 'price' => '15',
            'years_experience' => 12, 'cover_photo' => UploadedFile::fake()->image('ali.jpg'),
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.years_experience', 12);

        $this->postJson('/api/v1/transfer-board', [
            'posting_token' => $token, 'type' => 'request', 'from_city_id' => $this->ids['seeb'], 'to_city_id' => $this->ids['bawshar'],
            'capacity' => 2, 'transfer_date' => now()->addDays(3)->toDateString(), 'price' => '99',
        ])->assertCreated()->assertJsonPath('data.price', null)->assertJsonPath('data.to.city.name', 'Bawshar');

        $this->assertSame('+96899887766', TransferPost::sole()->contact_number);
        Event::assertDispatchedTimes(PublicPostSubmitted::class, 3);
    }

    public function test_a_jockey_can_add_themselves_with_types_and_an_unchecked_racing_profile(): void
    {
        $token = $this->postingToken();

        $this->postJson('/api/v1/jockeys', [
            'posting_token' => $token, 'en_name' => 'Hamed', 'ar_name' => 'حامد', 'types' => ['polo'], 'city_id' => $this->ids['seeb'],
        ])->assertUnprocessable()->assertJsonValidationErrors(['types.0']);

        $this->post('/api/v1/jockeys', [
            'posting_token' => $token, 'en_name' => 'Hamed', 'ar_name' => 'حامد', 'types' => ['flat_racing', 'endurance'],
            'city_id' => $this->ids['seeb'], 'racing_jockey_id' => 77, 'cover_photo' => UploadedFile::fake()->image('hamed.jpg'),
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.types.1.value', 'endurance')
            ->assertJsonPath('data.racing_jockey_id', null);

        $jockey = Jockey::sole();
        $this->assertSame('+96899887766', $jockey->contact_number);
        $this->assertSame(77, $jockey->racing_jockey_id);
        $this->assertFalse($jockey->racing_verified);
        Storage::disk('public')->assertExists($jockey->cover_photo);
        Event::assertDispatchedTimes(PublicPostSubmitted::class, 1);
    }

    public function test_a_trainer_can_add_themselves_with_disciplines_and_an_unchecked_racing_profile(): void
    {
        $token = $this->postingToken();

        $this->postJson('/api/v1/trainers', [
            'posting_token' => $token, 'en_name' => 'Nasser', 'ar_name' => 'ناصر', 'types' => ['polo'], 'city_id' => $this->ids['seeb'],
        ])->assertUnprocessable()->assertJsonValidationErrors(['types.0']);

        $this->post('/api/v1/trainers', [
            'posting_token' => $token, 'en_name' => 'Nasser', 'ar_name' => 'ناصر', 'types' => ['flat_racing', 'endurance'],
            'city_id' => $this->ids['seeb'], 'racing_trainer_id' => 77, 'cover_photo' => UploadedFile::fake()->image('nasser.jpg'),
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.types.1.value', 'endurance')
            ->assertJsonPath('data.racing_trainer_id', null);

        $trainer = Trainer::sole();
        $this->assertSame('+96899887766', $trainer->contact_number);
        $this->assertSame(77, $trainer->racing_trainer_id);
        $this->assertFalse($trainer->racing_verified);
        Storage::disk('public')->assertExists($trainer->cover_photo);
        Event::assertDispatchedTimes(PublicPostSubmitted::class, 1);
    }

    public function test_posting_needs_a_valid_unexpired_token(): void
    {
        $fields = ['type' => 'offer', 'from_city_id' => $this->ids['seeb'], 'to_city_id' => $this->ids['bawshar'], 'capacity' => 2, 'transfer_date' => now()->addDay()->toDateString(), 'price' => '50'];

        $this->postJson('/api/v1/transfer-board', $fields)->assertUnauthorized()->assertJsonPath('code', 'verification_required');
        $this->postJson('/api/v1/transfer-board', $fields + ['posting_token' => 'forged'])->assertUnauthorized();

        $token = $this->postingToken();
        $this->travel(13)->hours();
        $this->postJson('/api/v1/transfer-board', $fields + ['posting_token' => $token])->assertUnauthorized();

        $this->assertSame(0, TransferPost::count());
    }

    public function test_the_fields_are_checked_like_the_website_in_the_visitors_language(): void
    {
        $this->postJson('/api/v1/transfer-board', [
            'posting_token' => $this->postingToken(),
            'type' => 'offer', 'from_city_id' => $this->ids['seeb'], 'to_city_id' => $this->ids['seeb'],
            'capacity' => 0, 'transfer_date' => now()->subDay()->toDateString(),
        ], ['Accept-Language' => 'ar'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['from_city_id', 'capacity', 'transfer_date', 'price']);

        $this->assertSame(0, TransferPost::count());
    }

    public function test_one_phone_may_post_five_times_a_day(): void
    {
        $token = $this->postingToken();
        $fields = ['posting_token' => $token, 'type' => 'request', 'from_city_id' => $this->ids['seeb'], 'to_city_id' => $this->ids['bawshar'], 'capacity' => 1, 'transfer_date' => now()->addDay()->toDateString()];

        foreach (range(1, PostingLimit::perDay()) as $ignored) {
            $this->postJson('/api/v1/transfer-board', $fields)->assertCreated();
        }

        $this->postJson('/api/v1/transfer-board', $fields)->assertStatus(429)->assertJsonPath('code', 'posting_limit');

        $this->travel(25)->hours();
        $this->postJson('/api/v1/transfer-board', ['posting_token' => $this->postingToken('91112222')] + $fields)->assertCreated();
    }

    public function test_while_app_posts_are_reviewed_a_post_waits_hidden_for_an_admin(): void
    {
        $this->settings(['mobile.posting' => json_encode(['review' => true, 'daily_limit' => 5])]);
        $token = $this->postingToken();

        $id = $this->post('/api/v1/tools-for-sale', [
            'posting_token' => $token, 'en_name' => 'Saddle', 'ar_name' => 'سرج', 'category' => 'saddlery_tack', 'condition' => 'used',
            'city_id' => $this->ids['seeb'], 'price' => '120', 'cover_photo' => UploadedFile::fake()->image('saddle.jpg'),
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('meta.pending_review', true)
            ->json('data.id');

        $this->postJson('/api/v1/transfer-board', [
            'posting_token' => $token, 'type' => 'request', 'from_city_id' => $this->ids['seeb'], 'to_city_id' => $this->ids['bawshar'],
            'capacity' => 2, 'transfer_date' => now()->addDays(3)->toDateString(),
        ])->assertCreated()->assertJsonPath('meta.pending_review', true);

        $this->assertSame('pending', ToolSalePost::sole()->status);
        $this->assertSame('pending', TransferPost::sole()->status);
        $this->getJson("/api/v1/tools-for-sale/{$id}")->assertNotFound();
        $this->getJson('/api/v1/tools-for-sale')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/transfer-board')->assertOk()->assertJsonCount(0, 'data');
        Event::assertDispatchedTimes(PublicPostSubmitted::class, 2);

        ToolSalePost::sole()->update(['status' => 'active']);
        $this->getJson("/api/v1/tools-for-sale/{$id}")->assertOk();
    }

    public function test_the_daily_limit_comes_from_the_admin_and_counts_pending_posts(): void
    {
        $this->settings(['mobile.posting' => json_encode(['review' => true, 'daily_limit' => 2])]);
        $fields = ['posting_token' => $this->postingToken(), 'type' => 'request', 'from_city_id' => $this->ids['seeb'], 'to_city_id' => $this->ids['bawshar'], 'capacity' => 1, 'transfer_date' => now()->addDay()->toDateString()];

        $this->postJson('/api/v1/transfer-board', $fields)->assertCreated();
        $this->postJson('/api/v1/transfer-board', $fields)->assertCreated();
        $this->postJson('/api/v1/transfer-board', $fields)->assertStatus(429)->assertJsonPath('code', 'posting_limit');

        $this->assertSame(2, PostingLimit::perDay());
        $this->assertSame(2, TransferPost::where('status', 'pending')->count());
    }

    public function test_a_broken_or_missing_posting_setting_means_no_review_and_five_a_day(): void
    {
        $this->assertSame(['review' => false, 'daily_limit' => 5, 'reviewer_phone' => null, 'reviewer_code' => null], MobilePosting::settings());

        $this->settings(['mobile.posting' => json_encode(['review' => 'yes', 'daily_limit' => 500])]);
        $this->assertSame(['review' => true, 'daily_limit' => 5, 'reviewer_phone' => null, 'reviewer_code' => null], MobilePosting::settings());

        $this->settings(['mobile.posting' => 'not json']);
        $this->assertSame('active', MobilePosting::newPostStatus());
    }

    // ── App review login and reports (App Store guidelines 2.1 and 1.2) ─────────

    public function test_the_reviewer_phone_takes_its_fixed_code_and_nothing_is_sent(): void
    {
        // no channel can send at all: the reviewer still gets in, anyone else does not
        $this->settings(['sms.driver' => '', 'whatsapp.codes' => false, 'mobile.posting' => json_encode(['reviewer_phone' => '90000001', 'reviewer_code' => '246810'])]);

        $this->postJson('/api/v1/verification/request', ['phone' => '+968 9000 0001'])
            ->assertOk()
            ->assertJson(['channel' => 'sms', 'demo_code' => null]);
        $this->postJson('/api/v1/verification/request', ['phone' => self::PHONE])->assertStatus(503);

        $this->postJson('/api/v1/verification/verify', ['phone' => '90000001', 'code' => '111111'])->assertUnprocessable();
        // asking again resets nothing: the same waits as any phone, so the fixed code cannot be guessed
        $this->postJson('/api/v1/verification/request', ['phone' => '90000001'])->assertStatus(429);
        $this->postJson('/api/v1/verification/verify', ['phone' => '90000001', 'code' => '246810'])->assertOk()->assertJsonStructure(['posting_token']);
        $this->assertSame(0, DB::table('notification_logs')->count());

        // a code that is not six digits switches it off
        $this->settings(['sms.driver' => '', 'mobile.posting' => json_encode(['reviewer_phone' => '90000001', 'reviewer_code' => '12'])]);
        $this->postJson('/api/v1/verification/request', ['phone' => '90000001'])->assertStatus(503);
    }

    public function test_a_visible_post_can_be_reported_once_per_address(): void
    {
        $horse = HorseSalePost::create([
            'en_name' => 'Horse', 'ar_name' => 'حصان', 'type_id' => $this->ids['type'], 'gender_id' => $this->ids['gender'],
            'country_id' => $this->ids['oman'], 'region_id' => $this->ids['muscat'], 'city_id' => $this->ids['seeb'],
            'price' => 2000, 'cover_photo' => 'horse-sale/covers/a.jpg', 'contact_number' => '99887766', 'status' => 'active',
        ]);
        $report = ['section' => 'horses-for-sale', 'id' => $horse->id, 'reason' => 'fraud', 'details' => 'Asks for a deposit first.'];

        $this->postJson('/api/v1/reports', $report)->assertCreated()->assertJsonStructure(['message']);
        $this->postJson('/api/v1/reports', $report)->assertCreated();
        $this->assertSame(1, ContentReport::query()->open()->count());

        // two phones behind one carrier address are two reports; one phone again adds nothing
        $this->postJson('/api/v1/reports', $report, ['X-Install-Id' => 'install-a-0001'])->assertCreated();
        $this->postJson('/api/v1/reports', $report, ['X-Install-Id' => 'install-b-0001'])->assertCreated();
        $this->postJson('/api/v1/reports', $report, ['X-Install-Id' => 'install-b-0001'])->assertCreated();
        $this->assertSame(3, ContentReport::query()->open()->count());
        ContentReport::query()->whereNotNull('install_id')->delete();
        $this->assertSame(['horses-for-sale', $horse->id, 'fraud'], [ContentReport::sole()->section, ContentReport::sole()->post_id, ContentReport::sole()->reason]);

        $this->postJson('/api/v1/reports', ['reason' => 'nonsense'] + $report)->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson('/api/v1/reports', ['section' => 'clinics'] + $report)->assertUnprocessable()->assertJsonValidationErrors('section');

        $horse->update(['status' => 'pending']);
        $this->postJson('/api/v1/reports', $report)->assertNotFound();
    }

    /** @return array<string, mixed> */
    private function horseForm(array $overrides = []): array
    {
        return $overrides + [
            'posting_token' => $this->postingToken(),
            'en_name' => 'Desert Wind',
            'ar_name' => 'ريح الصحراء',
            'type_id' => $this->ids['type'],
            'gender_id' => $this->ids['gender'],
            'city_id' => $this->ids['seeb'],
            'price' => '1500',
            'cover_photo' => UploadedFile::fake()->image('cover.jpg'),
            'images' => [UploadedFile::fake()->image('a.jpg')],
        ];
    }

    private function settings(array $overrides = []): void
    {
        $this->seedApiSettings($overrides + ['site_name_en' => 'Muhra', 'site_name_ar' => 'مهرة', 'sms.driver' => 'demo', 'whatsapp.codes' => true]);
    }

    /** Asks for a code by SMS (the demo driver hands it back) and returns it. */
    public function test_a_signed_in_customer_posts_with_their_phone_and_no_second_code(): void
    {
        $customer = Customer::query()->create(['phone' => '96891234567', 'phone_verified_at' => now()]);
        $fields = ['type' => 'request', 'from_city_id' => $this->ids['seeb'], 'to_city_id' => $this->ids['bawshar'], 'capacity' => 1, 'transfer_date' => now()->addDay()->toDateString()];

        $this->withToken($customer->createToken('app', ['customer'])->plainTextToken)->postJson('/api/v1/transfer-board', $fields)->assertCreated();

        $this->assertSame('+96891234567', TransferPost::query()->value('contact_number'));
    }

    private function requestCode(string $phone = self::PHONE): string
    {
        return (string) $this->postJson('/api/v1/verification/request', ['phone' => $phone, 'channel' => 'sms'])->assertOk()->json('demo_code');
    }

    private function postingToken(string $phone = self::PHONE): string
    {
        return (string) $this->postJson('/api/v1/verification/verify', ['phone' => $phone, 'code' => $this->requestCode($phone)])->assertOk()->json('posting_token');
    }
}
