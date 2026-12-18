<?php

namespace App\Support\MobileApp;

use App\Models\SiteSetting;
use App\Models\YouTubeChannelVideo;
use App\Support\YouTube;
use Illuminate\Support\Carbon;

/**
 * The YouTube video at the top of the app's Home, under the welcome block: the one picked in admin →
 * Mobile app → Highlighted video (a replay, or a race stream), or by itself whatever is live on the
 * watched channels with `highlight_live`. The pick is stored in the `mobile.highlight` site setting,
 * dates in the app timezone (UTC). Its "Live" is the admin's word, not YouTube's: only a badge.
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
     * What Home shows now, or null: the admin's pick when marked live, else a channel's live stream,
     * else the pick, so a replay left on does not hide a race.
     *
     * @return array{youtube_id: string, title: string, live: bool}|null
     */
    public static function current(): ?array
    {
        $picked = self::picked();

        return ($picked['live'] ?? false) ? $picked : (self::onAir() ?? $picked);
    }

    /** @return array{youtube_id: string, title: string, live: bool}|null */
    private static function onAir(): ?array
    {
        // live before about to start; then the first found, so a second stream does not replace the one being watched
        $video = YouTubeChannelVideo::query()->onAir()->orderBy('kind')->orderBy('id')->first();

        return $video === null ? null : [
            'youtube_id' => $video->youtube_id,
            'title' => $video->title,
            'live' => $video->kind === 'live',
        ];
    }

    /**
     * The admin's pick, or null (off, outside its dates, or no playable link).
     *
     * @return array{youtube_id: string, title: string, live: bool}|null
     */
    private static function picked(): ?array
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
