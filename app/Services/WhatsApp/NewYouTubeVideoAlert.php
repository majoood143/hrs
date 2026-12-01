<?php

namespace App\Services\WhatsApp;

use App\Filament\Resources\VideoResource;
use App\Filament\Resources\YouTubeChannelVideoResource;
use App\Models\YouTubeChannel;
use App\Models\YouTubeChannelVideo;
use Illuminate\Support\Collection;

/**
 * The admin WhatsApp alert for new videos on a watched YouTube channel: one message per channel
 * and check, each video with its kind, length or start time and link, then the admin inbox where
 * it is added to the video library by hand. A video the channel added to the library by itself
 * (`auto_add`) links to it there instead, saying whether it still has to be published, and to
 * its public page once it is showing. Groups get only the videos showing on the website, with
 * that link and no YouTube one, so the visit lands on the site.
 */
final class NewYouTubeVideoAlert
{
    /** A WhatsAppSettings::ALERTS key; the log type is new_youtube_video. */
    public const TYPE = 'youtube_video';

    /** Videos listed in one message; the rest are counted. */
    public const MAX_LISTED = 5;

    /**
     * @param  Collection<int, YouTubeChannelVideo>  $videos
     * @param  bool  $public  for a WhatsApp group: no admin links, only the public ones
     */
    public static function message(YouTubeChannel $channel, Collection $videos, bool $public = false): string
    {
        if ($public) {
            // groups are sent to the website, never to YouTube: only videos already showing in the library
            $videos = $videos->filter(fn (YouTubeChannelVideo $video) => self::libraryLines($video, true) !== [])->values();

            if ($videos->isEmpty()) {
                return '';
            }
        }

        $listed = $videos->take(self::MAX_LISTED);
        $more = $videos->count() - $listed->count();
        $inbox = YouTubeChannelVideoResource::getUrl('index', panel: 'admin');

        return BilingualMessage::make(fn () => implode("\n", array_filter([
            __($public ? 'whatsapp.youtube.public_heading' : 'whatsapp.youtube.heading', ['channel' => $channel->title]),
            '',
            ...$listed->flatMap(fn (YouTubeChannelVideo $video) => [...self::lines($video, $public), ''])->all(),
            $more > 0 && ! $public ? __('whatsapp.youtube.more', ['count' => $more]) : null,
            ! $public && $videos->contains('status', YouTubeChannelVideo::STATUS_NEW) ? __('whatsapp.youtube.inbox', ['link' => $inbox]) : null,
        ], fn ($line) => $line !== null)));
    }

    /** @return list<string> */
    private static function lines(YouTubeChannelVideo $video, bool $public): array
    {
        $timezone = (string) config('stable_bookings.timezone', 'Asia/Muscat');

        $kind = match ($video->kind) {
            'live' => __('whatsapp.youtube.live'),
            'upcoming' => $video->scheduled_at
                ? __('whatsapp.youtube.upcoming_at', ['time' => $video->scheduled_at->timezone($timezone)->format('Y-m-d H:i')])
                : __('whatsapp.youtube.upcoming'),
            default => __('whatsapp.youtube.kind', ['kind' => __('admin_youtube.kinds.'.$video->kind)])
                .($video->durationLabel() ? ' · '.$video->durationLabel() : ''),
        };

        return array_values(array_filter([
            '🎬 '.$video->title,
            $kind,
            ! $public && $video->embeddable === false ? __('whatsapp.youtube.not_embeddable') : null,
            $public ? null : '🔗 https://youtu.be/'.$video->youtube_id,
            ...self::libraryLines($video, $public),
        ]));
    }

    /** @return list<string> */
    private static function libraryLines(YouTubeChannelVideo $video, bool $public): array
    {
        $library = $video->status === YouTubeChannelVideo::STATUS_ADDED ? $video->libraryVideo : null;

        if ($library === null) {
            return [];
        }

        $edit = VideoResource::getUrl('edit', ['record' => $library], panel: 'admin');

        if ($public) {
            $link = route('video-library.show', [$library->slug, 'utm_source' => 'whatsapp', 'utm_medium' => 'group', 'utm_campaign' => 'youtube_video']);

            return $library->is_active ? [__('whatsapp.youtube.watch', ['link' => $link])] : [];
        }

        // a hidden video's public page is a 404
        return $library->is_active
            ? [__('whatsapp.youtube.added', ['link' => $edit]), __('whatsapp.youtube.public', ['link' => route('video-library.show', $library->slug)])]
            : [__('whatsapp.youtube.added_hidden', ['link' => $edit])];
    }
}
