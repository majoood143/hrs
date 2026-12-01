<?php

namespace App\Jobs;

use App\Mail\CampaignMail;
use App\Models\Customer;
use App\Models\MobileAnnouncement;
use App\Models\NotificationLog;
use App\Models\PushCampaign;
use App\Services\Sms\SmsManager;
use App\Services\WhatsApp\BilingualMessage;
use App\Services\WhatsApp\WhatsAppNotifier;
use App\Support\Locale;
use App\Support\WhatsAppSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * A campaign to one customer by WhatsApp, SMS or email: the first chosen channel that works (in
 * PushCampaign::DELIVERY_CHANNELS order), so nobody gets it twice. Every attempt is in
 * notification_logs under the campaign's logType(). No retries: a retry could send it twice.
 */
class SendCampaignMessage implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $campaignId, public readonly int $customerId) {}

    public function handle(): void
    {
        $campaign = PushCampaign::query()->find($this->campaignId);
        $customer = Customer::query()->find($this->customerId);

        // deleted, or consent withdrawn since it was queued
        if (! $campaign || ! $customer?->marketing_opt_in) {
            return;
        }

        $locale = in_array($customer->locale, array_keys(config('languages.available', [])), true) ? $customer->locale : 'en';

        foreach ($campaign->messageChannels() as $channel) {
            try {
                if (self::deliver($channel, $campaign, $customer->phone, $customer->email, $locale, $campaign->logType(), $customer->getKey()) === null) {
                    return;
                }
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /**
     * The campaign on one channel to one person (also "Send a test", with type campaign_test).
     *
     * @return ?string null when it went out, else why not (not set up, no address, the provider's error)
     */
    public static function deliver(string $channel, PushCampaign $campaign, string $phone, ?string $email, string $locale, string $type, ?int $customerId = null): ?string
    {
        if ($channel === 'whatsapp') {
            if (! WhatsAppSettings::enabled()) {
                return __('admin_mobile_app.campaigns.test_whatsapp_off');
            }
            // English then Arabic in one message, like every WhatsApp
            $log = app(WhatsAppNotifier::class)->send($phone, BilingualMessage::make(fn () => self::text($campaign, bold: true)), $type);

            return $log->status === 'sent' ? null : (string) $log->error;
        }

        if ($channel === 'sms') {
            $sms = app(SmsManager::class);
            if (! $sms->canSend()) {
                return __('admin_mobile_app.campaigns.test_no_sms');
            }
            $result = $sms->send($phone, Locale::within($locale, fn () => self::text($campaign)), $type);

            return $result->ok ? null : (string) $result->error;
        }

        if ($channel !== 'email') {
            return 'Unknown channel: '.$channel;
        }
        if (blank($email)) {
            return __('admin_mobile_app.campaigns.test_no_email');
        }

        $error = null;

        try {
            Mail::to($email)->send(new CampaignMail($campaign, $locale));
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }

        NotificationLog::create([
            'customer_id' => $customerId,
            'channel' => 'email',
            'type' => $type,
            'recipient' => $email,
            'status' => $error === null ? 'sent' : 'failed',
            'message' => Locale::within($locale, fn () => $campaign->localized('title')),
            'error' => $error,
        ]);

        return $error;
    }

    /** Title, text and link in the current language. */
    public static function text(PushCampaign $campaign, bool $bold = false): string
    {
        $title = (string) $campaign->localized('title');

        return implode("\n", array_filter([
            $bold ? '*'.$title.'*' : $title,
            $campaign->localized('body'),
            $campaign->action_type === MobileAnnouncement::ACTION_URL ? $campaign->action_url : null,
        ]));
    }
}
