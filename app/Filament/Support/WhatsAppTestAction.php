<?php

namespace App\Filament\Support;

use App\Models\SiteSetting;
use App\Services\WhatsApp\WhatsAppNotifier;
use App\Support\PhoneNumber;
use App\Support\WhatsAppSettings;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;

/** "Send a test message": General Settings → WhatsApp and the WhatsApp card on Maintenance. */
final class WhatsAppTestAction
{
    public static function make(string $name): Action
    {
        return Action::make($name)
            ->label(__('admin_whatsapp.actions.test'))
            ->icon('heroicon-o-paper-airplane')
            ->color('gray')
            ->modalHeading(__('admin_whatsapp.actions.test'))
            ->modalDescription(__('admin_whatsapp.actions.test_desc'))
            ->schema([
                TextInput::make('phone')
                    ->label(__('admin_whatsapp.fields.test_phone'))
                    ->tel()
                    ->required()
                    ->default(fn (): ?string => WhatsAppSettings::recipients()[0] ?? null),
            ])
            ->action(function (array $data): void {
                if (! PhoneNumber::normalize($data['phone'] ?? null)) {
                    Notification::make()->title(__('admin_whatsapp.notifications.bad_phone'))->danger()->send();

                    return;
                }

                $log = app(WhatsAppNotifier::class)->send(
                    $data['phone'],
                    __('whatsapp.test', ['site' => SiteSetting::siteName()]),
                    'test',
                );

                $log->status === 'sent'
                    ? Notification::make()->title(__('admin_whatsapp.notifications.test_sent'))->success()->send()
                    : Notification::make()->title(__('admin_whatsapp.notifications.test_failed'))->body((string) $log->error)->danger()->persistent()->send();
            });
    }
}
