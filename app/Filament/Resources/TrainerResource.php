<?php

namespace App\Filament\Resources;

use App\Filament\Resources\TrainerResource\Pages\CreateTrainer;
use App\Filament\Resources\TrainerResource\Pages\EditTrainer;
use App\Filament\Resources\TrainerResource\Pages\ListTrainers;
use App\Filament\Resources\TrainerResource\Pages\ViewTrainer;
use App\Filament\Support\LocationFields;
use App\Filament\Support\PendingPosts;
use App\Filament\Support\PlaceFormFields;
use App\Models\Trainer;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use pxlrbt\FilamentExcel\Actions\Tables\ExportBulkAction;

class TrainerResource extends Resource
{
    protected static ?string $model = Trainer::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-academic-cap';

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return __('admin_navigation.directory');
    }

    public static function getModelLabel(): string
    {
        return __('trainers.navigation.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('trainers.navigation.plural');
    }

    public static function getNavigationLabel(): string
    {
        return __('trainers.navigation.plural');
    }

    public static function getNavigationBadge(): ?string
    {
        return PendingPosts::navigationBadge(static::$model);
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return PendingPosts::navigationBadgeColor(static::$model);
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return PendingPosts::navigationBadgeTooltip(static::$model);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make('Trainer')
                    ->tabs([
                        Tab::make(__('trainers.tabs.info'))
                            ->schema([
                                TextInput::make('en_name')
                                    ->label(__('trainers.name_en'))
                                    ->required()
                                    ->maxLength(255),
                                TextInput::make('ar_name')
                                    ->label(__('trainers.name_ar'))
                                    ->required()
                                    ->maxLength(255)
                                    ->extraInputAttributes(['dir' => 'rtl']),
                                CheckboxList::make('types')
                                    ->label(__('trainers.types_label'))
                                    ->options(fn () => Trainer::typeOptions())
                                    ->columns(3)
                                    ->required()
                                    ->columnSpanFull(),
                                TextInput::make('years_experience')
                                    ->label(__('trainers.years_experience'))
                                    ->integer()
                                    ->minValue(0)
                                    ->maxValue(80),
                            ])->icon('heroicon-o-information-circle')
                            ->columns(2),
                        Tab::make(__('trainers.tabs.location'))
                            ->schema([
                                ...LocationFields::make(fn (string $field) => __("trainers.{$field}")),
                            ])->icon('heroicon-o-map-pin')
                            ->columns(3),
                        Tab::make(__('trainers.tabs.listing'))
                            ->schema([
                                Select::make('status')
                                    ->label(__('trainers.status'))
                                    ->options(fn () => Trainer::statusOptions())
                                    ->default('active')
                                    ->required(),
                                TextInput::make('contact_number')
                                    ->label(__('trainers.contact_number'))
                                    ->tel()
                                    ->maxLength(32)
                                    ->required(),
                                PlaceFormFields::coverPhoto('trainers/covers', __('trainers.cover_photo'))
                                    ->columnSpanFull(),
                                Textarea::make('description_en')
                                    ->label(__('trainers.description_en'))
                                    ->rows(3),
                                Textarea::make('description_ar')
                                    ->label(__('trainers.description_ar'))
                                    ->rows(3)
                                    ->extraInputAttributes(['dir' => 'rtl']),
                            ])->icon('heroicon-o-identification')
                            ->columns(2),
                        Tab::make(__('trainers.tabs.racing'))
                            ->schema([
                                TextInput::make('racing_trainer_id')
                                    ->label(__('trainers.racing_trainer_id'))
                                    ->helperText(__('trainers.racing_trainer_id_help'))
                                    ->integer()
                                    ->minValue(1),
                                Toggle::make('racing_verified')
                                    ->label(__('trainers.racing_verified'))
                                    ->helperText(__('trainers.racing_verified_help')),
                            ])->icon('heroicon-o-flag')
                            ->columns(2),
                    ])->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        $name = LocationFields::nameColumn();

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('country'))
            ->columns([
                ImageColumn::make('cover_photo')
                    ->label(__('trainers.cover_photo'))
                    ->disk('public')
                    ->circular(),
                TextColumn::make($name)
                    ->label(__('trainers.name'))
                    ->searchable(['en_name', 'ar_name'])
                    ->sortable(),
                TextColumn::make('types')
                    ->label(__('trainers.types_label'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => Trainer::typeOptions()[$state] ?? $state),
                TextColumn::make('years_experience')
                    ->label(__('trainers.years_experience'))
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('contact_number')
                    ->label(__('trainers.contact_number'))
                    ->searchable(),
                TextColumn::make('city.'.$name)
                    ->label(__('trainers.city'))
                    ->description(fn (Trainer $record): string => (string) $record->country?->{$name})
                    ->searchable(['en_name', 'ar_name']),
                IconColumn::make('racing_verified')
                    ->label(__('trainers.tabs.racing'))
                    ->boolean(),
                PendingPosts::activeToggle(Trainer::statusOptions()['active']),
                TextColumn::make('views_count')
                    ->label(__('admin_widgets.listing_views.views'))
                    ->icon('heroicon-o-eye')
                    ->numeric()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->label(__('trainers.created_at'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->label(__('trainers.status'))
                    ->options(fn () => Trainer::statusOptions()),
                Filter::make('type')
                    ->schema([
                        Select::make('type')
                            ->label(__('trainers.types_label'))
                            ->options(fn () => Trainer::typeOptions()),
                    ])
                    ->query(fn (Builder $query, array $data) => $query->when($data['type'] ?? null, fn ($q, $type) => $q->whereJsonContains('types', $type))),
                SelectFilter::make('city_id')
                    ->label(__('trainers.city'))
                    ->relationship('city', $name)
                    ->searchable()
                    ->preload(),
            ])
            ->recordActions([
                PendingPosts::approveAction(),
                ActionGroup::make([
                    ViewAction::make(),
                    Action::make('racingProfile')
                        ->label(__('trainers.open_racing_profile'))
                        ->icon('heroicon-o-flag')
                        ->url(fn (Trainer $record): string => route('racing.profile', ['entity' => 'trainer', 'id' => $record->racing_trainer_id]))
                        ->openUrlInNewTab()
                        ->visible(fn (Trainer $record): bool => $record->racing_trainer_id !== null),
                    EditAction::make(),
                    DeleteAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    PendingPosts::approveBulkAction(),
                    DeleteBulkAction::make(),
                    ExportBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTrainers::route('/'),
            'create' => CreateTrainer::route('/create'),
            'view' => ViewTrainer::route('/{record}'),
            'edit' => EditTrainer::route('/{record}/edit'),
        ];
    }
}
