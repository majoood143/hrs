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
 * preview sends no platform), active on a day when it showed a screen. Days are Oman's. Periods are
 * Google Analytics' date-range presets (today included, since these figures are near live), each
 * compared with the same number of days just before it, or with the same days a year earlier.
 */
class AppTraffic
{
    public const DAYS = 30;

    public const PERIODS = ['today', 'yesterday', 'last_7', 'last_28', 'last_30', 'last_90', 'this_month', 'last_month', 'this_year', 'custom'];

    public const DEFAULT_PERIOD = 'last_30';

    /** What a period is compared with: the days just before it, or the same days a year earlier. */
    public const COMPARE = ['previous', 'last_year'];

    /** The longest custom range, in days. */
    public const MAX_DAYS = 366;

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
     * The first and last day (Oman's, at midnight) of a period. A custom range is put in order, ends
     * today at the latest and keeps its last MAX_DAYS days; a missing or unreadable one is the last 30 days.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function range(string $period, ?string $from = null, ?string $to = null): array
    {
        $today = CarbonImmutable::now(BookingSlot::timezone())->startOfDay();
        $last30 = [$today->subDays(self::DAYS - 1), $today];

        return match ($period) {
            'today' => [$today, $today],
            'yesterday' => [$today->subDay(), $today->subDay()],
            'last_7' => [$today->subDays(6), $today],
            'last_28' => [$today->subDays(27), $today],
            'last_90' => [$today->subDays(89), $today],
            'this_month' => [$today->startOfMonth(), $today],
            'last_month' => [$today->subMonthNoOverflow()->startOfMonth(), $today->startOfMonth()->subDay()],
            'this_year' => [$today->startOfYear(), $today],
            'custom' => self::custom($today, $from, $to) ?? $last30,
            default => $last30,
        };
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable}|null */
    private static function custom(CarbonImmutable $today, ?string $from, ?string $to): ?array
    {
        $day = fn (?string $date) => blank($date) ? null : rescue(fn () => CarbonImmutable::parse($date, $today->timezone)->startOfDay(), report: false);
        [$first, $last] = [$day($from), $day($to)];

        if (! $first || ! $last) {
            return null;
        }

        [$first, $last] = $first->gt($last) ? [$last, $first] : [$first, $last];
        $last = $last->min($today);
        $first = $first->min($last)->max($last->subDays(self::MAX_DAYS - 1));

        return [$first, $last];
    }

    /**
     * A period (PERIODS; `custom` with `from`/`to` as Y-m-d) against the same number of days just before
     * it, or the same days a year earlier (`compare` = last_year; 29 February falls on the 28th). `days` and the series run day by day; `sections` = label key => screens viewed, most first; `versions` = see versions().
     *
     * @return array{compare: string, first: string, last: string, previous_first: string, previous_last: string, days: list<string>, active: list<int>, installs: list<int>, screens: list<int>, phones: int, phones_before: int, installs_total: int, installs_before: int, views: int, views_before: int, platforms: array<string, int>, sections: array<string, int>, versions: list<array{version: ?string, phones: int, ios: int, android: int, installs: int}>}
     */
    public static function report(string $period = self::DEFAULT_PERIOD, ?string $from = null, ?string $to = null, string $compare = 'previous'): array
    {
        [$first, $last] = self::range($period, $from, $to);
        $compare = in_array($compare, self::COMPARE, true) ? $compare : 'previous';

        return CachedWidgetCounts::remember('app-traffic.v2.'.$first->toDateString().'.'.$last->toDateString().'.'.$compare, function () use ($first, $last, $compare) {
            $zone = BookingSlot::timezone();
            $count = (int) $first->diffInDays($last) + 1;
            $from = $first->utc();
            $until = $last->addDay()->utc();
            [$previousFirst, $previousLast] = $compare === 'last_year'
                ? [$first->subYearNoOverflow(), $last->subYearNoOverflow()]
                : [$first->subDays($count), $first->subDay()];
            $days = collect(range(0, $count - 1))->map(fn (int $i) => $first->addDays($i)->toDateString());
            $previous = fn (string $name) => self::events($name)->where('occurred_at', '>=', $previousFirst->utc())->where('occurred_at', '<', $previousLast->addDay()->utc());

            // One row per phone and UTC hour (the same SQL on MySQL and SQLite), put on Oman's days here.
            // shortcut: these rows are counted in PHP; keep a daily summary table if they reach hundreds of thousands
            $perDay = fn (string $name) => self::events($name)->where('occurred_at', '>=', $from)->where('occurred_at', '<', $until)
                ->selectRaw('install_id, platform, substr(occurred_at, 1, 13) as hour, count(*) as total')
                ->groupByRaw('install_id, platform, substr(occurred_at, 1, 13)')
                ->get()
                ->each(fn (object $row) => $row->day = CarbonImmutable::parse($row->hour.':00:00', 'UTC')->setTimezone($zone)->toDateString());
            $phones = fn ($rows) => $rows->unique('install_id')->count();
            $series = fn ($rows) => $days->map(fn (string $day) => $phones($rows->get($day, collect())))->all();

            $views = $perDay('screen_viewed');
            $installs = $perDay('first_open');
            $viewsByDay = $views->groupBy('day');

            $sections = [];
            $screens = self::events('screen_viewed')->where('occurred_at', '>=', $from)->where('occurred_at', '<', $until)
                ->selectRaw('screen, count(*) as total')->groupBy('screen')->get();

            foreach ($screens as $row) {
                $label = self::section($row->screen);
                $sections[$label] = ($sections[$label] ?? 0) + (int) $row->total;
            }

            arsort($sections);

            return [
                'first' => $first->toDateString(),
                'last' => $last->toDateString(),
                'compare' => $compare,
                'previous_first' => $previousFirst->toDateString(),
                'previous_last' => $previousLast->toDateString(),
                'days' => $days->all(),
                'active' => $series($viewsByDay),
                'installs' => $series($installs->groupBy('day')),
                'screens' => $days->map(fn (string $day) => (int) $viewsByDay->get($day, collect())->sum('total'))->all(),
                'phones' => $phones($views),
                'phones_before' => $previous('screen_viewed')->distinct()->count('install_id'),
                'installs_total' => $phones($installs),
                'installs_before' => $previous('first_open')->distinct()->count('install_id'),
                'views' => (int) $views->sum('total'),
                'views_before' => $previous('screen_viewed')->count(),
                'platforms' => collect(AppClient::PLATFORMS)->mapWithKeys(fn (string $platform) => [$platform => $phones($views->where('platform', $platform))])->all(),
                'sections' => $sections,
                'versions' => self::versions($from, $until),
            ];
        });
    }

    /**
     * The phones active in a period by app version, newest first: a phone counts once, under the newest
     * version it used. `installs` = first opened on that version. A null version = the app did not say.
     *
     * @return list<array{version: ?string, phones: int, ios: int, android: int, installs: int}>
     */
    private static function versions(CarbonImmutable $from, CarbonImmutable $until): array
    {
        // One row per phone, under its newest version of the period.
        $newest = fn (string $name) => self::events($name)->where('occurred_at', '>=', $from)->where('occurred_at', '<', $until)
            ->select('install_id', 'platform', 'app_version')->distinct()->get()
            ->sort(fn (object $a, object $b) => AppVersion::compare($b->app_version ?? '0', $a->app_version ?? '0'))
            ->unique('install_id')
            ->groupBy(fn (object $row) => $row->app_version ?? '');
        $phones = $newest('screen_viewed');
        $installs = $newest('first_open');

        return $phones->keys()->merge($installs->keys())->map(fn ($version) => (string) $version)->unique()
            ->sort(fn (string $a, string $b) => AppVersion::compare($b ?: '0', $a ?: '0'))
            ->map(fn (string $version) => [
                'version' => $version === '' ? null : $version,
                'phones' => $phones->get($version, collect())->count(),
                'ios' => $phones->get($version, collect())->where('platform', 'ios')->count(),
                'android' => $phones->get($version, collect())->where('platform', 'android')->count(),
                'installs' => $installs->get($version, collect())->count(),
            ])
            ->values()->all();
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
