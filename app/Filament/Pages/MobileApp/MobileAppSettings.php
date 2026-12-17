<?php

namespace App\Filament\Pages\MobileApp;

use App\Models\AdZone;
use App\Models\CmsPage;
use App\Support\MobileApp\AppClient;
use App\Support\MobileApp\AppLinks;
use App\Support\MobileApp\AppVersion;
use App\Support\MobileApp\MobileAds;
use App\Support\MobileApp\MobileAutoPush;
use App\Support\MobileApp\MobileFeatures;
use App\Support\MobileApp\MobileHighlight;
use App\Support\MobileApp\MobileImages;
use App\Support\MobileApp\MobileMaintenance;
use App\Support\MobileApp\MobileOnboarding;
use App\Support\MobileApp\MobilePages;
use App\Support\MobileApp\MobilePosting;
use App\Support\MobileApp\MobileProfile;
use App\Support\MobileApp\MobileUpdates;
use App\Support\YouTube;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

/**
 * What the Muhra app shows: feature switches, the versions that must / may update, maintenance, and
 * how posting from the app is moderated, the photos of the Services screen, the ad zones shown in the app, and the keys that let website links open the app.
 * Read by the app from GET /api/v1/app-status. Every save is written to the activity log
 * (log name `mobile_app`) with the values before and after.
 */
class MobileAppSettings extends Page implements HasForms
{
    use HasPageShield;
    use InteractsWithForms;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-device-phone-mobile';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'mobile-app/settings';

    protected string $view = 'filament.pages.mobile-app.settings';

