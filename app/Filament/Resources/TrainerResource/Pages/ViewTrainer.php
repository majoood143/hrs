<?php

namespace App\Filament\Resources\TrainerResource\Pages;

use App\Filament\Concerns\HasExportActions;
use App\Filament\Resources\TrainerResource;
use App\Filament\Support\ListingViews\ListingViewWidgets;
use App\Filament\Support\PendingPosts;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewTrainer extends ViewRecord
{
    use HasExportActions;

    protected static string $resource = TrainerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            PendingPosts::approveAction(),
            EditAction::make(),
        ];
    }

    protected function getFooterWidgets(): array
    {
        return ListingViewWidgets::forRecord(static::$resource);
    }
}
