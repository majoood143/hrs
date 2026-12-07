<?php

namespace App\Filament\Insights\AppTraffic;

use App\Filament\Pages\MobileApp\AppTraffic as AppTrafficPage;
use App\Support\MobileApp\AppTraffic;
use LaBoiteACode\FilamentDashboardWidgets\Data\BreakdownItem;
use LaBoiteACode\FilamentDashboardWidgets\Widgets\BreakdownWidget;

/** Screens viewed per section of the app, most viewed first. */
class TrafficSections extends BreakdownWidget
{
    protected static bool $isDiscovered = false;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return AppTrafficPage::canAccess();
    }

    public function getHeading(): string
    {
        return __('admin_widgets.traffic.sections_heading');
    }

    public function getHeadingDescription(): string
    {
        return __('admin_widgets.traffic.sections_description');
    }

    protected function getItems(): array
    {
        $sections = AppTraffic::report()['sections'];

        return array_map(fn (string $label, int $views) => BreakdownItem::make(__($label), $views)->color('primary')->icon('heroicon-o-eye'), array_keys($sections), $sections);
    }

    /** Every section: the list is short and the tail is what the admin looks for too. */
    protected function getLimit(): ?int
    {
        return null;
    }
}