    public ?array $data = [];

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return __('admin_navigation.mobile_app');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin_mobile_app.settings.title');
    }

    public function getTitle(): string
    {
        return __('admin_mobile_app.settings.title');
    }

    public function mount(): void
    {
        $this->form->fill(self::currentState());
    }

    /** @return array{features: array<string, mixed>, updates: array<string, mixed>, maintenance: array<string, mixed>, posting: array<string, mixed>, profile: array{fields: list<string>}, auto_push: array<string, mixed>, images: array<string, string|null>, highlight: array<string, mixed>, ads: array<string, int|null>, onboarding: array<string, mixed>, pages: list<array{page_id: int, placement: string}>, links: array<string, mixed>} */
    private static function currentState(): array
    {
        return [
            'features' => MobileFeatures::rules(),
            'updates' => MobileUpdates::settings(),
            'maintenance' => MobileMaintenance::settings(),
            'posting' => MobilePosting::settings(),
            'profile' => MobileProfile::settings(),
            'auto_push' => MobileAutoPush::settings(),
            'images' => MobileImages::settings(),
            'highlight' => MobileHighlight::settings(),
            'ads' => MobileAds::settings(),
            'onboarding' => MobileOnboarding::settings(),
            'pages' => MobilePages::settings(),
            'links' => ['android_fingerprints' => implode("\n", AppLinks::settings()['android_fingerprints'])] + AppLinks::settings(),
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make('mobile_app')
                ->persistTabInQueryString()
                ->tabs([
                    Tab::make(__('admin_mobile_app.tabs.features'))
                        ->icon('heroicon-o-squares-2x2')
                        ->schema($this->featureSections()),
                    Tab::make(__('admin_mobile_app.tabs.updates'))
                        ->icon('heroicon-o-arrow-path')
                        ->schema($this->updateSections()),
                    Tab::make(__('admin_mobile_app.tabs.maintenance'))
                        ->icon('heroicon-o-wrench-screwdriver')
                        ->schema($this->maintenanceSections()),
                    Tab::make(__('admin_mobile_app.tabs.posting'))
                        ->icon('heroicon-o-shield-check')
                        ->schema($this->postingSections()),
                    Tab::make(__('admin_mobile_app.tabs.profile'))
                        ->icon('heroicon-o-user-circle')
                        ->schema($this->profileSections()),
                    Tab::make(__('admin_mobile_app.tabs.auto_push'))
                        ->icon('heroicon-o-bell-alert')
                        ->schema($this->autoPushSections()),
                    Tab::make(__('admin_mobile_app.tabs.images'))
                        ->icon('heroicon-o-photo')
                        ->schema($this->imageSections()),
                    Tab::make(__('admin_mobile_app.tabs.highlight'))
                        ->icon('heroicon-o-play-circle')
                        ->schema($this->highlightSections()),
                    Tab::make(__('admin_mobile_app.tabs.ads'))
                        ->icon('heroicon-o-megaphone')
                        ->schema($this->adSections()),
                    Tab::make(__('admin_mobile_app.tabs.onboarding'))
                        ->icon('heroicon-o-rectangle-stack')
                        ->schema($this->onboardingSections()),
                    Tab::make(__('admin_mobile_app.tabs.pages'))
                        ->icon('heroicon-o-document-text')
                        ->schema($this->pageSections()),
                    Tab::make(__('admin_mobile_app.tabs.links'))
                        ->icon('heroicon-o-link')
                        ->schema($this->linkSections()),
                ]),
        ])->statePath('data');
    }

    /** @return list<Section> */
    private function featureSections(): array
    {
        $sections = [
            Text::make(__('admin_mobile_app.features.intro')),
        ];

        foreach (MobileFeatures::GROUPS as $group => $keys) {
            $sections[] = Section::make(__('admin_mobile_app.groups.'.$group))
                ->collapsible()
                ->schema(array_map(fn (string $key) => Grid::make(['default' => 1, 'md' => 4])->schema([
                    Toggle::make("features.{$key}.enabled")
                        ->label(__('admin_mobile_app.features.'.$key))
                        ->helperText(__('admin_mobile_app.features.'.$key.'_help'))
                        ->inline(false),
                    CheckboxList::make("features.{$key}.platforms")
                        ->label(__('admin_mobile_app.fields.platforms'))
                        ->options(self::platformOptions())
                        ->columns(2)
                        ->required(),
                    TextInput::make("features.{$key}.min_version")
                        ->label(__('admin_mobile_app.fields.feature_min_version'))
                        ->placeholder('1.0.0')
                        ->regex(AppVersion::PATTERN)
                        ->maxLength(14),
                    Select::make("features.{$key}.when_off")
                        ->label(__('admin_mobile_app.fields.when_off'))
                        ->options([
                            MobileFeatures::HIDDEN => __('admin_mobile_app.when_off.hidden'),
                            MobileFeatures::SOON => __('admin_mobile_app.when_off.soon'),
                        ])
                        ->selectablePlaceholder(false)
                        ->required(),
                ]), $keys));
        }

        return $sections;
    }

    /** @return list<Section> */
    private function updateSections(): array
    {
        $versionFields = fn (string $platform) => [
            TextInput::make("updates.{$platform}.latest_version")
                ->label(__('admin_mobile_app.fields.latest_version'))
                ->helperText(__('admin_mobile_app.fields.latest_version_help'))
                ->placeholder('1.0.0')
                ->regex(AppVersion::PATTERN)
                ->maxLength(14),
            TextInput::make("updates.{$platform}.min_version")
                ->label(__('admin_mobile_app.fields.min_version'))
                ->helperText(__('admin_mobile_app.fields.min_version_help'))
                ->placeholder('1.0.0')
                ->regex(AppVersion::PATTERN)
                ->maxLength(14)
                ->rule(fn (Get $get) => function (string $attribute, mixed $value, \Closure $fail) use ($get, $platform): void {
                    $latest = trim((string) $get("updates.{$platform}.latest_version"));

                    if (AppVersion::valid((string) $value) && AppVersion::valid($latest) && AppVersion::lessThan($latest, (string) $value)) {
                        $fail(__('admin_mobile_app.validation.min_above_latest'));
                    }
                }),
        ];

        $messages = fn (string $kind) => Grid::make(count(MobileUpdates::locales()))->schema(array_map(
            fn (string $locale) => Textarea::make("updates.messages.{$kind}.{$locale}")
                ->label(__('admin_mobile_app.fields.message_'.$kind).' ('.config("languages.available.{$locale}.name", $locale).')')
                ->placeholder(__('api.app.update_'.$kind, [], $locale))
                ->rows(2)
                ->maxLength(300)
                ->extraInputAttributes($locale === 'ar' ? ['dir' => 'rtl'] : []),
            MobileUpdates::locales(),
        ));

        return [
            Text::make(__('admin_mobile_app.updates.intro')),
            Section::make(__('admin_mobile_app.platforms.ios'))
                ->icon('heroicon-o-device-phone-mobile')
                ->columns(3)
                ->schema([
                    ...$versionFields('ios'),
                    TextInput::make('updates.ios.app_store_id')
                        ->label(__('admin_mobile_app.fields.app_store_id'))
                        ->helperText(__('admin_mobile_app.fields.app_store_id_help'))
                        ->numeric()
                        ->maxLength(15),
                ]),
            Section::make(__('admin_mobile_app.platforms.android'))
                ->icon('heroicon-o-device-phone-mobile')
                ->columns(3)
                ->schema([
                    ...$versionFields('android'),
                    Text::make(fn () => __('admin_mobile_app.updates.play_link', ['url' => MobileUpdates::storeUrls('android')[0]])),
                ]),
            Section::make(__('admin_mobile_app.updates.messages'))
                ->description(__('admin_mobile_app.updates.messages_help'))
                ->collapsible()
                ->collapsed()
                ->schema([$messages(MobileUpdates::OPTIONAL), $messages(MobileUpdates::REQUIRED)]),
        ];
    }

    /** @return list<Section> */
    private function maintenanceSections(): array
    {
        return [
            Section::make(__('admin_mobile_app.tabs.maintenance'))
                ->description(__('admin_mobile_app.maintenance.help'))
                ->schema([
                    Toggle::make('maintenance.enabled')
                        ->label(__('admin_mobile_app.fields.maintenance_enabled'))
                        ->onColor('danger'),
                    Grid::make(count(MobileUpdates::locales()))->schema(array_map(
                        fn (string $locale) => Textarea::make("maintenance.messages.{$locale}")
                            ->label(__('admin_mobile_app.fields.maintenance_message').' ('.config("languages.available.{$locale}.name", $locale).')')
                            ->placeholder(__('api.app.maintenance', [], $locale))
                            ->rows(3)
                            ->maxLength(500)
                            ->extraInputAttributes($locale === 'ar' ? ['dir' => 'rtl'] : []),
                        MobileUpdates::locales(),
                    )),
                ]),
        ];
    }

    /** @return list<Section> */
    private function postingSections(): array
    {
        return [
            Section::make(__('admin_mobile_app.tabs.posting'))
                ->description(__('admin_mobile_app.posting.help'))
                ->schema([
                    Toggle::make('posting.review')
                        ->label(__('admin_mobile_app.fields.posting_review'))
                        ->helperText(__('admin_mobile_app.fields.posting_review_help')),
                    TextInput::make('posting.daily_limit')
                        ->label(__('admin_mobile_app.fields.posting_daily_limit'))
                        ->helperText(__('admin_mobile_app.fields.posting_daily_limit_help'))
                        ->integer()
                        ->minValue(1)
                        ->maxValue(MobilePosting::MAX_DAILY_LIMIT)
                        ->required(),
                ]),
            Section::make(__('admin_mobile_app.posting.reviewer'))
                ->description(__('admin_mobile_app.posting.reviewer_help'))
                ->columns(2)
                ->schema([
                    TextInput::make('posting.reviewer_phone')
                        ->label(__('admin_mobile_app.fields.reviewer_phone'))
                        ->placeholder('90000001')
                        ->tel()
                        ->maxLength(20)
                        ->required(fn (Get $get): bool => filled($get('posting.reviewer_code'))),
                    TextInput::make('posting.reviewer_code')
                        ->label(__('admin_mobile_app.fields.reviewer_code'))
                        ->regex('/^\d{6}$/')
                        ->required(fn (Get $get): bool => filled($get('posting.reviewer_phone'))),
                ]),
        ];
    }

    /** @return list<Section> */
    private function profileSections(): array
    {
        return [
            Section::make(__('admin_mobile_app.tabs.profile'))
                ->description(__('admin_mobile_app.profile.help'))
                ->schema([
                    CheckboxList::make('profile.fields')
                        ->hiddenLabel()
                        ->options(collect(array_keys(MobileProfile::FIELDS))->mapWithKeys(fn (string $f) => [$f => __('admin_mobile_app.profile.fields.'.$f)])->all())
                        ->columns(2)
                        ->bulkToggleable(),
                ]),
        ];
    }

    /** @return list<Section> */
    private function autoPushSections(): array
    {
        return [
            Section::make(__('admin_mobile_app.tabs.auto_push'))
                ->description(__('admin_mobile_app.auto_push.help'))
                ->columns(['default' => 1, 'md' => 3])
                ->schema(array_map(fn (string $section) => Toggle::make("auto_push.sections.{$section}")
                    ->label(__('admin_mobile_app.features.'.MobileAutoPush::feature($section))), array_keys(MobileAutoPush::SECTIONS))),
            Section::make(__('admin_mobile_app.auto_push.limit'))
                ->schema([
                    TextInput::make('auto_push.daily_cap')
                        ->label(__('admin_mobile_app.auto_push.daily_cap'))
                        ->helperText(__('admin_mobile_app.auto_push.daily_cap_help'))
                        ->placeholder(__('admin_mobile_app.auto_push.daily_cap_placeholder'))
                        ->integer()
                        ->minValue(1)
                        ->maxValue(MobileAutoPush::MAX_DAILY_CAP)
                        ->required(),
                ]),
        ];
    }

    /** @return list<Section> */
    private function imageSections(): array
    {
        return [
            Section::make(__('admin_mobile_app.tabs.images'))
                ->description(__('admin_mobile_app.images.help'))
                ->columns(['default' => 1, 'md' => 3])
                ->schema(array_map(fn (string $key) => FileUpload::make("images.{$key}")
                    ->label(__('admin_mobile_app.images.'.$key))
                    ->helperText(__('admin_mobile_app.images.'.$key.'_help'))
                    ->image()
                    ->imageEditor()
                    ->disk('public')
                    ->directory(MobileImages::DIRECTORY)
                    ->visibility('public')
                    ->maxSize(5120)
                    ->imageResizeMode('contain')
                    ->imageResizeTargetWidth('1600')
                    ->imageResizeTargetHeight('1600')
                    ->imageResizeUpscale(false), MobileImages::KEYS)),
        ];
    }

    /** @return list<Section> */
    private function highlightSections(): array
    {
        $enabled = fn (Get $get): bool => (bool) $get('highlight.enabled');

        return [
            Section::make(__('admin_mobile_app.tabs.highlight'))
                ->description(__('admin_mobile_app.highlight.help'))
                ->columns(['default' => 1, 'md' => 2])
                ->schema([
                    Toggle::make('highlight.enabled')
                        ->label(__('admin_mobile_app.highlight.enabled'))
                        ->live()
                        ->columnSpanFull(),
                    TextInput::make('highlight.youtube_url')
                        ->label(__('videos.fields.youtube_url'))
                        ->helperText(__('admin_mobile_app.highlight.youtube_url_help'))
                        ->required($enabled)
                        ->maxLength(255)
                        ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail): void {
                            if (filled($value) && YouTube::videoId($value) === null) {
                                $fail(__('videos.validation.youtube_url'));
                            }
                        })
                        ->columnSpanFull(),
                    ...array_map(fn (string $locale) => TextInput::make("highlight.title.{$locale}")
                        ->label(__('admin_mobile_app.highlight.title').' ('.config("languages.available.{$locale}.name", $locale).')')
                        ->placeholder(__('admin_mobile_app.highlight.title_placeholder', [], $locale))
                        ->required(fn (Get $get): bool => $enabled($get) && $locale === config('languages.default', 'en'))
                        ->maxLength(120)
                        ->extraInputAttributes($locale === 'ar' ? ['dir' => 'rtl'] : []), MobileUpdates::locales()),
                    DateTimePicker::make('highlight.starts_at')
                        ->label(__('admin_mobile_app.fields.starts_at'))
                        ->helperText(__('admin_mobile_app.fields.dates_help', ['zone' => config('stable_bookings.timezone', 'Asia/Muscat')]))
                        ->native(false)
                        ->seconds(false),
                    DateTimePicker::make('highlight.ends_at')
                        ->label(__('admin_mobile_app.fields.ends_at'))
                        ->native(false)
                        ->seconds(false)
                        // a forgotten stream must not stay "Live" for days
                        ->required(fn (Get $get): bool => $enabled($get) && $get('highlight.live'))
                        ->after('highlight.starts_at'),
                    Toggle::make('highlight.live')
                        ->label(__('admin_mobile_app.highlight.live'))
                        ->helperText(__('admin_mobile_app.highlight.live_help'))
                        ->live()
                        ->columnSpanFull(),
                ]),
        ];
    }

    /** @return list<Section> */
    private function adSections(): array
    {
        return [
            Section::make(__('admin_mobile_app.tabs.ads'))
                ->description(__('admin_mobile_app.ads.help'))
                ->columns(['default' => 1, 'md' => 2])
                ->schema(array_map(fn (string $key) => Select::make("ads.{$key}")
                    ->label(__('admin_mobile_app.ads.'.$key))
                    ->helperText(__('admin_mobile_app.ads.'.$key.'_help'))
                    ->placeholder(__('admin_mobile_app.ads.none'))
                    ->options(fn () => AdZone::query()->active()->orderBy('order')->get()
                        ->mapWithKeys(fn (AdZone $zone) => [$zone->id => $zone->name]))
                    ->native(false), MobileAds::PLACEMENTS)),
        ];
    }

    /** @return list<Section> */
    private function onboardingSections(): array
    {
        $localized = fn (string $field, string $kind) => Grid::make(count(MobileUpdates::locales()))->schema(array_map(
            fn (string $locale) => ($kind === 'title' ? TextInput::make("{$field}.{$locale}")->maxLength(60)->required($locale === config('languages.default', 'en')) : Textarea::make("{$field}.{$locale}")->rows(2)->maxLength(200))
                ->label(__("admin_mobile_app.onboarding.{$kind}").' ('.config("languages.available.{$locale}.name", $locale).')')
                ->placeholder(__("admin_mobile_app.onboarding.{$kind}_placeholder", [], $locale))
                ->extraInputAttributes($locale === 'ar' ? ['dir' => 'rtl'] : []),
            MobileUpdates::locales(),
        ));

        return [
            Section::make(__('admin_mobile_app.tabs.onboarding'))
                ->description(__('admin_mobile_app.onboarding.help'))
                ->schema([
                    Toggle::make('onboarding.enabled')
                        ->label(__('admin_mobile_app.onboarding.enabled')),
                    Repeater::make('onboarding.slides')
                        ->label(__('admin_mobile_app.onboarding.slides'))
                        ->addActionLabel(__('admin_mobile_app.onboarding.add'))
                        ->maxItems(MobileOnboarding::MAX_SLIDES)
                        ->reorderable()
                        ->collapsible()
                        ->defaultItems(0)
                        ->schema([
                            FileUpload::make('image')
                                ->label(__('admin_mobile_app.onboarding.image'))
                                ->image()
                                ->imageEditor()
                                ->disk('public')
                                ->directory(MobileOnboarding::DIRECTORY)
                                ->visibility('public')
                                ->maxSize(5120)
                                ->imageResizeMode('contain')
                                ->imageResizeTargetWidth('1200')
                                ->imageResizeTargetHeight('1500')
                                ->imageResizeUpscale(false),
                            $localized('title', 'title'),
                            $localized('text', 'text'),
                        ]),
                ]),
        ];
    }

    /** @return list<Section> */
    private function pageSections(): array
    {
        return [
            Section::make(__('admin_mobile_app.tabs.pages'))
                ->description(__('admin_mobile_app.pages.help'))
                ->schema([
                    Repeater::make('pages')
                        ->hiddenLabel()
                        ->addActionLabel(__('admin_mobile_app.pages.add'))
                        ->reorderable()
                        ->defaultItems(0)
                        ->columns(['default' => 1, 'md' => 2])
                        ->schema([
                            Select::make('page_id')
                                ->label(__('admin_mobile_app.pages.page'))
                                ->options(fn () => CmsPage::query()->published()->where('is_homepage', false)->orderBy('slug')->get()
                                    ->mapWithKeys(fn (CmsPage $page) => [$page->id => $page->getTranslation('title', app()->getLocale()).' (/'.$page->slug.')']))
                                ->searchable()
                                ->required()
                                ->distinct(),
                            Select::make('placement')
                                ->label(__('admin_mobile_app.pages.placement'))
                                ->options(collect(MobilePages::PLACEMENTS)->mapWithKeys(fn (string $p) => [$p => __('admin_mobile_app.pages.placements.'.$p)]))
                                ->default('more')
                                ->required()
                                ->native(false),
                        ]),
                ]),
        ];
    }

    /** @return list<Section|Text> */
    private function linkSections(): array
    {
        return [
            Text::make(__('admin_mobile_app.links.intro')),
            Section::make(__('admin_mobile_app.platforms.ios'))
                ->icon('heroicon-o-device-phone-mobile')
                ->schema([
                    TextInput::make('links.apple_team_id')
                        ->label(__('admin_mobile_app.fields.apple_team_id'))
                        ->helperText(__('admin_mobile_app.fields.apple_team_id_help'))
                        ->placeholder('ABCDE12345')
                        ->dehydrateStateUsing(fn (?string $state) => strtoupper(trim((string) $state)))
                        ->regex('/^\s*[A-Za-z0-9]{10}\s*$/'),
                    Text::make(fn () => __('admin_mobile_app.links.file', ['url' => route('app-links.apple')])),
                ]),
            Section::make(__('admin_mobile_app.platforms.android'))
                ->icon('heroicon-o-device-phone-mobile')
                ->schema([
                    Textarea::make('links.android_fingerprints')
                        ->label(__('admin_mobile_app.fields.android_fingerprints'))
                        ->helperText(__('admin_mobile_app.fields.android_fingerprints_help'))
                        ->placeholder('14:6D:E9:83:C5:73:06:50:D8:EE:B9:95:2F:34:FC:64:16:A0:83:42:E6:1D:BE:A8:8A:04:96:B2:3F:CF:44:E5')
                        ->rows(3)
                        ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail): void {
                            foreach (preg_split('/[\s,]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY) as $fingerprint) {
                                if (AppLinks::fingerprints($fingerprint) === []) {
                                    $fail(__('admin_mobile_app.validation.fingerprint', ['value' => $fingerprint]));

                                    return;
                                }
                            }
                        }),
                    Text::make(fn () => __('admin_mobile_app.links.file', ['url' => route('app-links.android')])),
                ]),
        ];
    }

    /** @return array<string, string> */
    public static function platformOptions(): array
    {
        return collect(AppClient::PLATFORMS)->mapWithKeys(fn (string $p) => [$p => __('admin_mobile_app.platforms.'.$p)])->all();
    }

    public function save(): void
    {
        $state = $this->form->getState();
        $before = self::currentState();

        MobileFeatures::save((array) ($state['features'] ?? []));
        MobileUpdates::save((array) ($state['updates'] ?? []));
        MobileMaintenance::save((array) ($state['maintenance'] ?? []));
        MobilePosting::save((array) ($state['posting'] ?? []));
        MobileProfile::save((array) ($state['profile'] ?? []));
        MobileAutoPush::save((array) ($state['auto_push'] ?? []));
        MobileImages::save((array) ($state['images'] ?? []));
        MobileHighlight::save((array) ($state['highlight'] ?? []));
        MobileAds::save((array) ($state['ads'] ?? []));
        MobileOnboarding::save((array) ($state['onboarding'] ?? []));
        MobilePages::save((array) ($state['pages'] ?? []));
        AppLinks::save((array) ($state['links'] ?? []));

        $after = self::currentState();

        if ($after !== $before) {
            activity('mobile_app')
                ->causedBy(auth()->user())
                ->event('updated')
                ->withProperties(['old' => $before, 'attributes' => $after])
                ->log('Mobile app settings saved');
        }

        Notification::make()->title(__('admin_mobile_app.settings.saved'))->success()->send();
    }
}
