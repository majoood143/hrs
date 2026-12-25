<?php

namespace App\Providers;

use App\Filament\Forms\RacePredictionActions;
use App\Filament\Forms\SubmissionPdfActions;
use App\Filament\Forms\ViewFormInsights;
use App\Filament\Forms\ViewPredictionResults;
use App\Filament\RichEditor\TextDirectionPlugin;
use App\Filament\Support\FieldPlaceholders;
use App\Filament\Support\FormPaymentTab;
use App\Http\Controllers\Api\V1\Owner\OwnerAuthController;
use App\Http\Responses\PanelHomeResponse;
use App\Jobs\AnnounceLiveContent;
use App\Models\AppEvent;
use App\Models\BookingSlot;
use App\Models\SiteSetting;
use App\Policies\ActivityPolicy;
use App\Policies\FormPolicy;
use App\Policies\TagPolicy;
use App\Policies\WhatsappInstancePolicy;
use App\Policies\WhatsappMessagePolicy;
use App\Policies\WhatsappWebhookPolicy;
use App\Services\Forms\RacePredictions;
use App\Services\WhatsApp\ReasonedEvolutionClient;
use App\Support\Api\PostingToken;
use App\Support\FormOrderSettings;
use App\Support\ImageCompressor;
use App\Support\MailServer;
use App\Support\MobileApp\MobileAutoPush;
use App\Support\PhoneNumber;
use BezhanSalleh\LanguageSwitch\LanguageSwitch;
use Dedoc\Scramble\Scramble;
use Filament\Actions\Action;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Http\Responses\Contracts\RegistrationResponse;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Support\Assets\Js;
use Filament\Support\Facades\FilamentAsset;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Packstub\FormBuilder\Facades\FormBuilder;
use Packstub\FormBuilder\Models\Form as FormBuilderForm;
use Spatie\Activitylog\Models\Activity;
use Spatie\Health\Checks\Checks\DatabaseCheck;
use Spatie\Health\Checks\Checks\DebugModeCheck;
use Spatie\Health\Checks\Checks\EnvironmentCheck;
use Spatie\Health\Checks\Checks\OptimizedAppCheck;
use Spatie\Health\Checks\Checks\PingCheck;
use Spatie\Health\Checks\Checks\QueueCheck;
use Spatie\Health\Checks\Checks\UsedDiskSpaceCheck;
use Spatie\Health\Facades\Health;
use Spatie\MediaLibrary\MediaCollections\Events\MediaHasBeenAddedEvent;
use Spatie\Tags\Tag;
use WallaceMartinss\FilamentEvolution\Models\WhatsappInstance;
use WallaceMartinss\FilamentEvolution\Models\WhatsappMessage;
use WallaceMartinss\FilamentEvolution\Models\WhatsappWebhook;
use WallaceMartinss\FilamentEvolution\Services\EvolutionClient;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Each form's Insights page (charts of its submissions). Registered here, not in boot(): Filament
        // loads its panel routes while the package providers boot, which is before this provider's boot().
        FormBuilder::registerResourcePage('insights', ViewFormInsights::class, '/{record}/insights');
        // the entries of a race prediction form, ranked by the official results
        FormBuilder::registerResourcePage('prediction-results', ViewPredictionResults::class, '/{record}/prediction-results');

        // after signing in or registering, stay in that panel (a remembered /admin page sent new stable owners there)
        $this->app->bind(LoginResponse::class, PanelHomeResponse::class);
        $this->app->bind(RegistrationResponse::class, PanelHomeResponse::class);

        // the plugin's client drops why a message was refused
        $this->app->singleton(EvolutionClient::class, fn () => new ReasonedEvolutionClient);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // SiteSetting memoizes the settings table in a static property for the life of the PHP
        // process (see SiteSetting::cached()); reset it at the start of each request/boot so a
        // long-lived worker (Octane, queue, the test suite rebuilding the app per test) never
        // serves a previous request's settings.
        SiteSetting::resetMemo();

        MobileAutoPush::listen();
        AnnounceLiveContent::listen();

        // The rich editor's text-direction extension (npm run build:filament-plugins,
        // then php artisan filament:assets copies it to public/js/app).
        FilamentAsset::register([
            Js::make(TextDirectionPlugin::ASSET, resource_path('js/dist/filament/rich-editor/text-direction.js'))
                ->loadedOnRequest(),
        ]);

        // every date and time in the panels in Oman's time (the server runs on UTC)
        FilamentTimezone::set(BookingSlot::timezone());
        // ...except time-only fields (schedules, opening hours, event times): they are wall-clock
        // times with no date, so converting them shifted 14:00 to 10:00 on save
        TimePicker::configureUsing(fn (TimePicker $picker) => $picker->timezone(config('app.timezone')));

        Gate::define('viewApiDocs', function ($user) {
            return $user?->hasRole('super_admin') ?? false;
        });

        // The mobile app's public API (/api/v1): per phone (its sign-in or push token) when it sends one,
        // since a mobile carrier puts many phones behind one address, and a roomier cap per address
        // on top, so made-up tokens cannot get around it.
        RateLimiter::for('api-public', function (Request $request) {
            $device = $request->bearerToken() ?: $request->header('X-Push-Token');

            return array_filter([
                $device ? Limit::perMinute(120)->by('device:'.sha1($device)) : null,
                Limit::perMinute(600)->by('ip:'.$request->ip()),
            ]);
        });

        // Asking for and checking codes, and the owners' password sign-in: per address (roomy: a mobile
        // carrier puts many phones behind one) and per phone or email, which no change of address resets.
        // The codes themselves have their own limits too (CustomerOtpService).
        RateLimiter::for('api-codes', function (Request $request) {
            $who = PhoneNumber::normalize((string) $request->input('phone')) ?? mb_strtolower(trim((string) $request->input('email')));

            return array_filter([
                Limit::perMinute(60)->by('ip|'.$request->ip()),
                $who !== '' ? Limit::perMinute(10)->by('who|'.$who) : null,
            ]);
        });

        // Posting from the app: per address, and per verified phone (its posting token).
        RateLimiter::for('api-posting', function (Request $request) {
            $phone = PostingToken::phone($request->input('posting_token')) ?? $request->user('customer_api')?->phone;

            return array_filter([
                Limit::perMinute(30)->by('ip|'.$request->ip()),
                $phone !== null ? Limit::perMinute(10)->by('phone|'.$phone) : null,
            ]);
        });

        // A signed-in customer's or stable owner's changes (booking, cancelling, closing times…): per
        // account, after auth (the address only when there is somehow no user).
        RateLimiter::for('api-account', fn (Request $request) => Limit::perMinute(20)
            ->by(($request->user('customer_api') ? 'customer|'.$request->user('customer_api')->getKey() : 'ip|'.$request->ip())));
        RateLimiter::for('api-owner', fn (Request $request) => Limit::perMinute(60)
            ->by(($request->user('owner_api') ? 'owner|'.$request->user('owner_api')->getKey() : 'ip|'.$request->ip())));

        // Racing search asks the source each time; view counts and push registrations are cheap but
        // should not be inflated; reports go to an admin. Per phone, with a roomier cap per address
        // (one carrier address is many phones), as for `api-public`.
        RateLimiter::for('api-racing-search', fn (Request $request) => self::perPhone($request, Limit::perMinute(30), Limit::perMinute(120)));
        RateLimiter::for('api-views', fn (Request $request) => self::perPhone($request, Limit::perMinute(60), Limit::perMinute(600)));
        // App events (CRM): per install, and per address on top.
        RateLimiter::for('api-events', fn (Request $request) => [
            Limit::perMinute(30)->by('install|'.$request->header('X-Install-Id')),
            Limit::perMinute(300)->by('ip|'.$request->ip()),
        ]);
        // Game races (/play/{campaign}/attempts…): per signed-in customer, a race takes a minute or more.
        RateLimiter::for('games', fn (Request $request) => Limit::perMinute(20)
            ->by(($request->user('customer') ? 'customer|'.$request->user('customer')->getKey() : 'ip|'.$request->ip())));
        RateLimiter::for('api-reports', fn (Request $request) => self::perPhone($request, Limit::perHour(20), Limit::perHour(200)));

        // A stable owner's app token is a User token, which the admin API's guard would accept too:
        // it opens the owner endpoints only.
        Sanctum::authenticateAccessTokensUsing(fn (PersonalAccessToken $token, bool $isValid): bool => $isValid
            && (! in_array(OwnerAuthController::ABILITY, (array) $token->abilities, true) || request()->is('api/v1/owner/*')));

        // Its own docs (/docs/v1, same access as /docs/api), so the app's types follow only its endpoints.
        Scramble::registerApi('v1', [
            'api_path' => 'api/v1',
            'info' => [
                'version' => '1',
                'description' => 'The Muhra mobile app API: public and read-only. Send `Accept-Language: en|ar`; every text comes back in that language.',
            ],
        ])
            // The group's catch-all only turns unknown paths into a JSON 404; it is not an endpoint.
            ->routes(fn ($route) => str_starts_with($route->uri(), 'api/v1/') && $route->getName() !== 'api.v1.not-found')
            ->expose(ui: 'docs/v1', document: 'docs/v1.json');

        Gate::policy(FormBuilderForm::class, FormPolicy::class);

        // Overrides the vendor policy, which checks Shield's default snake_case
        // permission names instead of this project's ViewAny:Model format.

        // Tag (CmsTagResource) and Activity (the Activity Log page) are vendor models
        // outside app/Models, so Laravel's convention-based policy discovery never finds
        // their Shield-generated policies; without this they're reachable only by
        // super_admin and no role can be granted control over them.
        Gate::policy(Tag::class, TagPolicy::class);
        Gate::policy(Activity::class, ActivityPolicy::class);

        // Same for the WhatsApp plugin's models (Evolution API instances, messages, webhooks).
        Gate::policy(WhatsappInstance::class, WhatsappInstancePolicy::class);
        Gate::policy(WhatsappMessage::class, WhatsappMessagePolicy::class);
        Gate::policy(WhatsappWebhook::class, WhatsappWebhookPolicy::class);

        // Forms linked to a service turn their submissions into (paid) orders.
        FormBuilder::registerFormTab(fn () => FormPaymentTab::make());
        FormBuilder::closedWhen(function (FormBuilderForm $form): ?string {
            $orders = FormOrderSettings::for($form);

            return $orders->hasService() && ! $orders->service()?->is_active ? __('orders.service_unavailable') : null;
        });
        FormBuilder::closedWhen(fn (FormBuilderForm $form): ?string => RacePredictions::waitingForRunners($form) ? __('race_predictions.waiting_for_runners') : null);
        FormBuilder::beforeForm(fn (FormBuilderForm $form): string => FormOrderSettings::for($form)->priceNoticeHtml());
        FormBuilder::holdNotificationsWhen(fn (FormBuilderForm $form): bool => FormOrderSettings::for($form)->heldUntilPaid());

        // The way to each form's Insights page (registered in register()), from the forms list and the editor.
        FormBuilder::registerRecordAction(fn () => Action::make('insights')
            ->label(__('admin_form_insights.action'))
            ->icon('heroicon-o-chart-pie')
            ->color('gray')
            ->url(fn (FormBuilderForm $record): string => ViewFormInsights::getUrl(['record' => $record]))
            ->visible(fn (FormBuilderForm $record): bool => ViewFormInsights::canAccess(['record' => $record])));

        // Race prediction forms: start one from a race day, reload the runners of one.
        FormBuilder::registerCreateAction(fn () => RacePredictionActions::create());
        FormBuilder::registerRecordAction(fn () => RacePredictionActions::reload());
        FormBuilder::registerRecordAction(fn () => Action::make('predictionResults')
            ->label(__('admin_race_predictions.results.action'))
            ->icon('heroicon-o-trophy')
            ->color('gray')
            ->url(fn (FormBuilderForm $record): string => ViewPredictionResults::getUrl(['record' => $record]))
            ->visible(fn (FormBuilderForm $record): bool => ViewPredictionResults::canAccess(['record' => $record])));

        // "PDF" (per language) in each form's submissions menus: all as filtered, the selected ones, one.
        FormBuilder::registerSubmissionActions(SubmissionPdfActions::for(...));

        // The listeners in app/Listeners (CreateOrderFromSubmission, NotifyOnOrderReceived, NotifyOnOrderCompleted)
        // are found by Laravel's own event discovery: registering them here as well would run each one twice.

        LanguageSwitch::configureUsing(function (LanguageSwitch $switch) {
            $switch
                ->locales(array_keys(config('languages.available', ['en' => [], 'ar' => []])))
                ->labels([
                    'en' => 'English',
                    'ar' => 'العربية',
                ])
                ->visible(insidePanels: true, outsidePanels: true)
                ->excludes(['stable']); // the stable panel shows the website's own switcher (StablePanelProvider)
        });

        // Phone fields (->tel()) accept what an Arabic keyboard or a pasted contact gives:
        // Arabic-Indic digits and hidden direction marks failed Filament's ASCII-only phone regex.
        TextInput::configureUsing(function (TextInput $input) {
            $toAscii = fn (TextInput $component, $state) => $component->isTel() && is_string($state)
                ? PhoneNumber::toAscii($state)
                : $state;

            $input->mutateStateForValidationUsing($toAscii)->mutateDehydratedStateUsing($toAscii);
        });

        FieldPlaceholders::register();

        FileUpload::configureUsing(function (FileUpload $fileUpload) {
            $fileUpload->saveUploadedFileUsing(function (FileUpload $component, TemporaryUploadedFile $file) {
                $path = $component->saveUploadedFile($file);

                if ($path) {
                    ImageCompressor::compress($component->getDisk()->path($path));
                }

                return $path;
            });
        });

        Event::listen(MediaHasBeenAddedEvent::class, function (MediaHasBeenAddedEvent $event) {
            ImageCompressor::compress($event->media->getPath());
        });

        Health::checks([
            OptimizedAppCheck::new(),
            DebugModeCheck::new(),
            EnvironmentCheck::new(),
            UsedDiskSpaceCheck::new(),
            PingCheck::new()->url('https://www.google.com'),
            QueueCheck::new(),
            DatabaseCheck::new(),
        ]);

        // the mail server from admin → SMTP Settings (site settings; the table may not exist while installing)
        try {
            $smtp = MailServer::settings();

            if (filled($smtp['host']) && filled($smtp['username'])) {
                MailServer::apply($smtp);
            }
        } catch (QueryException) {
        }
    }

    /**
     * A limit per phone (its sign-in token, push token or install id) when it sends one, and a roomier
     * one per address on top, so made-up ids cannot get around it.
     *
     * @return list<Limit>
     */
    private static function perPhone(Request $request, Limit $phone, Limit $address): array
    {
        $device = $request->bearerToken() ?: $request->header('X-Push-Token') ?: AppEvent::installId($request);

        return array_values(array_filter([
            $device ? $phone->by('device:'.sha1($device)) : null,
            $address->by('ip:'.$request->ip()),
        ]));
    }
}
