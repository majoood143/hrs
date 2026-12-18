<?php

namespace App\Console\Commands;

use App\Models\YouTubeChannel;
use App\Services\YouTube\ChannelWatcher;
use App\Services\YouTube\YouTubeClient;
use App\Services\YouTube\YouTubeException;
use Illuminate\Console\Command;

/**
 * Reads every active watched YouTube channel's feed: new videos go to the admin inbox (or the
 * library, per channel) and the admins get a WhatsApp alert (App\Services\YouTube\ChannelWatcher). Scheduled
 * every 5 minutes with `--due`: channels that highlight their live streams on the app's Home each time, the others every 15.
 */
class CheckYouTubeChannels extends Command
{
    protected $signature = 'youtube:check {channel? : a channel id (UC…) to check only that one} {--due : only the channels whose turn it is (the schedule)}';

    protected $description = 'Check the watched YouTube channels for new videos and alert the admins';

    public function handle(ChannelWatcher $watcher, YouTubeClient $client): int
    {
        $channels = YouTubeChannel::query()
            ->when($this->argument('channel'), fn ($q, $id) => $q->where('channel_id', $id), fn ($q) => $q->active())
            ->when($this->option('due'), fn ($q) => $q->where(fn ($q) => $q
                ->whereNull('checked_at')
                // a minute short of 15: checked_at is set a little after the run starts
                ->orWhere('checked_at', '<=', now()->subMinutes(14))
                // without a key nothing is known to be live, and the feed is up to 15 minutes old
                ->when($client->hasKey(), fn ($q) => $q->orWhere('highlight_live', true))))
            ->orderBy('id')
            ->get();

        foreach ($channels as $channel) {
            $result = $watcher->check($channel);
            $line = "{$channel->title}: {$result['found']} new, {$result['added']} added to the library, {$result['alerted']} alerted";

            $result['error']
                ? $this->warn($line.' ('.YouTubeException::label($result['error']).')')
                : $this->info($line);
        }

        return self::SUCCESS;
    }
}
