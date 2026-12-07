<?php

namespace App\Filament\Insights\AppTraffic;

use App\Filament\Pages\MobileApp\AppTraffic as AppTrafficPage;
use App\Support\MobileApp\AppTraffic;
use LaBoiteACode\FilamentDashboardWidgets\Data\BreakdownItem;
use LaBoiteACode\FilamentDashboardWidgets\Widgets\BreakdownWidget;

/** The active phones, iPhone against Android. */
class TrafficPlatforms extends BreakdownWidget
{
    protected static bool $isDiscovered = false;

    public static function canView(): bool
    {
        return AppTrafficPage::canAccess();
    }

    public function getHeading(): string
    {
        return __('admin_widgets.traffic.platforms_heading');
    }

    protected function getItems(): array
    {
        $platforms = AppTraffic::report()['platforms'];

        return [
            BreakdownItem::make(__('admin_widgets.traffic.ios'), $platforms['ios'])->color('info')->icon('heroicon-o-device-phone-mobile'),
            BreakdownItem::make(__('admin_widgets.traffic.android'), $platforms['android'])->color('success')->icon('heroicon-o-device-phone-mobile'),
        ];
    }
}
