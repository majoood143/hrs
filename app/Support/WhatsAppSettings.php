<?php

namespace App\Support;

use App\Models\SiteSetting;

/**
 * The admin WhatsApp alerts, as set in General Settings → WhatsApp: a master switch, the
 * sending instance, the admin numbers to message, which kinds of new post or content trigger one, and the
 * WhatsApp groups that get the public ones (GROUP_ALERTS, each group its own choice).
 * The Evolution API URL and key are not here: the plugin reads them from .env (EVOLUTION_*).
 */
final class WhatsAppSettings
{
    /** Alert types that can be switched on/off one by one; all on until an admin says otherwise. */
    public const ALERTS = ['transfer_post', 'horse_sale_post', 'tool_sale_post', 'farrier', 'jockey', 'trainer', 'stable', 'clinic', 'center', 'shop', 'stallion', 'auction', 'event', 'blog_post', 'library_video', 'stable_registration', 'youtube_video', 'race_result', 'booking_ticket', 'stable_sales_report', 'refund_due', 'auction_messages', 'auction_application', 'auction_registration'];

    /** The alerts a WhatsApp group can get: public news only, sent without admin links. */
    public const GROUP_ALERTS = ['transfer_post', 'horse_sale_post', 'tool_sale_post', 'farrier', 'jockey', 'trainer', 'stable', 'clinic', 'center', 'shop', 'stallion', 'auction', 'event', 'blog_post', 'library_video', 'youtube_video', 'race_result'];

    public static function enabled(): bool
    {
        return (bool) SiteSetting::get('whatsapp.enabled', false);
    }

    /** The plugin's instance id (a UUID), or null to use the first connected instance. */
    public static function instanceId(): ?string
    {
        $id = trim((string) SiteSetting::get('whatsapp.instance_id', ''));

        return $id === '' ? null : $id;
    }

    /** @return array<int, array{name: string, phone: string}> as saved, for the settings form */
    public static function recipientRows(): array
    {
        return array_values(array_filter(self::json('whatsapp.recipients'), 'is_array'));
    }

    /** @return array<int, string> the admin numbers, normalized and without duplicates */
    public static function recipients(): array
    {
        $phones = array_map(fn (array $row) => PhoneNumber::normalize($row['phone'] ?? null), self::recipientRows());

        return array_values(array_unique(array_filter($phones)));
    }

    /** @return array<int, array{name: string, jid: string, alerts: list<string>, language?: string}> as saved, for the settings form */
    public static function groupRows(): array
    {
        return array_values(array_filter(self::json('whatsapp.groups'), fn ($row) => is_array($row) && self::isGroup($row['jid'] ?? null)));
    }

    /** @return list<string> the group ids (…@g.us) that get this alert type */
    public static function groups(string $type): array
    {
        return array_values(array_unique(array_column(
            array_filter(self::groupRows(), fn (array $row) => in_array($type, $row['alerts'] ?? [], true)),
            'jid',
        )));
    }

    /** A group's language choice: every language, one after the other (the default). */
    public const GROUP_BOTH = 'both';

    /** @return string self::GROUP_BOTH or a locale of config('languages.available') */
    public static function groupLanguage(string $jid): string
    {
        $language = collect(self::groupRows())->firstWhere('jid', $jid)['language'] ?? self::GROUP_BOTH;

        return array_key_exists($language, config('languages.available', [])) ? $language : self::GROUP_BOTH;
    }

    public static function isGroup(?string $to): bool
    {
        return is_string($to) && preg_match('/^[0-9-]+@g\.us$/', $to) === 1;
    }

    /**
     * Send one-time codes (posting from the app) by WhatsApp first, SMS as the backup. On until an
     * admin switches it off; independent of the admin alerts switch. Codes still need a connected
     * instance and the Evolution API set up, else they simply go by SMS.
     */
    public static function codesEnabled(): bool
    {
        return (bool) SiteSetting::get('whatsapp.codes', true);
    }

    public static function alertEnabled(string $type): bool
    {
        return (bool) (self::json('whatsapp.alerts')[$type] ?? true);
    }

    /** @return array<string, bool> every alert type with its switch, for the settings form */
    public static function alerts(): array
    {
        return collect(self::ALERTS)->mapWithKeys(fn (string $type) => [$type => self::alertEnabled($type)])->all();
    }

    /** @return array<string, mixed> */
    public static function formState(): array
    {
        return [
            'enabled' => self::enabled(),
            'instance_id' => self::instanceId(),
            'recipients' => self::recipientRows(),
            'groups' => self::groupRows(),
            'alerts' => self::alerts(),
            'codes' => (int) self::codesEnabled(), // 1|0: the keys of the form's two-way choice
        ];
    }

    /** @param  array<string, mixed>  $state  the settings form's `whatsapp` state */
    public static function save(array $state): void
    {
        $recipients = collect($state['recipients'] ?? [])
            ->map(fn ($row) => ['name' => trim((string) ($row['name'] ?? '')), 'phone' => trim((string) ($row['phone'] ?? ''))])
            ->filter(fn (array $row) => $row['phone'] !== '')
            ->values()
            ->all();

        $groups = collect($state['groups'] ?? [])
            ->map(fn ($row) => [
                'name' => trim((string) ($row['name'] ?? '')),
                'jid' => trim((string) ($row['jid'] ?? '')),
                'alerts' => array_values(array_intersect(self::GROUP_ALERTS, (array) ($row['alerts'] ?? []))),
                'language' => array_key_exists($row['language'] ?? '', config('languages.available', [])) ? $row['language'] : self::GROUP_BOTH,
            ])
            ->filter(fn (array $row) => self::isGroup($row['jid']))
            ->unique('jid')
            ->values()
            ->all();

        $alerts = collect(self::ALERTS)
            ->mapWithKeys(fn (string $type) => [$type => (bool) ($state['alerts'][$type] ?? false)])
            ->all();

        SiteSetting::set('whatsapp.enabled', (bool) ($state['enabled'] ?? false), 'boolean', null, 'whatsapp');
        SiteSetting::set('whatsapp.instance_id', (string) ($state['instance_id'] ?? ''), 'text', null, 'whatsapp');
        SiteSetting::set('whatsapp.recipients', json_encode($recipients, JSON_UNESCAPED_UNICODE), 'text', null, 'whatsapp');
        SiteSetting::set('whatsapp.groups', json_encode($groups, JSON_UNESCAPED_UNICODE), 'text', null, 'whatsapp');
        SiteSetting::set('whatsapp.alerts', json_encode($alerts), 'text', null, 'whatsapp');
        SiteSetting::set('whatsapp.codes', (bool) ($state['codes'] ?? false), 'boolean', null, 'whatsapp');
    }

    private static function json(string $key): array
    {
        $stored = SiteSetting::get($key);
        $decoded = is_string($stored) && $stored !== '' ? json_decode($stored, true) : null;

        return is_array($decoded) ? $decoded : [];
    }
}
