<?php

namespace App\Filament\Forms;

use App\Filament\Support\TranslatableInput;
use App\Services\Forms\PredictionResults;
use App\Services\Forms\PredictionResultsPdf;
use App\Services\Forms\RacePredictions;
use App\Services\Racing\RacingUnavailableException;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\ArrayRecord;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Packstub\FormBuilder\FormBuilderPlugin;
use Packstub\FormBuilder\Models\Form;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The entries of a race prediction form ranked by points (Services\Forms\PredictionResults). Registered
 * on the package's Forms resource like ViewFormInsights: whoever may view the form may open it.
 */
class ViewPredictionResults extends Page implements HasTable
{
    use InteractsWithRecord;
    use InteractsWithTable;

    protected string $view = 'filament.pages.prediction-results';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-trophy';

    public static function getResource(): string
    {
        return FormBuilderPlugin::get()->getResource();
    }

    public static function getNavigationLabel(): string
    {
        return __('admin_race_predictions.results.action');
    }

    /** @param  array<string, mixed>  $parameters */
    public static function canAccess(array $parameters = []): bool
    {
        $resource = static::getResource();

        return isset($parameters['record'])
            ? RacePredictions::hasRaceFields($parameters['record']) && $resource::canView($parameters['record'])
            : $resource::canViewAny();
    }

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        $this->authorizeAccess();
    }

    public function hydrate(): void
    {
        $this->authorizeAccess();
    }

    protected function authorizeAccess(): void
    {
        abort_unless(static::canAccess(['record' => $this->getRecord()]), 403);
    }

    public function getTitle(): string|Htmlable
    {
        return __('admin_race_predictions.results.title', ['form' => $this->getRecordTitle()]);
    }

    public function getBreadcrumb(): string
    {
        return __('admin_race_predictions.results.action');
    }

    public function getSubheading(): string
    {
        $results = app(PredictionResults::class);

        return __('admin_race_predictions.results.finished', [
            'done' => $results->finished($this->predictionForm()),
            'total' => count($results->races($this->predictionForm())),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('refreshResults')
                ->label(__('admin_race_predictions.results.refresh'))
                ->icon('heroicon-o-arrow-path')
                ->action(function (): void {
                    try {
                        app(PredictionResults::class)->refresh($this->predictionForm());
                    } catch (RacingUnavailableException) {
                        Notification::make()->title(__('admin_race_predictions.editor.unavailable'))->danger()->send();

                        return;
                    }

                    $this->flushCachedTableRecords();
                    Notification::make()->title(__('admin_race_predictions.results.refreshed'))->success()->send();
                }),
            Action::make('downloadPdf')
                ->label(__('admin_race_predictions.results.pdf.action'))
                ->icon('heroicon-o-document-arrow-down')
                ->color('gray')
                ->modalDescription(__('admin_race_predictions.results.pdf.description'))
                ->modalSubmitActionLabel(__('admin_race_predictions.results.pdf.submit'))
                ->schema([
                    Select::make('language')
                        ->label(__('admin_race_predictions.results.pdf.language'))
                        ->options(array_map(fn (array $meta): string => $meta['name'], TranslatableInput::locales()))
                        ->default(app()->getLocale())
                        ->selectablePlaceholder(false)
                        ->native(false)
                        ->required(),
                    Toggle::make('full_numbers')
                        ->label(__('admin_race_predictions.results.pdf.full_numbers'))
                        ->helperText(__('admin_race_predictions.results.pdf.full_numbers_hint'))
                        ->default(false),
                ])
                ->action(fn (array $data): StreamedResponse => app(PredictionResultsPdf::class)
                    ->download($this->predictionForm(), (string) $data['language'], (bool) $data['full_numbers'])),
        ];
    }

    public function table(Table $table): Table
    {
        $races = app(PredictionResults::class)->races($this->predictionForm());

        return $table
            ->records(fn (?string $search, int $page, int $recordsPerPage): LengthAwarePaginator => $this->rows($search, $page, $recordsPerPage))
            ->searchable()
            ->searchPlaceholder(__('admin_race_predictions.results.search'))
            ->paginationPageOptions([25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->columns([
                TextColumn::make('rank')->label(__('admin_race_predictions.results.rank'))->weight('bold'),
                TextColumn::make('name')->label(__('admin_race_predictions.fields.name'))->placeholder('–'),
                TextColumn::make('mobile')
                    ->label(__('admin_race_predictions.fields.mobile'))
                    ->placeholder('–')
                    ->extraAttributes(['dir' => 'ltr']),
                // "Race 3 - Sad Wadi Khasab Handicap - 1200M": the number heads the column, the rest is its tooltip
                ...array_map(fn (array $race, int $index): TextColumn => TextColumn::make("race_{$index}")
                    ->label(Str::before($race['label'], ' - '))
                    ->headerTooltip($race['label'])
                    ->state(fn (array $record): ?int => $record['points'][$race['key']])
                    ->placeholder('–')
                    ->alignCenter(), $races, array_keys($races)),
                TextColumn::make('total')
                    ->label(__('admin_race_predictions.results.total'))
                    ->badge()
                    ->alignCenter(),
            ])
            ->emptyStateHeading(__('admin_race_predictions.results.empty'))
            ->emptyStateIcon('heroicon-o-trophy');
    }

    /** One page of the ranking; a search keeps each entry's place in the full list. */
    private function rows(?string $search, int $page, int $perPage): LengthAwarePaginator
    {
        $search = trim((string) $search);
        $rows = collect(app(PredictionResults::class)->ranking($this->predictionForm()))
            ->when($search !== '', fn ($rows) => $rows->filter(fn (array $row): bool => Str::contains($row['name'].' '.$row['mobile'], $search, ignoreCase: true)));

        return new LengthAwarePaginator(
            $rows->forPage($page, $perPage)->map(fn (array $row): array => $row + [ArrayRecord::getKeyName() => (string) $row['id']])->values(),
            $rows->count(),
            $perPage,
            $page,
        );
    }

    private function predictionForm(): Form
    {
        /** @var Form */
        return $this->getRecord();
    }
}
