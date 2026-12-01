<?php

namespace App\Filament\Resources\StableResource\RelationManagers;

use App\Filament\RichEditor\TextDirectionPlugin;
use App\Models\Concerns\HasRichDescription;
use App\Models\SiteSetting;
use App\Models\StableOffering;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/** What the stable's owner has put up for booking. Read-only here: owners manage it from /stable. */
class OfferingsRelationManager extends RelationManager
{
    protected static string $relationship = 'offerings';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('admin_stable.offerings.title');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return Gate::allows('view', $ownerRecord);
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                ImageEntry::make('photo')
                    ->hiddenLabel()
                    ->disk('public')
                    ->imageHeight(200)
                    ->visible(fn (StableOffering $record) => filled($record->photo)),
                TextEntry::make('service.name')
                    ->label(__('stable_panel.fields.type')),
                self::description('en_description', __('stable_panel.fields.en_description')),
                self::description('ar_description', __('stable_panel.fields.ar_description'))
                    ->extraAttributes(['dir' => 'rtl']),
            ]);
    }

    /** One language's rich description, sanitized the way the website shows it. */
    private static function description(string $field, string $label): TextEntry
    {
        return TextEntry::make($field)
            ->label($label)
            ->state(function (StableOffering $record) use ($field) {
                $html = HasRichDescription::descriptionAsHtml($record->{$field});

                return $html === null ? null : RichContentRenderer::make($html)->plugins([TextDirectionPlugin::make()])->toHtml();
            })
            ->html()
            ->prose()
            ->placeholder('—');
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('service'))
            ->recordTitleAttribute('en_name')
            ->columns([
                TextColumn::make('name')
                    ->label(__('admin_stable.offerings.name'))
                    ->description(fn (StableOffering $record) => $record->service?->name),
                TextColumn::make('price')
                    ->label(__('admin_stable.offerings.price'))
                    ->formatStateUsing(fn ($state) => SiteSetting::formatCurrencyHtml($state)),
                TextColumn::make('duration_minutes')
                    ->label(__('admin_stable.offerings.duration'))
                    ->suffix(' '.__('stable_panel.units.min')),
                TextColumn::make('capacity')
                    ->label(__('admin_stable.offerings.capacity')),
                IconColumn::make('is_active')
                    ->label(__('admin_stable.offerings.active'))
                    ->boolean(),
            ])
            ->recordActions([
                ViewAction::make()
                    ->modalHeading(fn (StableOffering $record) => $record->name),
            ]);
    }
}
