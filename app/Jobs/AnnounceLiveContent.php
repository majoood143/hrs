<?php

namespace App\Jobs;

use App\Models\Video;
use App\Models\YouTubeChannelVideo;
use App\Services\WhatsApp\NewPostAlert;
use App\Support\MobileApp\MobileAutoPush;
use Filament\Facades\Filament;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event as Events;
use Throwable;

/**
 * The WhatsApp alert for content an admin put live in the admin panel (MobileAutoPush::SECTIONS):
 * anything new, or a visitor's post just approved (groups only: the admins heard of it when it came
 * in). Visitors' own posts go through PublicPostSubmitted. Checked again when it runs, so content
 * scheduled for later goes out at that time, and only if it is still live.
 */
class AnnounceLiveContent implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public readonly string $section,
        public readonly int $id,
        public readonly bool $admins = true,
    ) {}

    public static function listen(): void
    {
        foreach (MobileAutoPush::SECTIONS as $section => [$model]) {
            Events::listen("eloquent.created: {$model}", fn (Model $item) => self::consider($section, $item, true));
            Events::listen("eloquent.updated: {$model}", fn (Model $item) => self::consider($section, $item, false));
        }
    }

    /** Never throws: saving the content matters more than announcing it. */
    private static function consider(string $section, Model $item, bool $created): void
    {
        // only the admin panel: never a seeder, an import, the website's forms or a stable owner
        if (Filament::getCurrentPanel()?->getId() !== 'admin' || (! $created && ! $item->wasChanged(MobileAutoPush::LIVE_COLUMNS))) {
            return;
        }

        try {
            // hidden now, so it was showing before: not new when it is shown again
            if (! $created && $item->wasChanged('is_active') && ! $item->getAttribute('is_active')) {
                Cache::forever(self::key($section, $item->getKey()), true);

                return;
            }

            $visitorPost = NewPostAlert::isVisitorPost($item);

            // an ad switched back on is not new either, only one that was waiting for approval
            if (! NewPostAlert::enabledFor($item) || ($visitorPost && ! $created && $item->getOriginal('status') !== 'pending')) {
                return;
            }

            self::dispatch($section, $item->getKey(), $created || ! $visitorPost)
                ->delay(MobileAutoPush::liveLaterAt($item))
                ->afterCommit();
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function handle(): void
    {
        $item = MobileAutoPush::findLive($this->section, $this->id);

        // a watched channel's video has its own alert (GroupVideoSender)
        if ($item === null || ($item instanceof Video && YouTubeChannelVideo::query()->where('youtube_id', $item->youtube_id)->exists())) {
            return;
        }

        // shortcut: remembered in the cache, so clearing it lets an item shown again count as new; use a table if that matters
        if (Cache::add(self::key($this->section, $this->id), true)) {
            NewPostAlert::send($item, $this->admins);
        }
    }

    private static function key(string $section, int $id): string
    {
        return "whatsapp.announced.{$section}.{$id}";
    }
}
