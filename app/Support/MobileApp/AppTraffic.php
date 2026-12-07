<?php

namespace App\Support\MobileApp;

use App\Filament\Support\CachedWidgetCounts;
use App\Models\AppEvent;
use App\Models\BookingSlot;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

/**
 * The figures behind admin → Mobile app → App traffic, from the app's events, as one plain array
 * cached for CachedWidgetCounts::TTL_MINUTES. A phone is an install id on iOS or Android (the web
 * preview sends no platform), active on a day when it showed a screen. Days are Oman's.
 */
class AppTraffic
{
    public const DAYS = 30;

    /** The first part of an app route (`directory/` left out; the kind for places) => the label of its section. */
    public const SECTIONS = [
        '' => 'admin_widgets.traffic.home',
        'marketplace' => 'admin_mobile_app.groups.marketplace',
        'horses' => 'admin_mobile_app.features.horses_for_sale',
        'tools' => 'admin_mobile_app.features.tools_for_sale',
        'transfer' => 'admin_mobile_app.features.transfer_board',
        'transfers' => 'admin_mobile_app.features.transfer_board',
        'directory' => 'admin_mobile_app.groups.directory',
        'stables' => 'admin_mobile_app.features.stables',
        'clinics' => 'admin_mobile_app.features.clinics',
        'centers' => 'admin_mobile_app.features.centers',
        'shops' => 'admin_mobile_app.features.shops',
        'farriers' => 'admin_mobile_app.features.farriers',
        'jockeys' => 'admin_mobile_app.features.jockeys',
        'trainers' => 'admin_mobile_app.features.trainers',
        'stallions' => 'admin_mobile_app.features.stallions',
        'events' => 'admin_mobile_app.features.events',
        'blog' => 'admin_mobile_app.features.blog',
        'videos' => 'admin_mobile_app.features.videos',
        'video' => 'admin_mobile_app.features.videos',
        'racing' => 'admin_mobile_app.features.racing',
        'races' => 'admin_mobile_app.features.racing',
        'silks' => 'admin_mobile_app.features.silks',
        'bookings' => 'admin_mobile_app.features.bookings',
        'book' => 'admin_mobile_app.features.bookings',
        'auctions' => 'admin_mobile_app.groups.auctions',
        'post' => 'admin_mobile_app.groups.posting',
        'owner' => 'admin_mobile_app.features.stable_owner',
        'account' => 'admin_widgets.traffic.account',
        'notifications' => 'admin_widgets.traffic.notifications',
        'page' => 'admin_widgets.traffic.pages',
        'more' => 'admin_widgets.traffic.more',
    ];

    private const OTHER = 'admin_mobile_app.groups.other';

    /**
     * The last DAYS days (today included) against the DAYS before. `sections` = label key => screens viewed, most first.
     *
     * @return array{days: list<string>, active: list<int>, installs: list<int>, phones: int, phones_before: int, installs_total: int, installs_before: int, views: int, views_before: int, platforms: array<string, int>, sections: array<string, int>}
     */
    public static function report(): array
    {
        return CachedWidgetCounts::remember('app-traffic', function () {
            $zone = BookingSlot::timezone();
            $first = CarbonImmutable::now($zone)->startOfDay()->subDays(self::DAYS - 1);
            $from = $first->utc();
            $before = $first->subDays(self::DAYS)->utc();
            $days = collect(range(0, self::DAYS - 1))->map(fn (int $i) => $first->addDays($i)->toDateString());
            $previous = fn (string $name) => self::events($name)->where('occurred_at', '>=', $before)->where('occurred_at', '<', $from);

            // One row per phone and UTC hour (the same SQL on MySQL and SQLite), put on Oman's days here.
            // shortcut: these rows are counted in PHP; keep a daily summary table if they reach hundreds of thousands
            $perDay = fn (string $name) => self::events($name)->where('occurred_at', '>=', $from)
                ->selectRaw('install_id, platform, substr(occurred_at, 1, 13) as hour, count(*) as total')
                ->groupByRaw('install_id, platform, substr(occurred_at, 1, 13)')
                ->get()
                ->each(fn (object $row) => $row->day = CarbonImmutable::parse($row->hour.':00:00', 'UTC')->setTimezone($zone)->toDateString());
            $phones = fn ($rows) => $rows->unique('install_id')->count();
            $series = fn ($rows) => $days->map(fn (string $day) => $phones($rows->get($day, collect())))->all();

            $views = $perDay('screen_viewed');
            $installs = $perDay('first_open');

            $sections = [];
            $screens = self::events('screen_viewed')->where('occurred_at', '>=', $from)
                ->selectRaw('screen, count(*) as total')->groupBy('screen')->get();

            foreach ($screens as $row) {
                $label = self::section($row->screen);
                $sections[$label] = ($sections[$label] ?? 0) + (int) $row->total;
            }

            arsort($sections);

            return [
                'days' => $days->all(),
                'active' => $series($views->groupBy('day')),
                'installs' => $series($installs->groupBy('day')),
                'phones' => $phones($views),
                'phones_before' => $previous('screen_viewed')->distinct()->count('install_id'),
                'installs_total' => $phones($installs),
                'installs_before' => $previous('first_open')->distinct()->count('install_id'),
                'views' => (int) $views->sum('total'),
                'views_before' => $previous('screen_viewed')->count(),
                'platforms' => collect(AppClient::PLATFORMS)->mapWithKeys(fn (string $platform) => [$platform => $phones($views->where('platform', $platform))])->all(),
                'sections' => $sections,
            ];
        });
    }

    /** The label key of the section a route of the app belongs to: `/horses/12`, `/directory/places/stables`. */
    public static function section(?string $screen): string
    {
        if ($screen === null) {
            return self::OTHER;
        }

        $path = preg_replace('#^(directory/(?=.)|places/)+#', '', trim($screen, '/'));

        return self::SECTIONS[explode('/', $path)[0]] ?? self::OTHER;
    }

    private static function events(string $name): Builder
    {
        return AppEvent::query()->toBase()->where('name', $name)->whereNotNull('install_id')->whereIn('platform', AppClient::PLATFORMS);
    }
}
