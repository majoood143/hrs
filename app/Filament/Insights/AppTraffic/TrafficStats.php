<?php

namespace App\Filament\Insights\AppTraffic;

use App\Filament\Pages\MobileApp\AppTraffic as AppTrafficPage;
use App\Support\MobileApp\AppTraffic;
use App\Support\MobileApp\PushInsights;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Phones today, then phones, new installs and screens viewed in the page's period against the days just before it or a year earlier. */
class TrafficStats extends StatsOverviewWidget
{
    use ReadsTrafficReport;

    protected static bool $isDiscovered = false;

    protected ?string $pollingInterval = null;

    public static function canView(): bool
    {
        return AppTrafficPage::canAccess();
    }

    protected function getStats(): array
    {
        $r = $this->report();
        // today whatever the period, like the realtime card in Google Analytics
        [$yesterday, $today] = array_slice(AppTraffic::report('last_7')['active'], -2);

        return [
            Stat::make(__('admin_widgets.traffic.today'), number_format($today))
                ->description(__('admin_widgets.traffic.yesterday', ['count' => number_format($yesterday)]))
                ->descriptionIcon('heroicon-m-device-phone-mobile')
                ->color('primary'),
            $this->compared($r['compare'], 'phones', $r['phones'], $r['phones_before'])->chart($r['active']),
            $this->compared($r['compare'], 'installs', $r['installs_total'], $r['installs_before'])->chart($r['installs']),
            $this->compared($r['compare'], 'views', $r['views'], $r['views_before']),
        ];
    }

    private function compared(string $compare, string $key, int $now, int $before): Stat
    {
        $change = PushInsights::change($now, $before);

        return Stat::make(__('admin_widgets.traffic.'.$key), number_format($now))
            ->description($change === null
                ? __('admin_widgets.traffic.no_'.$compare)
                : __('admin_widgets.traffic.vs_'.$compare, ['change' => ($change > 0 ? '+' : '').$change.'%']))
            ->descriptionIcon(($change ?? 0) >= 0 ? 'heroicon-m-arrow-trending-up' : 'heroicon-m-arrow-trending-down')
            ->color(($change ?? 0) >= 0 ? 'success' : 'warning');
    }
}
