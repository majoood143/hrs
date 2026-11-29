<?php

namespace App\Services\WhatsApp;

use App\Filament\Resources\AuctionApplicationResource;
use App\Filament\Resources\AuctionResource;
use App\Jobs\SendWhatsAppMessage;
use App\Models\AuctionApplication;
use App\Models\AuctionBidder;
use App\Models\SiteSetting;
use App\Models\User;
use App\Support\Locale;
use App\Support\PhoneNumber;
use App\Support\WhatsAppSettings;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Throwable;

/**
 * The auction staff's alerts for what waits on them: a seller's new application, and a bidder
 * waiting for approval (auctions without auto-approve). A WhatsApp to the admin numbers (when that
 * alert is on) and a notification in the admin panel's bell for staff who may act on it, like the
 * refund-due alerts. Never fails the customer's action.
 */
final class AuctionAdminAlert
{
    public const APPLICATION = 'auction_application';

    public const REGISTRATION = 'auction_registration';

    public static function applicationReceived(AuctionApplication $application): void
    {
        self::send(self::APPLICATION, $application, 'ViewAny:AuctionApplication');
    }

    public static function bidderWaiting(AuctionBidder $bidder): void
    {
        self::send(self::REGISTRATION, $bidder, 'Update:Auction');
    }

    /**
     * The alert's lines in the current language: heading, details, link.
     *
     * @return list<string>
     */
    public static function lines(string $type, AuctionApplication|AuctionBidder $subject): array
    {
        $site = SiteSetting::siteName();

        if ($subject instanceof AuctionApplication) {
            $phone = PhoneNumber::normalize($subject->customer?->phone);

            return array_values(array_filter([
                __('whatsapp.auction_application.heading', ['site' => $site]),
                '',
                __('whatsapp.auction_application.horse', ['name' => $subject->horse_name, 'gender' => __('auctions.genders.'.$subject->gender)]),
                $subject->sire || $subject->dam ? __('whatsapp.auction_application.bloodline', ['sire' => $subject->sire ?: '—', 'dam' => $subject->dam ?: '—']) : null,
                $subject->asking_reserve !== null ? __('whatsapp.auction_application.reserve', ['amount' => SiteSetting::formatCurrency($subject->asking_reserve)]) : null,
                __('whatsapp.auction_application.seller', ['name' => $subject->owner_name, 'phone' => $subject->customer?->phone ?? '—']).($phone ? ' (wa.me/'.$phone.')' : ''),
                '',
                __('whatsapp.auction_application.admin', ['link' => self::adminUrl($subject)]),
            ], fn ($line) => $line !== null));
        }

        return [
            __('whatsapp.auction_registration.heading', ['site' => $site]),
            '',
            __('whatsapp.auction_registration.auction', ['auction' => $subject->auction->title]),
            __('whatsapp.auction_registration.bidder', ['name' => $subject->customer?->name ?: '—', 'phone' => $subject->customer?->phone ?? '—', 'number' => $subject->paddle_number]),
            __($subject->depositOrder?->isPaid() ? 'whatsapp.auction_registration.deposit_paid' : 'whatsapp.auction_registration.no_deposit'),
            '',
            __('whatsapp.auction_registration.admin', ['link' => self::adminUrl($subject)]),
        ];
    }

    public static function adminUrl(AuctionApplication|AuctionBidder $subject): string
    {
        return $subject instanceof AuctionApplication
            ? AuctionApplicationResource::getUrl('edit', ['record' => $subject], panel: 'admin')
            : AuctionResource::getUrl('edit', ['record' => $subject->auction_id], panel: 'admin');
    }

    private static function send(string $type, AuctionApplication|AuctionBidder $subject, string $permission): void
    {
        try {
            if (WhatsAppSettings::enabled() && WhatsAppSettings::alertEnabled($type)) {
                $message = BilingualMessage::make(fn () => implode("\n", self::lines($type, $subject)));
                foreach (WhatsAppSettings::recipients() as $phone) {
                    SendWhatsAppMessage::dispatch($phone, $message, $type)->afterCommit();
                }
            }
        } catch (Throwable $e) {
            report($e);
        }

        try {
            $staff = User::query()
                ->where(fn ($query) => $query->whereNull('type')->orWhere('type', '!=', User::TYPE_STABLE_OWNER))
                ->get()
                ->filter(fn (User $user) => $user->can($permission));

            foreach ($staff as $user) {
                Locale::within($user->locale ?: (string) config('languages.default', 'en'), function () use ($type, $subject, $user) {
                    $lines = self::lines($type, $subject);

                    Notification::make()
                        ->title($lines[0])
                        // shown as (sanitised) HTML: escape what customers typed, keep the lines apart
                        ->body(implode('<br>', array_map('e', array_filter(array_slice($lines, 1, -1), fn (string $line) => $line !== ''))))
                        ->icon($type === self::APPLICATION ? 'heroicon-o-inbox-arrow-down' : 'heroicon-o-user-plus')
                        ->info()
                        ->actions([Action::make('open')->label(__('auctions.admin.alert_open'))->url(self::adminUrl($subject))->markAsRead()])
                        ->sendToDatabase($user);
                });
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
