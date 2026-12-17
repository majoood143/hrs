<?php

namespace App\Services\WhatsApp;

use App\Models\NotificationLog;
use App\Support\PhoneNumber;
use App\Support\WhatsAppSettings;
use Illuminate\Support\Facades\Http;
use Throwable;
use WallaceMartinss\FilamentEvolution\Enums\StatusConnectionEnum;
use WallaceMartinss\FilamentEvolution\Exceptions\EvolutionApiException;
use WallaceMartinss\FilamentEvolution\Models\WhatsappInstance;
use WallaceMartinss\FilamentEvolution\Models\WhatsappMessage;
use WallaceMartinss\FilamentEvolution\Services\EvolutionClient;

/**
 * Sends one WhatsApp text (or a file with a caption) through the Evolution API (the filament-whatsapp-conector plugin) and
 * writes the attempt to notification_logs (channel "whatsapp"), like SMS and email. Never throws.
 * A sent text is also kept in the plugin's whatsapp_messages (admin → WhatsApp messages), where
 * the MESSAGES_UPDATE webhooks then move it to delivered / read.
 *
 * Goes through EvolutionClient, not the plugin's WhatsappService/Whatsapp facade: that one's
 * formatNumber() takes any 10-11 digit number for a Brazilian one and prefixes 55, and an Omani
 * number with its country code (968 + 8 digits) is exactly 11 digits.
 */
class WhatsAppNotifier
{
    public function __construct(private readonly EvolutionClient $client) {}

    /** The instance set in the settings, else the first connected one. */
    public function instance(): ?WhatsappInstance
    {
        $id = WhatsAppSettings::instanceId();

        return ($id ? WhatsappInstance::find($id) : null)
            ?? WhatsappInstance::where('status', StatusConnectionEnum::OPEN)->first();
    }

    /**
     * The groups the sending number is in, as id (…@g.us) => name, straight from Evolution. Slow
     * (a minute or more with many groups), so only the settings' "Load groups" button calls it.
     *
     * @return array<string, string>
     */
    public function fetchGroups(): array
    {
        $instance = $this->instance();

        if ($instance === null || ! $this->client->isConfigured()) {
            return [];
        }

        $groups = Http::baseUrl(rtrim((string) config('filament-evolution.api.base_url'), '/'))
            ->timeout(120)
            ->withHeaders(['apikey' => (string) config('filament-evolution.api.api_key')])
            ->acceptJson()
            ->get('group/fetchAllGroups/'.rawurlencode($instance->name), ['getParticipants' => 'false'])
            ->throw()
            ->json();

        return collect(is_array($groups) ? $groups : [])
            ->filter(fn ($group) => is_array($group) && WhatsAppSettings::isGroup($group['id'] ?? null))
            ->mapWithKeys(fn (array $group) => [$group['id'] => trim((string) ($group['subject'] ?? '')) ?: $group['id']])
            ->sort()
            ->all();
    }

    public function isConfigured(): bool
    {
        return $this->client->isConfigured();
    }

    /**
     * @param  string  $to  a phone number, or a group id (…@g.us)
     * @param  string  $type  what the message is for (new_horse_sale_post, test, ...), for the log
     * @param  bool  $sensitive  keep the text out of the log (one-time codes)
     */
    public function send(string $to, string $message, string $type, bool $sensitive = false): NotificationLog
    {
        if (WhatsAppSettings::isGroup($to) && ($language = WhatsAppSettings::groupLanguage($to)) !== WhatsAppSettings::GROUP_BOTH) {
            $message = BilingualMessage::only($message, $language);
        }

        return $this->deliver($to, $message, $type, $sensitive, fn (WhatsappInstance $instance, string $phone) => $this->client->sendText($instance->name, $phone, $message));
    }

    /**
     * One file (a booking ticket) with its caption. The bytes go as base64, so Evolution never has to
     * reach this site to fetch it (it cannot while the site runs locally).
     */
    public function sendDocument(string $to, string $bytes, string $fileName, string $caption, string $type): NotificationLog
    {
        return $this->deliver($to, $caption, $type, false, fn (WhatsappInstance $instance, string $phone) => $this->client->sendDocument($instance->name, $phone, base64_encode($bytes), $fileName, $caption));
    }

    /** @param  callable(WhatsappInstance, string): array  $call  the Evolution request */
    private function deliver(string $to, string $message, string $type, bool $sensitive, callable $call): NotificationLog
    {
        $phone = WhatsAppSettings::isGroup($to) ? $to : PhoneNumber::normalize($to);
        $instance = null;
        $response = null;
        $error = null;
        $fault = [];

        try {
            $instance = $this->instance();

            $error = match (true) {
                $phone === null => 'Invalid phone number.',
                ! $this->client->isConfigured() => 'The Evolution API is not set up (EVOLUTION_URL / EVOLUTION_API_KEY in .env).',
                $instance === null => 'No WhatsApp instance is connected.',
                default => null,
            };

            if ($error === null) {
                $response = $call($instance, $phone);
                $this->record($instance, $phone, $sensitive ? null : $message, $response);
            }
        } catch (Throwable $e) {
            $error = 'WhatsApp error: '.$e->getMessage();
            // WhatsAppHealth counts Evolution's own faults (no answer = 0, a 5xx, a dead session), not refused numbers
            $fault = $e instanceof EvolutionApiException ? [
                'http_status' => $e->getCode(),
                'fault' => $e instanceof EvolutionFault || $e->getCode() === 0 || $e->getCode() >= 500,
            ] : [];
        }

        return NotificationLog::create([
            'channel' => 'whatsapp',
            'type' => $type,
            'recipient' => $phone ?? $to,
            'status' => $error === null ? 'sent' : 'failed',
            'message' => $sensitive ? null : $message,
            'provider_reference' => $response['key']['id'] ?? null,
            'error' => $error,
            'response' => $response ?? ($instance ? ['instance' => $instance->name] + $fault : null),
        ]);
    }

    /** Never lets a bookkeeping error turn a sent message into a failed one. */
    private function record(WhatsappInstance $instance, string $phone, ?string $message, array $response): void
    {
        try {
            WhatsappMessage::create([
                'instance_id' => $instance->id,
                'message_id' => $response['key']['id'] ?? null,
                'remote_jid' => $response['key']['remoteJid'] ?? (WhatsAppSettings::isGroup($phone) ? $phone : $phone.'@s.whatsapp.net'),
                'phone' => $phone,
                'direction' => 'outgoing',
                'type' => 'text',
                'content' => ['text' => $message],
                'status' => 'sent',
                'raw_payload' => $message === null ? null : $response,
                'sent_at' => now(),
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
