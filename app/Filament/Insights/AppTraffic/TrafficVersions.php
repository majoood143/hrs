<?php

namespace App\Filament\Insights\AppTraffic;

use App\Filament\Pages\MobileApp\AppTraffic as AppTrafficPage;
use App\Support\MobileApp\PushInsights;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** The active phones and new installs on each app version, newest version first. */
class TrafficVersions extends TableWidget
{
    use ReadsTrafficReport;

    protected static bool $isDiscovered = false;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return AppTrafficPage::canAccess();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('admin_widgets.traffic.versions_heading'))
            ->description(__('admin_widgets.traffic.versions_description'))
            ->records(function (): array {
                $r = $this->report();

                return array_map(fn (array $v) => [
                    ...$v,
                    'version' => $v['version'] ?? __('admin_widgets.traffic.version_unknown'),
                    'share' => PushInsights::rate($v['phones'], $r['phones']).'%',
                ], $r['versions']);
            })
            ->columns([
                TextColumn::make('version')->label(__('admin_widgets.traffic.version'))->icon('heroicon-o-tag'),
                TextColumn::make('phones')->label(__('admin_widgets.traffic.active'))->numeric(),
                TextColumn::make('share')->label(__('admin_widgets.traffic.share')),
                TextColumn::make('ios')->label(__('admin_widgets.traffic.ios'))->numeric(),
                TextColumn::make('android')->label(__('admin_widgets.traffic.android'))->numeric(),
                TextColumn::make('installs')->label(__('admin_widgets.traffic.new'))->numeric(),
            ])
            ->paginated(false)
            ->emptyStateHeading(__('admin_widgets.traffic.versions_empty'))
            ->emptyStateIcon('heroicon-o-device-phone-mobile');
    }
}
