<?php

namespace App\Filament\Insights\AppTraffic;

use App\Filament\Pages\MobileApp\AppTraffic as AppTrafficPage;
use App\Support\MobileApp\AppTraffic;
use Carbon\CarbonImmutable;
use LaBoiteACode\FilamentDashboardWidgets\Data\ChartSeries;
use LaBoiteACode\FilamentDashboardWidgets\Widgets\ComparisonChartWidget;

/** Active phones and new installs per day. */
class TrafficChart extends ComparisonChartWidget
{
    protected static bool $isDiscovered = false;

    protected int|string|array $columnSpan = ['default' => 1, 'xl' => 2];

    public static function canView(): bool
    {
        return AppTrafficPage::canAccess();
    }

    public function getHeading(): string
    {
        return __('admin_widgets.traffic.chart_heading', ['days' => AppTraffic::DAYS]);
    }

    protected function getLabels(): array
    {
        return array_map(fn (string $day) => CarbonImmutable::parse($day)->translatedFormat('j M'), AppTraffic::report()['days']);
    }

    protected function getSeries(): array
    {
        $r = AppTraffic::report();

        return [
            ChartSeries::make(__('admin_widgets.traffic.active'))->values($r['active'])->color('info')->filled(),
            ChartSeries::make(__('admin_widgets.traffic.new'))->values($r['installs'])->color('success'),
        ];
    }
}
