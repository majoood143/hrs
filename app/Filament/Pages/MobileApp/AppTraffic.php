<?php

namespace App\Filament\Pages\MobileApp;

use App\Filament\Insights\AppTraffic\TrafficChart;
use App\Filament\Insights\AppTraffic\TrafficPlatforms;
use App\Filament\Insights\AppTraffic\TrafficSections;
use App\Filament\Insights\AppTraffic\TrafficStats;
use App\Filament\Insights\AppTraffic\TrafficVersions;
use App\Models\BookingSlot;
use App\Services\Exports\ExportCsv;
use App\Services\Exports\ExportDocument;
use App\Services\Exports\ExportPdf;
use App\Support\MobileApp\AppTraffic as Traffic;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * How much the Muhra app is used: active phones, new installs, iPhone / Android and what people look at,
 * over a period picked like in Google Analytics (presets or a custom range), exported as CSV or PDF.
 */
class AppTraffic extends BaseDashboard
{
    use HasFiltersForm;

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
        $r = $this->report();

        return __('admin_widgets.traffic.range', [
            'period' => $this->day($r['first']).' – '.$this->day($r['last']),
            'previous' => $this->day($r['previous_first']).' – '.$this->day($r['previous_last']),
        ]).' '.__('admin_widgets.traffic.subheading');
    }

    public function filtersForm(Schema $schema): Schema
    {
        $today = fn () => CarbonImmutable::now(BookingSlot::timezone())->toDateString();

        return $schema->components([
            Select::make('period')
                ->label(__('admin_widgets.traffic.period'))
                ->options(collect(Traffic::PERIODS)->mapWithKeys(fn (string $p) => [$p => __('admin_widgets.traffic.periods.'.$p)])->all())
                ->default(Traffic::DEFAULT_PERIOD)
                ->selectablePlaceholder(false)
                ->native(false)
                ->live(),
            DatePicker::make('date_from')
                ->label(__('admin_widgets.traffic.date_from'))
                ->maxDate($today)
                ->required(fn (Get $get) => $get('period') === 'custom')
                ->visible(fn (Get $get) => $get('period') === 'custom'),
            DatePicker::make('date_to')
                ->label(__('admin_widgets.traffic.date_to'))
                ->maxDate($today)
                ->required(fn (Get $get) => $get('period') === 'custom')
                ->visible(fn (Get $get) => $get('period') === 'custom'),
            Select::make('compare')
                ->label(__('admin_widgets.traffic.compare'))
                ->options(collect(Traffic::COMPARE)->mapWithKeys(fn (string $c) => [$c => __('admin_widgets.traffic.compare_options.'.$c)])->all())
                ->default('previous')
                ->selectablePlaceholder(false)
                ->native(false),
        ])->columns(['default' => 1, 'md' => 4]);
    }

    protected function getHeaderActions(): array
    {
        $actions = [];

        foreach (['days', 'sections', 'versions'] as $table) {
            foreach (['csv', 'pdf'] as $format) {
                $actions[] = Action::make('export'.ucfirst($table).ucfirst($format))
                    ->label(__('admin_widgets.traffic.table_'.$table).' · '.strtoupper($format))
                    ->icon($format === 'pdf' ? 'heroicon-o-document-arrow-down' : 'heroicon-o-table-cells')
                    ->action(fn (): StreamedResponse => $this->download($table, $format));
            }
        }

        return [
            ActionGroup::make($actions)
                ->label(__('admin_widgets.traffic.export'))
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->button(),
        ];
    }

    /** The period's days (active phones, new installs, screens), its sections or its app versions, with the totals above them in the PDF. */
    private function download(string $table, string $format): StreamedResponse
    {
        $r = $this->report();
        [$headings, $rows] = match ($table) {
            'days' => [
                [__('admin_widgets.traffic.day'), __('admin_widgets.traffic.active'), __('admin_widgets.traffic.new'), __('admin_widgets.traffic.views')],
                array_map(fn (string $day, int $active, int $new, int $screens) => [$day, (string) $active, (string) $new, (string) $screens], $r['days'], $r['active'], $r['installs'], $r['screens']),
            ],
            'versions' => [
                [__('admin_widgets.traffic.version'), __('admin_widgets.traffic.active'), __('admin_widgets.traffic.ios'), __('admin_widgets.traffic.android'), __('admin_widgets.traffic.new')],
                array_map(fn (array $v) => [$v['version'] ?? __('admin_widgets.traffic.version_unknown'), (string) $v['phones'], (string) $v['ios'], (string) $v['android'], (string) $v['installs']], $r['versions']),
            ],
            default => [
                [__('admin_widgets.traffic.section'), __('admin_widgets.traffic.views')],
                array_map(fn (string $label, int $views) => [__($label), (string) $views], array_keys($r['sections']), $r['sections']),
            ],
        };

        $document = new ExportDocument(
            layout: ExportDocument::TABLE,
            title: __('admin_widgets.traffic.title'),
            subtitle: __('admin_widgets.traffic.table_'.$table).' · '.$r['first'].' – '.$r['last'],
            facts: [
                __('admin_widgets.traffic.compared_with') => $r['previous_first'].' – '.$r['previous_last'],
                __('admin_widgets.traffic.phones') => $r['phones'].' ('.$r['phones_before'].')',
                __('admin_widgets.traffic.installs') => $r['installs_total'].' ('.$r['installs_before'].')',
                __('admin_widgets.traffic.views') => $r['views'].' ('.$r['views_before'].')',
                __('admin_widgets.traffic.ios') => (string) $r['platforms']['ios'],
                __('admin_widgets.traffic.android') => (string) $r['platforms']['android'],
                __('admin_export.generated') => now()->format('Y-m-d H:i'),
            ],
            headings: $headings,
            rows: fn (?int $limit) => array_slice($rows, 0, $limit),
            total: count($rows),
        );

        return response()->streamDownload(function () use ($document, $format): void {
            if ($format === 'pdf') {
                echo app(ExportPdf::class)->render($document);

                return;
            }

            $out = fopen('php://output', 'wb');
            app(ExportCsv::class)->write($out, $document);
            fclose($out);
        }, "app-traffic-{$table}-{$r['first']}_{$r['last']}.{$format}", ['Content-Type' => $format === 'pdf' ? 'application/pdf' : 'text/csv; charset=UTF-8']);
    }

    /** @return array<string, mixed> */
    private function report(): array
    {
        return Traffic::report((string) ($this->filters['period'] ?? Traffic::DEFAULT_PERIOD), $this->filters['date_from'] ?? null, $this->filters['date_to'] ?? null, (string) ($this->filters['compare'] ?? 'previous'));
    }

    private function day(string $date): string
    {
        return CarbonImmutable::parse($date)->translatedFormat('j M Y');
    }

    public function getColumns(): int|array
    {
        return ['default' => 1, 'xl' => 3];
    }

    public function getWidgets(): array
    {
        return [TrafficStats::class, TrafficChart::class, TrafficPlatforms::class, TrafficVersions::class, TrafficSections::class];
    }
}
