<?php

namespace App\Services\YouTube;

use App\Jobs\SendWhatsAppMessage;
use App\Models\YouTubeChannelVideo;
use App\Services\WhatsApp\NewYouTubeVideoAlert;
use App\Support\WhatsAppSettings;
use Throwable;

/**
 * Sends the WhatsApp groups the new channel videos once they show on the website (published by
 * the channel's auto-add or by an admin later), one message per channel, each video once. Only
 * videos the admins were alerted about as new (`notified_at`): not a channel's first check, nor
 * one found while the alert was off. Run after every channel check and by `youtube:send-to-groups`.
 */
class GroupVideoSender
{
    /** @return int videos sent */
    public function send(): int
    {
        $due = YouTubeChannelVideo::query()
            ->whereNull('group_sent_at')
            ->whereNotNull('notified_at')
            ->where('status', YouTubeChannelVideo::STATUS_ADDED)
            ->whereHas('libraryVideo', fn ($q) => $q->where('is_active', true))
            ->with(['channel', 'libraryVideo'])
            ->get();

        if ($due->isEmpty()) {
            return 0;
        }

        $groups = WhatsAppSettings::enabled() && WhatsAppSettings::alertEnabled(NewYouTubeVideoAlert::TYPE)
            ? WhatsAppSettings::groups(NewYouTubeVideoAlert::TYPE)
            : [];
        $sent = 0;

        foreach ($due->groupBy('youtube_channel_id') as $videos) {
            $channel = $videos->first()->channel;

            if ($groups !== [] && $channel?->notify) {
                try {
                    $message = NewYouTubeVideoAlert::message($channel, $videos, public: true);
                } catch (Throwable $e) {
                    report($e);
                    $message = '';
                }

                foreach ($message === '' ? [] : $groups as $group) {
                    SendWhatsAppMessage::dispatch($group, $message, 'new_'.NewYouTubeVideoAlert::TYPE);
                }

                $sent += $message === '' ? 0 : $videos->count();
            }

            // marked even when nothing went out (groups off, a failed text): never a late backlog
            YouTubeChannelVideo::query()->whereKey($videos->modelKeys())->update(['group_sent_at' => now()]);
        }

        return $sent;
    }
}
