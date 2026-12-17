<?php

namespace App\Services\WhatsApp;

use App\Enums\WhatsAppState;
use App\Filament\Pages\Maintenance;
use App\Mail\WhatsAppHealthMail;
use App\Models\User;
use App\Support\Locale;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Tells the super admins, by email and the admin bell, that WhatsApp stopped working or works again.
 * Both go out right here, not through the queue: a stopped worker must not hold them back.
 */
final class WhatsAppHealthAlert
{
    /** @param  WhatsAppState  $state  the fault, or Ok for "working again" */
    public function send(WhatsAppState $state): void
    {
        $superAdmin = (string) config('filament-shield.super_admin.name', 'super_admin');

        $users = User::query()->whereHas('roles', fn ($roles) => $roles->where('name', $superAdmin))->get();

        foreach ($users as $user) {
            $locale = $user->locale ?: (string) config('languages.default', 'en');

            // one way failing (no SMTP) must not stop the other
            foreach ([$this->email(...), $this->bell(...)] as $way) {
                try {
                    Locale::within($locale, fn () => $way($user, $state, $locale));
                } catch (Throwable $e) {
                    report($e);
                }
            }
        }
    }

    private function email(User $user, WhatsAppState $state, string $locale): void
    {
        if (filter_var($user->email, FILTER_VALIDATE_EMAIL)) {
            Mail::to($user->email)->send((new WhatsAppHealthMail($state))->locale($locale));
        }
    }

    private function bell(User $user, WhatsAppState $state): void
    {
        $down = $state->isFault();

        $notification = Notification::make()
            ->title(__('admin_whatsapp.health.alert.'.($down ? 'down_title' : 'up_title')))
            ->body($down ? $state->label().'. '.$state->advice() : __('admin_whatsapp.health.alert.up_body'))
            ->icon($down ? 'heroicon-o-exclamation-triangle' : 'heroicon-o-check-circle')
            ->color($down ? 'danger' : 'success')
            ->actions([
                Action::make('view')
                    ->label(__('admin_whatsapp.health.alert.button'))
                    ->url(Maintenance::getUrl(panel: 'admin'))
                    ->markAsRead(),
            ]);

        // not sendToDatabase(): that one is queued
        $user->notifyNow($notification->toDatabase());
    }
}
