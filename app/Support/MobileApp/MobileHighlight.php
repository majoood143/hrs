<?php

namespace App\Support\MobileApp;

use App\Models\SiteSetting;
use App\Support\YouTube;
use Illuminate\Support\Carbon;

/**
 * The YouTube video at the top of the app's Home, under the welcome block (admin → Mobile app →
 * Highlighted video): a replay, or a race stream. Stored in the `mobile.highlight` site setting,
 * dates in the app timezone (UTC). "Live" is the admin's word, not YouTube's: it is only a badge.
 */
final class MobileHighlight
{
    /** @return array{enabled: bool, youtube_url: ?string, title: array<string, ?string>, live: bool, starts_at: ?string, ends_at: ?string} */
    public static function settings(): array
    {
        $value = SiteSetting::get('mobile.highlight');
        $stored = is_string($value) && $value !== '' ? json_decode($value, true) : null;

        return self::clean(is_array($stored) ? $stored : []);
    }

    /** @param  array<string, mixed>  $state  the admin form's `highlight` state */
    public static function save(array $state): void
    {
        SiteSetting::set('mobile.highlight', json_encode(self::clean($state), JSON_UNESCAPED_UNICODE), 'text', null, 'mobile_app');
    }

    /**
     * What Home shows now, or null (off, outside its dates, or no playable link).
     *
     * @return array{youtube_id: string, title: string, live: bool}|null
     */
    public static function current(): ?array
    {
        $settings = self::settings();
        $youtubeId = YouTube::videoId($settings['youtube_url']);

        if (! $settings['enabled'] || $youtubeId === null
            || ($settings['starts_at'] !== null && Carbon::parse($settings['starts_at'])->isFuture())
            || ($settings['ends_at'] !== null && Carbon::parse($settings['ends_at'])->lte(now()))) {
            return null;
        }

        return [
            'youtube_id' => $youtubeId,
            'title' => (string) ($settings['title'][app()->getLocale()] ?? $settings['title'][config('languages.default', 'en')] ?? ''),
            'live' => $settings['live'],
        ];
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array{enabled: bool, youtube_url: ?string, title: array<string, ?string>, live: bool, starts_at: ?string, ends_at: ?string}
     */
    private static function clean(array $state): array
    {
        $text = fn (mixed $value): ?string => ($trimmed = trim((string) $value)) !== '' ? $trimmed : null;

        return [
            'enabled' => (bool) ($state['enabled'] ?? false),
            'youtube_url' => $text($state['youtube_url'] ?? null),
            'title' => collect(MobileUpdates::locales())->mapWithKeys(fn (string $locale) => [$locale => $text($state['title'][$locale] ?? null)])->all(),
            'live' => (bool) ($state['live'] ?? false),
            'starts_at' => $text($state['starts_at'] ?? null),
            'ends_at' => $text($state['ends_at'] ?? null),
        ];
    }
}
