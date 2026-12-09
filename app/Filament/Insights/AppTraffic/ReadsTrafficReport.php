<?php

namespace App\Filament\Insights\AppTraffic;

use App\Support\MobileApp\AppTraffic;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

/** The App traffic widgets show the period picked in the page's filters. */
trait ReadsTrafficReport
{
    use InteractsWithPageFilters;

    /** @return array<string, mixed> */
    protected function report(): array
    {
        return AppTraffic::report((string) ($this->pageFilters['period'] ?? AppTraffic::DEFAULT_PERIOD), $this->pageFilters['date_from'] ?? null, $this->pageFilters['date_to'] ?? null, (string) ($this->pageFilters['compare'] ?? 'previous'));
    }
}
