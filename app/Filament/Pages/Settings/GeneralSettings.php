<?php

namespace App\Filament\Pages\Settings;

use App\Models\Expense;
use App\Models\SiteSetting;
use App\Models\StableExtra;
use App\Services\WhatsApp\WhatsAppNotifier;
use App\Support\PhoneNumber;
use App\Support\StablePos;
use App\Support\WhatsAppSettings;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Cache;
use WallaceMartinss\FilamentEvolution\Models\WhatsappInstance;

class GeneralSettings extends Page implements HasForms
{
    use HasPageShield;
    use InteractsWithForms;

    /** The groups the "Load groups" button last read from Evolution: id => name */
    private const WHATSAPP_GROUPS_CACHE = 'whatsapp.evolution-groups';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return __('admin_navigation.settings');
    }

    protected static ?int $navigationSort = 10;

    protected string $view = 'filament.pages.settings.general-settings';

    public ?array $data = [];

    public function getTitle(): string
    {
        return __('general_settings.title');
    }

    public static function getNavigationLabel(): string
    {
        return __('general_settings.title');
    }

    public function mount(): void
    {
        $this->form->fill([
            'site_name_en' => SiteSetting::get('site_name_en', config('app.name', 'HRS')),
            'site_name_ar' => SiteSetting::get('site_name_ar', ''),
            'timezone' => SiteSetting::get('timezone', 'Asia/Muscat'),
            'time_format' => SiteSetting::get('time_format', '24'),
            'currency_code' => SiteSetting::get('currency_code', 'OMR'),
            'currency_symbol' => SiteSetting::get('currency_symbol', 'OMR'),
            'currency_icon' => SiteSetting::get('currency_icon'),
            'currency_decimals' => (string) SiteSetting::get('currency_decimals', 3),
            'thousands_separator' => SiteSetting::get('thousands_separator', 'comma'),
            'decimal_separator' => SiteSetting::get('decimal_separator', 'dot'),

            'contact_phone' => SiteSetting::get('contact_phone', ''),
            'contact_email' => SiteSetting::get('contact_email', ''),
            'footer_text_en' => SiteSetting::get('footer_text_en', ''),
            'footer_text_ar' => SiteSetting::get('footer_text_ar', ''),

            'site_logo' => SiteSetting::get('site_logo'),
            'app_logo' => SiteSetting::get('app_logo'),
            'favicon' => SiteSetting::get('favicon'),
            'primary_color' => SiteSetting::get('primary_color', '#05602b'),
            'secondary_color' => SiteSetting::get('secondary_color', '#0da74c'),
            'accent_color' => SiteSetting::get('accent_color', '#0ea5e9'),
            'panel_primary_color' => SiteSetting::get('panel_primary_color', '#16a34a'),
            'button_color' => SiteSetting::get('button_color', ''),
            'button_text_color' => SiteSetting::get('button_text_color', '#ffffff'),
            'heading_font' => SiteSetting::get('heading_font', 'fraunces'),
            'body_font' => SiteSetting::get('body_font', 'inter'),

            'terms_url_en' => SiteSetting::get('terms_url_en', ''),
            'terms_url_ar' => SiteSetting::get('terms_url_ar', ''),
            'privacy_url_en' => SiteSetting::get('privacy_url_en', ''),
            'privacy_url_ar' => SiteSetting::get('privacy_url_ar', ''),

            'module_promo_codes_enabled' => (bool) SiteSetting::get('module_promo_codes_enabled', true),
            'module_expenses_enabled' => Expense::enabled(),
            'module_cms_enabled' => (bool) SiteSetting::get('module_cms_enabled', true),
            'module_pos_enabled' => StablePos::enabled(),
            'module_extras_enabled' => StableExtra::enabled(),
            'pos_payment_methods' => StablePos::siteMethods(),

            'social_facebook_url' => SiteSetting::get('social_facebook_url', ''),
            'social_instagram_url' => SiteSetting::get('social_instagram_url', ''),
            'social_x_url' => SiteSetting::get('social_x_url', ''),
            'social_linkedin_url' => SiteSetting::get('social_linkedin_url', ''),
            'social_youtube_url' => SiteSetting::get('social_youtube_url', ''),
            'social_tiktok_url' => SiteSetting::get('social_tiktok_url', ''),
            'social_whatsapp_url' => SiteSetting::get('social_whatsapp_url', ''),
            'store_app_store_url' => SiteSetting::get('store_app_store_url', ''),
            'store_app_store_badge' => SiteSetting::get('store_app_store_badge'),
            'store_play_store_url' => SiteSetting::get('store_play_store_url', ''),
            'store_play_store_badge' => SiteSetting::get('store_play_store_badge'),
            'store_huawei_url' => SiteSetting::get('store_huawei_url', ''),
            'store_huawei_badge' => SiteSetting::get('store_huawei_badge'),

            'seo_meta_description' => SiteSetting::get('seo_meta_description', ''),
            'seo_og_image' => SiteSetting::get('seo_og_image'),

            'google_tag_manager_id' => SiteSetting::get('google_tag_manager_id', ''),
            'custom_header_scripts' => SiteSetting::get('custom_header_scripts', ''),
            'custom_body_scripts' => SiteSetting::get('custom_body_scripts', ''),

            'success_page_back_url' => SiteSetting::get('success_page_back_url', ''),
            'success_page_message_en' => SiteSetting::get('success_page_message_en', ''),
            'success_page_message_ar' => SiteSetting::get('success_page_message_ar', ''),
            'success_page_message_color' => SiteSetting::get('success_page_message_color', 'blue'),

            'image_compression_enabled' => (bool) SiteSetting::get('image_compression_enabled', true),
            'image_compression_quality' => (string) SiteSetting::get('image_compression_quality', 75),
            'image_compression_max_width' => (string) SiteSetting::get('image_compression_max_width', 2000),
            'image_compression_max_height' => (string) SiteSetting::get('image_compression_max_height', 2000),

            'whatsapp' => WhatsAppSettings::formState(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make('settings')
                    ->persistTabInQueryString()
                    ->tabs([
                        Tab::make(__('general_settings.tabs.general'))
                            ->icon('heroicon-o-identification')
                            ->schema([
                                Section::make(__('general_settings.sections.site_identity'))
                                    ->description(__('general_settings.sections.site_identity_desc'))
                                    ->schema([
                                        Grid::make(2)->schema([
                                            TextInput::make('site_name_en')
                                                ->label(__('general_settings.fields.site_name_en'))
                                                ->required()
                                                ->maxLength(255),

                                            TextInput::make('site_name_ar')
                                                ->label(__('general_settings.fields.site_name_ar'))
                                                ->required()
                                                ->maxLength(255),
                                        ]),
                                    ]),

                                Section::make(__('general_settings.sections.contact_info'))
                                    ->description(__('general_settings.sections.contact_info_desc'))
                                    ->schema([
                                        Grid::make(2)->schema([
                                            TextInput::make('contact_phone')
                                                ->label(__('general_settings.fields.contact_phone'))
                                                ->tel()
                                                ->maxLength(50),

                                            TextInput::make('contact_email')
                                                ->label(__('general_settings.fields.contact_email'))
                                                ->email()
                                                ->maxLength(255),
                                        ]),
                                    ]),

                                Section::make(__('general_settings.sections.footer'))
                                    ->description(__('general_settings.sections.footer_desc'))
                                    ->schema([
                                        RichEditor::make('footer_text_en')
                                            ->label(__('general_settings.fields.footer_text_en'))
                                            ->fileAttachmentsDisk('public'),

                                        RichEditor::make('footer_text_ar')
                                            ->label(__('general_settings.fields.footer_text_ar'))
                                            ->fileAttachmentsDisk('public'),
                                    ]),

                                Section::make(__('general_settings.sections.localization'))
                                    ->description(__('general_settings.sections.localization_desc'))
                                    ->schema([
                                        Grid::make(3)->schema([
                                            Select::make('timezone')
                                                ->label(__('general_settings.fields.timezone'))
                                                ->options(collect(\DateTimeZone::listIdentifiers())
                                                    ->mapWithKeys(fn ($tz) => [$tz => $tz]))
                                                ->searchable()
                                                ->required()
                                                ->native(false),

                                            Select::make('time_format')
                                                ->label(__('general_settings.fields.time_format'))
                                                ->options([
                                                    '24' => __('general_settings.fields.time_format_24'),
                                                    '12' => __('general_settings.fields.time_format_12'),
                                                ])
                                                ->required()
                                                ->native(false),

                                            Select::make('currency_code')
                                                ->label(__('general_settings.fields.currency_code'))
                                                ->options([
                                                    'OMR' => 'OMR — Omani Rial',
                                                    'USD' => 'USD — US Dollar',
                                                    'AED' => 'AED — UAE Dirham',
                                                    'SAR' => 'SAR — Saudi Riyal',
                                                    'QAR' => 'QAR — Qatari Riyal',
                                                    'KWD' => 'KWD — Kuwaiti Dinar',
                                                    'BHD' => 'BHD — Bahraini Dinar',
                                                    'EUR' => 'EUR — Euro',
                                                    'GBP' => 'GBP — British Pound',
                                                ])
                                                ->searchable()
                                                ->required()
                                                ->live()
                                                ->native(false)
                                                ->afterStateUpdated(function ($state, $set) {
                                                    $set('currency_symbol', $state);
                                                    // Rials and dinars have 1000 fils/baisa; the rest 100 cents.
                                                    $set('currency_decimals', in_array($state, ['OMR', 'KWD', 'BHD'], true) ? '3' : '2');
                                                }),

                                            TextInput::make('currency_symbol')
                                                ->label(__('general_settings.fields.currency_symbol'))
                                                ->required()
                                                ->maxLength(10),
                                        ]),

                                        Grid::make(3)->schema([
                                            Select::make('currency_decimals')
                                                ->label(__('general_settings.fields.currency_decimals'))
                                                ->options(['0' => '0 (2,300)', '1' => '1 (2,300.0)', '2' => '2 (2,300.00)', '3' => '3 (2,300.000)'])
                                                ->required()
                                                ->native(false),

                                            Select::make('thousands_separator')
                                                ->label(__('general_settings.fields.thousands_separator'))
                                                ->options($separators = [
                                                    'comma' => __('general_settings.fields.separator_comma'),
                                                    'dot' => __('general_settings.fields.separator_dot'),
                                                    'space' => __('general_settings.fields.separator_space'),
                                                    'none' => __('general_settings.fields.separator_none'),
                                                ])
                                                ->different('decimal_separator')
                                                ->required()
                                                ->native(false),

                                            Select::make('decimal_separator')
                                                ->label(__('general_settings.fields.decimal_separator'))
                                                ->options(array_intersect_key($separators, ['dot' => 1, 'comma' => 1]))
                                                ->required()
                                                ->native(false),
                                        ]),

                                        FileUpload::make('currency_icon')
                                            ->label(__('general_settings.fields.currency_icon'))
                                            ->helperText(__('general_settings.fields.currency_icon_helper'))
                                            ->acceptedFileTypes(['image/svg+xml'])
                                            ->disk('public')
                                            ->directory('branding')
                                            ->visibility('public'),
                                    ]),
                            ]),

                        Tab::make(__('general_settings.tabs.branding'))
                            ->icon('heroicon-o-paint-brush')
                            ->schema([
                                Section::make(__('general_settings.sections.logos'))
                                    ->description(__('general_settings.sections.logos_desc'))
                                    ->schema([
                                        Grid::make(3)->schema([
                                            FileUpload::make('site_logo')
                                                ->label(__('general_settings.fields.site_logo'))
                                                ->helperText(__('general_settings.fields.site_logo_helper'))
                                                ->image()
                                                ->disk('public')
                                                ->directory('branding')
                                                ->visibility('public'),

                                            FileUpload::make('app_logo')
                                                ->label(__('general_settings.fields.app_logo'))
                                                ->helperText(__('general_settings.fields.app_logo_helper'))
                                                ->image()
                                                ->disk('public')
                                                ->directory('branding')
                                                ->visibility('public'),

                                            FileUpload::make('favicon')
                                                ->label(__('general_settings.fields.favicon'))
                                                ->helperText(__('general_settings.fields.favicon_helper'))
                                                ->image()
                                                ->disk('public')
                                                ->directory('branding')
                                                ->visibility('public'),
                                        ]),
                                    ]),

                                Section::make(__('general_settings.sections.colors'))
                                    ->description(__('general_settings.sections.colors_desc'))
                                    ->schema([
                                        Grid::make(4)->schema([
                                            ColorPicker::make('primary_color')
                                                ->label(__('general_settings.fields.primary_color'))
                                                ->helperText(__('general_settings.fields.primary_color_helper')),

                                            ColorPicker::make('secondary_color')
                                                ->label(__('general_settings.fields.secondary_color'))
                                                ->helperText(__('general_settings.fields.secondary_color_helper')),

                                            ColorPicker::make('accent_color')
                                                ->label(__('general_settings.fields.accent_color'))
                                                ->helperText(__('general_settings.fields.accent_color_helper')),

                                            ColorPicker::make('panel_primary_color')
                                                ->label(__('general_settings.fields.panel_primary_color'))
                                                ->helperText(__('general_settings.fields.panel_primary_color_helper')),
                                        ]),

                                        Grid::make(2)->schema([
                                            ColorPicker::make('button_color')
                                                ->label(__('general_settings.fields.button_color'))
                                                ->helperText(__('general_settings.fields.button_color_helper')),

                                            ColorPicker::make('button_text_color')
                                                ->label(__('general_settings.fields.button_text_color'))
                                                ->helperText(__('general_settings.fields.button_text_color_helper')),
                                        ]),
                                    ]),

                                Section::make(__('general_settings.sections.typography'))
                                    ->description(__('general_settings.sections.typography_desc'))
                                    ->schema([
                                        Grid::make(2)->schema([
                                            Select::make('heading_font')
                                                ->label(__('general_settings.fields.heading_font'))
                                                ->helperText(__('general_settings.fields.heading_font_helper'))
                                                ->options(collect(config('fonts', []))->map(fn ($font) => $font['label']))
                                                ->native(false)
                                                ->required(),

                                            Select::make('body_font')
                                                ->label(__('general_settings.fields.body_font'))
                                                ->helperText(__('general_settings.fields.body_font_helper'))
                                                ->options(collect(config('fonts', []))->map(fn ($font) => $font['label']))
                                                ->native(false)
                                                ->required(),
                                        ]),
                                    ]),
                            ]),

                        Tab::make(__('general_settings.tabs.media'))
                            ->icon('heroicon-o-photo')
                            ->schema([
                                Section::make(__('general_settings.sections.image_compression'))
                                    ->description(__('general_settings.sections.image_compression_desc'))
                                    ->schema([
                                        Toggle::make('image_compression_enabled')
                                            ->label(__('general_settings.fields.image_compression_enabled'))
                                            ->helperText(__('general_settings.fields.image_compression_enabled_helper'))
                                            ->live(),

                                        Grid::make(3)->schema([
                                            TextInput::make('image_compression_quality')
                                                ->label(__('general_settings.fields.image_compression_quality'))
                                                ->helperText(__('general_settings.fields.image_compression_quality_helper'))
                                                ->numeric()
                                                ->minValue(1)
                                                ->maxValue(100)
                                                ->suffix('%')
                                                ->required()
                                                ->visible(fn (Get $get) => (bool) $get('image_compression_enabled')),

                                            TextInput::make('image_compression_max_width')
                                                ->label(__('general_settings.fields.image_compression_max_width'))
                                                ->helperText(__('general_settings.fields.image_compression_max_width_helper'))
                                                ->numeric()
                                                ->minValue(100)
                                                ->suffix('px')
                                                ->required()
                                                ->visible(fn (Get $get) => (bool) $get('image_compression_enabled')),

                                            TextInput::make('image_compression_max_height')
                                                ->label(__('general_settings.fields.image_compression_max_height'))
                                                ->helperText(__('general_settings.fields.image_compression_max_height_helper'))
                                                ->numeric()
                                                ->minValue(100)
                                                ->suffix('px')
                                                ->required()
                                                ->visible(fn (Get $get) => (bool) $get('image_compression_enabled')),
                                        ]),
                                    ]),
                            ]),

                        Tab::make(__('general_settings.tabs.terms'))
                            ->icon('heroicon-o-document-text')
                            ->schema([
                                Section::make(__('general_settings.sections.terms_url'))
                                    ->description(__('general_settings.sections.terms_url_desc'))
                                    ->schema([
                                        Grid::make(2)->schema([
                                            TextInput::make('terms_url_en')
                                                ->label(__('general_settings.fields.terms_url_en'))
                                                ->url()
                                                ->maxLength(255),

                                            TextInput::make('terms_url_ar')
                                                ->label(__('general_settings.fields.terms_url_ar'))
                                                ->url()
                                                ->maxLength(255),

                                            TextInput::make('privacy_url_en')
                                                ->label(__('general_settings.fields.privacy_url_en'))
                                                ->helperText(__('general_settings.fields.privacy_url_helper'))
                                                ->url()
                                                ->maxLength(255),

                                            TextInput::make('privacy_url_ar')
                                                ->label(__('general_settings.fields.privacy_url_ar'))
                                                ->url()
                                                ->maxLength(255),
                                        ]),
                                    ]),
                            ]),

                        Tab::make(__('general_settings.tabs.modules'))
                            ->icon('heroicon-o-squares-2x2')
                            ->schema([
                                Section::make(__('general_settings.sections.modules'))
                                    ->description(__('general_settings.sections.modules_desc'))
                                    ->schema([

                                        Toggle::make('module_promo_codes_enabled')
                                            ->label(__('general_settings.fields.module_promo_codes_enabled'))
                                            ->helperText(__('general_settings.fields.module_promo_codes_enabled_helper')),

                                        Toggle::make('module_expenses_enabled')
                                            ->label(__('general_settings.fields.module_expenses_enabled'))
                                            ->helperText(__('general_settings.fields.module_expenses_enabled_helper')),

                                        Toggle::make('module_extras_enabled')
                                            ->label(__('general_settings.fields.module_extras_enabled'))
                                            ->helperText(__('general_settings.fields.module_extras_enabled_helper')),

                                        Toggle::make('module_cms_enabled')
                                            ->label(__('general_settings.fields.module_cms_enabled'))
                                            ->helperText(__('general_settings.fields.module_cms_enabled_helper')),

                                        Toggle::make('module_pos_enabled')
                                            ->label(__('general_settings.fields.module_pos_enabled'))
                                            ->helperText(__('general_settings.fields.module_pos_enabled_helper'))
                                            ->live(),

                                        CheckboxList::make('pos_payment_methods')
                                            ->label(__('stable_pos.admin.methods'))
                                            ->helperText(__('stable_pos.admin.methods_help'))
                                            ->options(StablePos::options())
                                            ->columns(3)
                                            ->required()
                                            ->visible(fn (Get $get) => (bool) $get('module_pos_enabled')),
                                    ]),
                            ]),

                        Tab::make(__('general_settings.tabs.social_media'))
                            ->icon('heroicon-o-share')
                            ->schema([
                                Section::make(__('general_settings.sections.social_media'))
                                    ->description(__('general_settings.sections.social_media_desc'))
                                    ->schema([
                                        Grid::make(2)->schema([
                                            TextInput::make('social_facebook_url')
                                                ->label(__('general_settings.fields.social_facebook_url'))
                                                ->url()
                                                ->maxLength(255),

                                            TextInput::make('social_instagram_url')
                                                ->label(__('general_settings.fields.social_instagram_url'))
                                                ->url()
                                                ->maxLength(255),

                                            TextInput::make('social_x_url')
                                                ->label(__('general_settings.fields.social_x_url'))
                                                ->url()
                                                ->maxLength(255),

                                            TextInput::make('social_linkedin_url')
                                                ->label(__('general_settings.fields.social_linkedin_url'))
                                                ->url()
                                                ->maxLength(255),

                                            TextInput::make('social_youtube_url')
                                                ->label(__('general_settings.fields.social_youtube_url'))
                                                ->url()
                                                ->maxLength(255),

                                            TextInput::make('social_tiktok_url')
                                                ->label(__('general_settings.fields.social_tiktok_url'))
                                                ->url()
                                                ->maxLength(255),

                                            TextInput::make('social_whatsapp_url')
                                                ->label(__('general_settings.fields.social_whatsapp_url'))
                                                ->helperText(__('general_settings.fields.social_whatsapp_url_helper'))
                                                ->url()
                                                ->maxLength(255),
                                        ]),
                                    ]),

                                Section::make(__('general_settings.sections.app_stores'))
                                    ->description(__('general_settings.sections.app_stores_desc'))
                                    ->schema([
                                        Grid::make(3)->schema([
                                            Grid::make(1)->schema([
                                                TextInput::make('store_app_store_url')
                                                    ->label(__('general_settings.fields.store_app_store_url'))
                                                    ->url()
                                                    ->maxLength(255),

                                                FileUpload::make('store_app_store_badge')
                                                    ->label(__('general_settings.fields.store_badge'))
                                                    ->image()
                                                    ->disk('public')
                                                    ->directory('branding')
                                                    ->visibility('public'),
                                            ]),

                                            Grid::make(1)->schema([
                                                TextInput::make('store_play_store_url')
                                                    ->label(__('general_settings.fields.store_play_store_url'))
                                                    ->url()
                                                    ->maxLength(255),

                                                FileUpload::make('store_play_store_badge')
                                                    ->label(__('general_settings.fields.store_badge'))
                                                    ->image()
                                                    ->disk('public')
                                                    ->directory('branding')
                                                    ->visibility('public'),
                                            ]),

                                            Grid::make(1)->schema([
                                                TextInput::make('store_huawei_url')
                                                    ->label(__('general_settings.fields.store_huawei_url'))
                                                    ->url()
                                                    ->maxLength(255),

                                                FileUpload::make('store_huawei_badge')
                                                    ->label(__('general_settings.fields.store_badge'))
                                                    ->image()
                                                    ->disk('public')
                                                    ->directory('branding')
                                                    ->visibility('public'),
                                            ]),
                                        ]),
                                    ]),
                            ]),

                        Tab::make(__('general_settings.tabs.success_page'))
                            ->icon('heroicon-o-check-circle')
                            ->schema([
                                Section::make(__('general_settings.sections.success_page_link'))
                                    ->description(__('general_settings.sections.success_page_link_desc'))
                                    ->schema([
                                        TextInput::make('success_page_back_url')
                                            ->label(__('general_settings.fields.success_page_back_url'))
                                            ->helperText(__('general_settings.fields.success_page_back_url_helper'))
                                            ->url()
                                            ->maxLength(255),
                                    ]),

                                Section::make(__('general_settings.sections.success_page_message'))
                                    ->description(__('general_settings.sections.success_page_message_desc'))
                                    ->schema([
                                        Grid::make(2)->schema([
                                            Textarea::make('success_page_message_en')
                                                ->label(__('general_settings.fields.success_page_message_en'))
                                                ->maxLength(500)
                                                ->rows(3),

                                            Textarea::make('success_page_message_ar')
                                                ->label(__('general_settings.fields.success_page_message_ar'))
                                                ->maxLength(500)
                                                ->rows(3),
                                        ]),

                                        Select::make('success_page_message_color')
                                            ->label(__('general_settings.fields.success_page_message_color'))
                                            ->options([
                                                'gray' => __('general_settings.fields.color_gray'),
                                                'blue' => __('general_settings.fields.color_blue'),
                                                'green' => __('general_settings.fields.color_green'),
                                                'red' => __('general_settings.fields.color_red'),
                                                'yellow' => __('general_settings.fields.color_yellow'),
                                                'purple' => __('general_settings.fields.color_purple'),
                                            ])
                                            ->native(false)
                                            ->required(),
                                    ]),
                            ]),

                        Tab::make(__('general_settings.tabs.seo'))
                            ->icon('heroicon-o-magnifying-glass')
                            ->schema([
                                Section::make(__('general_settings.sections.seo'))
                                    ->description(__('general_settings.sections.seo_desc'))
                                    ->schema([
                                        Textarea::make('seo_meta_description')
                                            ->label(__('general_settings.fields.seo_meta_description'))
                                            ->helperText(__('general_settings.fields.seo_meta_description_helper'))
                                            ->maxLength(300)
                                            ->rows(3),

                                        FileUpload::make('seo_og_image')
                                            ->label(__('general_settings.fields.seo_og_image'))
                                            ->helperText(__('general_settings.fields.seo_og_image_helper'))
                                            ->image()
                                            ->disk('public')
                                            ->directory('branding')
                                            ->visibility('public'),
                                    ]),
                            ]),

                        Tab::make(__('general_settings.tabs.integrations'))
                            ->icon('heroicon-o-puzzle-piece')
                            ->schema([
                                Section::make(__('general_settings.sections.google_tag_manager'))
                                    ->description(__('general_settings.sections.google_tag_manager_desc'))
                                    ->schema([
                                        TextInput::make('google_tag_manager_id')
                                            ->label(__('general_settings.fields.google_tag_manager_id'))
                                            ->helperText(__('general_settings.fields.google_tag_manager_id_helper'))
                                            ->regex('/^GTM-[A-Za-z0-9]+$/')
                                            ->maxLength(20)
                                            ->placeholder('GTM-XXXXXXX'),
                                    ]),

                                Section::make(__('general_settings.sections.custom_scripts'))
                                    ->description(__('general_settings.sections.custom_scripts_desc'))
                                    ->schema([
                                        Textarea::make('custom_header_scripts')
                                            ->label(__('general_settings.fields.custom_header_scripts'))
                                            ->helperText(__('general_settings.fields.custom_header_scripts_helper'))
                                            ->rows(8)
                                            ->extraInputAttributes(['class' => 'font-mono text-sm', 'dir' => 'ltr'])
                                            ->columnSpanFull(),

                                        Textarea::make('custom_body_scripts')
                                            ->label(__('general_settings.fields.custom_body_scripts'))
                                            ->helperText(__('general_settings.fields.custom_body_scripts_helper'))
                                            ->rows(8)
                                            ->extraInputAttributes(['class' => 'font-mono text-sm', 'dir' => 'ltr'])
                                            ->columnSpanFull(),
                                    ]),
                            ]),

                        $this->whatsAppTab(),
                    ])
                    ->columnSpanFull(),
            ])
            ->statePath('data');
    }

    private function whatsAppTab(): Tab
    {
        return Tab::make(__('admin_whatsapp.tab'))
            ->icon('heroicon-o-chat-bubble-left-right')
            ->schema([
                Section::make(__('admin_whatsapp.sections.alerts'))
                    ->description(__('admin_whatsapp.sections.alerts_desc'))
                    ->columns(2)
                    ->schema([
                        Text::make(fn (): string => filled(config('filament-evolution.api.base_url')) && filled(config('filament-evolution.api.api_key'))
                            ? __('admin_whatsapp.api.configured', ['url' => parse_url((string) config('filament-evolution.api.base_url'), PHP_URL_HOST) ?: config('filament-evolution.api.base_url')])
                            : __('admin_whatsapp.api.missing'))
                            ->columnSpanFull(),

                        Toggle::make('whatsapp.enabled')
                            ->label(__('admin_whatsapp.fields.enabled'))
                            ->columnSpanFull(),

                        Select::make('whatsapp.instance_id')
                            ->label(__('admin_whatsapp.fields.instance'))
                            ->helperText(__('admin_whatsapp.fields.instance_helper'))
                            ->placeholder(__('admin_whatsapp.fields.instance_placeholder'))
                            ->options(fn (): array => WhatsappInstance::query()->orderBy('name')->get()
                                ->mapWithKeys(fn (WhatsappInstance $instance) => [
                                    $instance->id => trim($instance->name.' ('.$instance->number.') · '.($instance->status?->getLabel() ?? '')),
                                ])->all())
                            ->columnSpanFull(),

                        Actions::make([
                            Action::make('sendWhatsAppTest')
                                ->label(__('admin_whatsapp.actions.test'))
                                ->icon('heroicon-o-paper-airplane')
                                ->color('gray')
                                ->modalHeading(__('admin_whatsapp.actions.test'))
                                ->modalDescription(__('admin_whatsapp.actions.test_desc'))
                                ->schema([
                                    TextInput::make('phone')
                                        ->label(__('admin_whatsapp.fields.test_phone'))
                                        ->tel()
                                        ->required()
                                        ->default(fn (): ?string => WhatsAppSettings::recipients()[0] ?? null),
                                ])
                                ->action(function (array $data): void {
                                    if (! PhoneNumber::normalize($data['phone'] ?? null)) {
                                        Notification::make()->title(__('admin_whatsapp.notifications.bad_phone'))->danger()->send();

                                        return;
                                    }

                                    $log = app(WhatsAppNotifier::class)->send(
                                        $data['phone'],
                                        __('whatsapp.test', ['site' => SiteSetting::siteName()]),
                                        'test',
                                    );

                                    $log->status === 'sent'
                                        ? Notification::make()->title(__('admin_whatsapp.notifications.test_sent'))->success()->send()
                                        : Notification::make()->title(__('admin_whatsapp.notifications.test_failed'))->body((string) $log->error)->danger()->persistent()->send();
                                }),
                        ])->key('whatsappTestActions')->columnSpanFull(),
                    ]),

                Section::make(__('admin_whatsapp.sections.recipients'))
                    ->description(__('admin_whatsapp.sections.recipients_desc'))
                    ->schema([
                        Repeater::make('whatsapp.recipients')
                            ->hiddenLabel()
                            ->schema([
                                TextInput::make('name')
                                    ->label(__('admin_whatsapp.fields.recipient_name'))
                                    ->maxLength(100),
                                TextInput::make('phone')
                                    ->label(__('admin_whatsapp.fields.recipient_phone'))
                                    ->helperText(__('admin_whatsapp.fields.recipient_phone_helper'))
                                    ->tel()
                                    ->required()
                                    ->maxLength(20)
                                    ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail): void {
                                        if (strlen((string) PhoneNumber::normalize($value)) < 8) {
                                            $fail(__('admin_whatsapp.notifications.bad_phone'));
                                        }
                                    })
                                    ->extraInputAttributes(['dir' => 'ltr']),
                            ])
                            ->columns(2)
                            ->defaultItems(0)
                            ->addActionLabel(__('admin_whatsapp.fields.add_recipient'))
                            ->reorderable(false),
                    ]),

                Section::make(__('admin_whatsapp.sections.groups'))
                    ->description(__('admin_whatsapp.sections.groups_desc'))
                    ->headerActions([
                        Action::make('loadWhatsAppGroups')
                            ->label(__('admin_whatsapp.actions.load_groups'))
                            ->icon('heroicon-o-arrow-path')
                            ->color('gray')
                            ->action(function (): void {
                                try {
                                    $groups = app(WhatsAppNotifier::class)->fetchGroups();
                                } catch (\Throwable $e) {
                                    report($e);
                                    Notification::make()->title(__('admin_whatsapp.notifications.groups_failed'))->body($e->getMessage())->danger()->persistent()->send();

                                    return;
                                }

                                Cache::put(self::WHATSAPP_GROUPS_CACHE, $groups, now()->addDay());
                                Notification::make()->title(__('admin_whatsapp.notifications.groups_loaded', ['count' => count($groups)]))->success()->send();
                            }),
                    ])
                    ->schema([
                        Repeater::make('whatsapp.groups')
                            ->hiddenLabel()
                            ->schema([
                                Hidden::make('name'),
                                Select::make('jid')
                                    ->label(__('admin_whatsapp.fields.group'))
                                    ->helperText(__('admin_whatsapp.fields.group_helper'))
                                    ->placeholder(__('admin_whatsapp.fields.group_placeholder'))
                                    // the saved groups, plus the list loaded by the button: Evolution is far too slow to ask on every page load
                                    ->options(fn (Get $get): array => [
                                        ...array_column(WhatsAppSettings::groupRows(), 'name', 'jid'),
                                        ...(WhatsAppSettings::isGroup($get('jid')) ? [$get('jid') => $get('name') ?: $get('jid')] : []),
                                        ...Cache::get(self::WHATSAPP_GROUPS_CACHE, []),
                                    ])
                                    ->searchable()
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(fn (?string $state, Set $set) => $set('name', Cache::get(self::WHATSAPP_GROUPS_CACHE, [])[$state] ?? '')),
                                CheckboxList::make('alerts')
                                    ->label(__('admin_whatsapp.fields.group_alerts'))
                                    ->options(collect(WhatsAppSettings::GROUP_ALERTS)->mapWithKeys(fn (string $type) => [$type => __('whatsapp.post_types.'.$type)])->all())
                                    ->columns(2)
                                    ->required(),
                                ToggleButtons::make('language')
                                    ->label(__('admin_whatsapp.fields.group_language'))
                                    ->options([
                                        WhatsAppSettings::GROUP_BOTH => __('admin_whatsapp.fields.group_language_both'),
                                        ...collect(config('languages.available'))->map(fn (array $language, string $locale) => __('admin_whatsapp.fields.group_language_'.$locale))->all(),
                                    ])
                                    ->default(WhatsAppSettings::GROUP_BOTH)
                                    ->inline()
                                    ->helperText(__('admin_whatsapp.fields.group_language_helper')),
                            ])
                            ->itemLabel(fn (array $state): ?string => ($state['name'] ?? '') ?: ($state['jid'] ?? null))
                            ->defaultItems(0)
                            ->addActionLabel(__('admin_whatsapp.fields.add_group'))
                            ->reorderable(false),
                    ]),

                Section::make(__('admin_whatsapp.sections.types'))
                    ->columns(2)
                    ->schema(collect(WhatsAppSettings::ALERTS)
                        ->map(fn (string $type) => Toggle::make('whatsapp.alerts.'.$type)->label(__('whatsapp.post_types.'.$type)))
                        ->all()),

                Section::make(__('admin_whatsapp.sections.codes'))
                    ->description(__('admin_whatsapp.sections.codes_desc'))
                    ->schema([
                        ToggleButtons::make('whatsapp.codes')
                            ->label(__('admin_whatsapp.fields.codes'))
                            ->boolean(__('admin_whatsapp.fields.codes_whatsapp'), __('admin_whatsapp.fields.codes_sms'))
                            ->icons([1 => 'heroicon-o-chat-bubble-left-right', 0 => 'heroicon-o-device-phone-mobile'])
                            ->colors([1 => 'success', 0 => 'gray'])
                            ->inline()
                            ->helperText(__('admin_whatsapp.fields.codes_helper')),
                    ]),
            ]);
    }

    public function save(): void
    {
        $state = $this->form->getState();

        $typed = [
            'site_name_en' => 'text',
            'site_name_ar' => 'text',
            'contact_phone' => 'text',
            'contact_email' => 'text',
            'footer_text_en' => 'richtext',
            'footer_text_ar' => 'richtext',
            'timezone' => 'text',
            'time_format' => 'text',
            'currency_code' => 'text',
            'currency_symbol' => 'text',
            'currency_icon' => 'file',
            'currency_decimals' => 'number',
            'thousands_separator' => 'text',
            'decimal_separator' => 'text',
            'site_logo' => 'file',
            'app_logo' => 'file',
            'favicon' => 'file',
            'primary_color' => 'color',
            'secondary_color' => 'color',
            'accent_color' => 'color',
            'panel_primary_color' => 'color',
            'button_color' => 'color',
            'button_text_color' => 'color',
            'heading_font' => 'text',
            'body_font' => 'text',
            'terms_url_en' => 'text',
            'terms_url_ar' => 'text',
            'privacy_url_en' => 'text',
            'privacy_url_ar' => 'text',
            'social_facebook_url' => 'text',
            'social_instagram_url' => 'text',
            'social_x_url' => 'text',
            'social_linkedin_url' => 'text',
            'social_youtube_url' => 'text',
            'social_tiktok_url' => 'text',
            'social_whatsapp_url' => 'text',
            'store_app_store_url' => 'text',
            'store_app_store_badge' => 'file',
            'store_play_store_url' => 'text',
            'store_play_store_badge' => 'file',
            'store_huawei_url' => 'text',
            'store_huawei_badge' => 'file',
            'seo_meta_description' => 'text',
            'seo_og_image' => 'file',
            'google_tag_manager_id' => 'text',
            'custom_header_scripts' => 'text',
            'custom_body_scripts' => 'text',
            'success_page_back_url' => 'text',
            'success_page_message_en' => 'text',
            'success_page_message_ar' => 'text',
            'success_page_message_color' => 'text',
            'image_compression_quality' => 'number',
            'image_compression_max_width' => 'number',
            'image_compression_max_height' => 'number',
        ];

        foreach ($typed as $key => $type) {
            SiteSetting::set($key, (string) ($state[$key] ?? ''), $type, null, 'general_settings');
        }

        $booleans = [
            'module_promo_codes_enabled',
            'module_expenses_enabled',
            'module_extras_enabled',
            'module_cms_enabled',
            'module_pos_enabled',
            'image_compression_enabled',
        ];

        foreach ($booleans as $key) {
            SiteSetting::set($key, ! empty($state[$key]), 'boolean', null, 'general_settings');
        }

        if (array_key_exists('pos_payment_methods', $state)) {
            SiteSetting::set('pos_payment_methods', json_encode(array_values(array_intersect(StablePos::METHODS, (array) $state['pos_payment_methods']))), 'text', null, 'general_settings');
        }

        WhatsAppSettings::save($state['whatsapp'] ?? []);

        SiteSetting::clearCache();

        Notification::make()
            ->title(__('general_settings.notifications.updated'))
            ->success()
            ->send();
    }
}
