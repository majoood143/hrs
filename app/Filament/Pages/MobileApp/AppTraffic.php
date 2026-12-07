<?php

namespace App\Filament\Pages\MobileApp;

use App\Filament\Insights\AppTraffic\TrafficChart;
use App\Filament\Insights\AppTraffic\TrafficPlatforms;
use App\Filament\Insights\AppTraffic\TrafficSections;
use App\Filament\Insights\AppTraffic\TrafficStats;
use Filament\Pages\Dashboard as BaseDashboard;

/** How much the Muhra app is used: active phones, new installs, iPhone / Android and what people look at. */
class AppTraffic extends BaseDashboard
{
    protected static string $routePath = 'mobile-app/traffic';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?int $navigationSort = 4;

    /** The same people who see the installs on Notifications. */
    public static function canAccess(): bool
    {
        return auth()->user()?->can('ViewAny:PushCampaign') ?? false;
    }

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return __('admin_navigation.mobile_app');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin_widgets.traffic.title');
    }

    public function getTitle(): string
    {
        return __('admin_widgets.traffic.title');
    }

    public function getSubheading(): string
    {
        return __('admin_widgets.traffic.subheading');
    }

    public function getColumns(): int|array
    {
        return ['default' => 1, 'xl' => 3];
    }

    public function getWidgets(): array
    {
        return [TrafficStats::class, TrafficChart::class, TrafficPlatforms::class, TrafficSections::class];
    }
}
