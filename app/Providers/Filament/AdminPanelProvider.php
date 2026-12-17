<?php

namespace App\Providers\Filament;

use App\Filament\Insights;
use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\Dashboard;
use App\Filament\Support\ListingViews;
use App\Models\SiteSetting;
use Ardavan\FilamentFileExplorer\FilamentFileExplorerPlugin;
use BezhanSalleh\FilamentShield\FilamentShieldPlugin;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use LaBoiteACode\FilamentDashboardWidgets\FilamentDashboardWidgetsPlugin;
use MarcoGermani87\FilamentCaptcha\FilamentCaptcha;
use Packstub\FormBuilder\FormBuilderPlugin;
use Rmsramos\Activitylog\ActivitylogPlugin;
use ShuvroRoy\FilamentSpatieLaravelBackup\FilamentSpatieLaravelBackupPlugin;
use ShuvroRoy\FilamentSpatieLaravelHealth\FilamentSpatieLaravelHealthPlugin;
use WallaceMartinss\FilamentEvolution\FilamentEvolutionPlugin;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            // the bell: refunds due (SendRefundDueAlerts)
            ->databaseNotifications()
            ->id('admin')
            ->path('admin')
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->login(Login::class)
            ->profile()
            ->passwordReset()
            ->brandName(fn () => SiteSetting::siteName())
            ->brandLogo(fn () => SiteSetting::appLogoUrl())
            ->favicon(fn () => SiteSetting::faviconUrl())
            ->colors([
                'primary' => Color::Slate,
            ])
            ->sidebarCollapsibleOnDesktop()
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->widgets([
                // Widgets\AccountWidget::class,
                // Widgets\FilamentInfoWidget::class,
            ])
            // The Stable insights page's widgets live outside the discovered folders: Livewire must know
            // them by name, or every request after the first render (filters, lazy loading) answers 419.
            ->livewireComponents([
                Insights\InsightsKpis::class,
                Insights\InsightsSalesChart::class,
                Insights\InsightsTopStables::class,
                Insights\InsightsOccupancy::class,
                Insights\InsightsTopServices::class,
                Insights\AppTraffic\TrafficStats::class,
                Insights\AppTraffic\TrafficChart::class,
                Insights\AppTraffic\TrafficPlatforms::class,
                Insights\AppTraffic\TrafficSections::class,
                Insights\AppTraffic\TrafficVersions::class,
                ListingViews\ListingViewsStats::class,
                ListingViews\RecordViewsStats::class,
                ListingViews\AppViewsChart::class,
                ListingViews\TopViewedListings::class,
            ])
            ->navigationItems([
                NavigationItem::make('api_docs')
                    ->label(__('admin_navigation.api_docs'))
                    ->icon('heroicon-o-code-bracket')
                    ->group(__('admin_navigation.system'))
                    ->url('/docs/api', shouldOpenInNewTab: true)
                    ->visible(fn (): bool => Gate::allows('viewApiDocs')),
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->plugins([
                FilamentShieldPlugin::make(),
                // Both plugins let every panel user in unless told otherwise; gate them with
                // the Shield page permissions (View:HealthCheckResults / View:Backups).
                FilamentSpatieLaravelHealthPlugin::make()
                    ->authorize(fn (): bool => (bool) auth()->user()?->can('View:HealthCheckResults')),
                FilamentSpatieLaravelBackupPlugin::make()
                    ->authorize(fn (): bool => (bool) auth()->user()?->can('View:Backups')),
                ActivitylogPlugin::make(),
                FilamentCaptcha::make(),
                FilamentDashboardWidgetsPlugin::make(),
                FilamentFileExplorerPlugin::make(),
                FormBuilderPlugin::make()->navigationGroup(__('cms.navigation.group')),
                // WhatsApp through Evolution API: instances (QR connect), sent messages, webhook log.
                // Admin alerts use it via App\Services\WhatsApp\WhatsAppNotifier.
                FilamentEvolutionPlugin::make()
                    ->whatsappInstanceResource()
                    ->viewMessageHistory()
                    ->viewWebhookLogs(),
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
