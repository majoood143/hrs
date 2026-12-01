<?php

namespace App\Filament\Resources\TrainerResource\Pages;

use App\Filament\Resources\TrainerResource;
use App\Filament\Support\PendingPosts;
use App\Models\Trainer;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditTrainer extends EditRecord
{
    protected static string $resource = TrainerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // the form holds its own copy of the status: without the refresh, Save would put the old one back
            PendingPosts::approveAction()->after(fn () => $this->refreshFormData(['status'])),
            Action::make('toggleStatus')
                ->label(fn (Trainer $record): string => __($record->status === 'active' ? 'trainers.deactivate' : 'trainers.activate'))
                ->icon(fn (Trainer $record): string => $record->status === 'active' ? 'heroicon-o-eye-slash' : 'heroicon-o-eye')
                ->color(fn (Trainer $record): string => $record->status === 'active' ? 'gray' : 'success')
                ->visible(fn (Trainer $record): bool => $record->status !== PendingPosts::STATUS)
                ->action(function (Trainer $record): void {
                    $record->update(['status' => $record->status === 'active' ? 'inactive' : 'active']);
                    $this->refreshFormData(['status']);

                    Notification::make()->success()->title(__('trainers.status_now', ['status' => Trainer::statusOptions()[$record->status]]))->send();
                }),
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
