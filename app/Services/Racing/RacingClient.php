<?php

namespace App\Services\Racing;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class RacingClient
{
    /** Set for a minute after the source failed, so visitors are not each held for the whole timeout. */
    private const DOWN_KEY = 'racing:down';

    /** Profile entity => [detail page on the source, id parameter]. */
    public const ENTITIES = [
        'horse' => ['Horse_GenWin', 'horseID'],
        'owner' => ['Owner_GenWin', 'ownerID'],
        'jockey' => ['Jockey_GenWin', 'jockeyID'],
        'trainer' => ['Trainer_GenWin', 'trainerID'],
    ];

    /** Race-day page => [meeting shell page on the source, per-race fragment]. */
    public const RACE_PAGES = [
        'results' => ['RaceResults', 'RaceResultDetails'],
        'entries' => ['RaceEntry', 'RaceEntryDetails'],
        'card' => ['RaceCard', 'RaceCardDetails'],
        'form-guide' => ['RaceFormGuide', 'RaceFormGuideDetails'],
    ];

    public function __construct(
        private readonly RacingParser $parser,
        private readonly RacingMeetingParser $meetingParser,
        private readonly RacingHandicapParser $handicapParser,
        private readonly RacingCalendarParser $calendarParser,
        private readonly RacingStatsParser $statsParser,
    ) {}

    /**
     * @return array<string, array{headers: list<string>, rows: list<array{id: int, cells: list<string>}>}>
     *
     * @throws RacingUnavailableException
     */
    public function search(string $query, RacingSearchType $type, string $locale): array
    {
        $key = sprintf('racing:search:%d:%s:%s', $type->value, $this->lang($locale), md5(mb_strtolower($query)));

        return Cache::remember($key, config('racing.cache_ttl'), fn () => $this->parser->parseSearch(
            $this->get('/', ['page' => 'Search', 'QRECsearch' => $query, 'type' => $type->value], $locale)
        ));
    }

    /**
     * @return ?array<string, mixed> see RacingParser::parseProfile(); null when the record does not exist
     *
     * @throws RacingUnavailableException
     */
    public function profile(string $entity, int $id, string $locale): ?array
    {
        [$page, $param] = self::ENTITIES[$entity];

        $key = sprintf('racing:profile:%s:%d:%s', $entity, $id, $this->lang($locale));

        $profile = Cache::remember($key, config('racing.cache_ttl'), fn () => $this->parser->parseProfile(
            $this->get("/pages/{$page}.cfm", ['type' => 'genInfo', $param => $id, 'racePageLink' => 'RaceResults'], $locale)
        ));

        return $profile === null ? null : $this->withDeclaredRuns($profile, $entity, $id, $locale);
    }

    /**
     * The source's upcoming tab stays empty until a race is run, even for a runner on today's card, so an
     * empty one is filled from the declared runners `racing:warm --declared` keeps. Never fetched here:
     * that takes a race card (~1 s) per race.
     */
    private function withDeclaredRuns(array $profile, string $entity, int $id, string $locale): array
    {
        $today = $this->today();
        $runs = array_values(array_filter(
            Cache::get($this->declaredKey($locale), []),
            fn (array $run) => ($run['runner'][$entity]['id'] ?? null) === $id && $run['date'] >= $today,
        ));

        if ($runs === []) {
            return $profile;
        }

        $profile['tabs'] = array_map(fn (array $tab) => ($tab['upcoming'] ?? false) && $tab['tables'] === []
            ? ['tables' => [$this->declaredTable($runs, $entity, $locale)], 'message' => null] + $tab
            : $tab, $profile['tabs']);

        return $profile;
    }

    /** The declared runs as a profile table: date, time, race, the runner's other people, gate, weight. */
    private function declaredTable(array $runs, string $entity, string $locale): array
    {
        $people = array_values(array_diff(['horse', 'jockey', 'trainer'], [$entity]));
        $cell = fn (?string $text, ?array $link = null) => ['text' => (string) $text, 'link' => $link, 'title' => null];

        return [
            'headers' => array_map(fn (string $column) => __("racing.card_labels.{$column}", [], $locale), ['date', 'time', 'race', ...$people, 'gate', 'weight']),
            'rows' => array_map(fn (array $run) => [
                $cell(Carbon::parse($run['date'])->locale($locale)->translatedFormat('d M y')),
                $cell($run['time']),
                $cell($run['race']['name'], ['type' => 'race', 'id' => $run['race']['id']]),
                ...array_map(fn (string $person) => isset($run['runner'][$person])
                    ? $cell($run['runner'][$person]['name'], ['type' => $person, 'id' => $run['runner'][$person]['id']])
                    : $cell(''), $people),
                $cell($run['runner']['gate'] ?? null),
                $cell($run['runner']['weight'] ?? null),
            ], $runs),
        ];
    }

    /**
     * Every runner on the race cards of the next two race days (today's included) whose race has not been
     * run yet, swapped into the cache for withDeclaredRuns(). For the scheduled `racing:warm --declared`.
     *
     * @return int runners cached
     *
     * @throws RacingUnavailableException
     */
    public function refreshDeclared(string $locale): int
    {
        $today = $this->today();
        $runs = [];

        // shortcut: only the season today falls in; meetings never straddle the late-September break
        $days = array_slice(array_values(array_filter(array_keys($this->raceDaysOfSeasonOf($today)), fn (string $day) => $day >= $today)), 0, 2);

        foreach ($days as $date) {
            // ids from the source's own race list, so the card is safe to ask for
            $races = array_values(array_filter($this->raceDay($date, $locale), fn (array $race) => $race['card'] && ! $race['results']));

            if ($races === []) {
                continue;
            }

            // the card's race names ("Ayn Athum Handicap"), like the source's Recent Results; the day list has the conditions
            $titles = array_column($this->meeting('card', $races[0]['id'], $locale)['races'] ?? [], 'title', 'id');

            foreach ($races as $race) {
                foreach ($this->raceDetail('card', $race['id'], $locale)['runners'] ?? [] as $runner) {
                    $runs[] = [
                        'date' => $date,
                        'time' => $race['time'],
                        'race' => ['id' => $race['id'], 'name' => $titles[$race['id']] ?? $race['name']],
                        'runner' => $runner,
                    ];
                }
            }
        }

        // well past the 10-minute refresh, so a stopped scheduler drops the list instead of keeping it forever
        Cache::put($this->declaredKey($locale), $runs, 1800);

        return count($runs);
    }

    private function declaredKey(string $locale): string
    {
        return 'racing:declared:'.$this->lang($locale);
    }

    /** Today on the course, where race days are dated. */
    private function today(): string
    {
        return now(config('racing.timezone'))->format('Y-m-d');
    }

    /**
     * Does this race exist, and where would the source send you for it?
     *
     * This is the only safe way to vet a race id: the source answers an unknown id on the race card /
     * form guide pages with a 9–10 MB page that takes over a minute, so those pages are never requested
     * for an id that has not passed this cheap check first.
     *
     * @return array{exists: bool, entries: int, results: int, declarations: int, page: string}
     *
     * @throws RacingUnavailableException
     */
    public function raceInfo(int $raceId): array
    {
        // the source's ids are 32-bit: above that it answers with a JSON error string, not "no such race"
        if ($raceId > 2147483647) {
            return ['exists' => false, 'entries' => 0, 'results' => 0, 'declarations' => 0, 'page' => ''];
        }

        return Cache::remember("racing:raceinfo:{$raceId}", config('racing.cache_ttl'), function () use ($raceId) {
            $data = json_decode(trim($this->get('/components/race.cfc', ['method' => 'getRaceLink', 'raceID' => $raceId])), true);

            if (! is_array($data)) {
                throw new RacingUnavailableException('Racing source returned an unexpected race response.');
            }

            $page = (string) ($data['PAGE'] ?? '');

            return [
                'exists' => preg_match('/raceFile=(\d+)/i', $page, $m) === 1 && (int) $m[1] > 0,
                'entries' => (int) ($data['TOTALENTRIES'] ?? 0),
                'results' => (int) ($data['TOTALRACERESULTS'] ?? 0),
                'declarations' => (int) ($data['TOTALDECLARATIONS'] ?? 0),
                'page' => $page,
            ];
        });
    }

    /**
     * The meeting (header + every race in it) a race belongs to; with no id, the source's default
     * meeting for that page (latest results / next entries). Never call with an unvetted id.
     *
     * @param  'results'|'entries'|'card'|'form-guide'  $page
     * @return ?array<string, mixed> see RacingMeetingParser::parseMeeting()
     *
     * @throws RacingUnavailableException
     */
    public function meeting(string $page, ?int $raceId, string $locale): ?array
    {
        $lang = $this->lang($locale);
        $key = fn (int|string $id) => "racing:meeting:{$page}:{$id}:{$lang}";

        if ($cached = Cache::get($key($raceId ?? 'default'))) {
            return $cached;
        }

        $meeting = $this->meetingParser->parseMeeting($this->get('/', array_filter([
            'page' => self::RACE_PAGES[$page][0],
            'racefile' => $raceId,
            'showIndexLink' => 'false',
        ], fn ($v) => $v !== null), $locale));

        if ($meeting !== null) {
            // every race in the meeting shares this shell, so switching race tabs costs nothing
            Cache::put($key($raceId ?? 'default'), $meeting, config('racing.cache_ttl'));

            foreach ($meeting['races'] as $race) {
                Cache::put($key($race['id']), $meeting, config('racing.cache_ttl'));
            }
        }

        return $meeting;
    }

    /**
     * One race's results / entries / race card / form guide.
     *
     * @param  'results'|'entries'|'card'|'form-guide'  $page
     * @return array<string, mixed> see RacingMeetingParser::parseFragment()
     *
     * @throws RacingUnavailableException
     */
    public function raceDetail(string $page, int $raceId, string $locale): array
    {
        $key = sprintf('racing:race:%s:%d:%s', $page, $raceId, $this->lang($locale));

        return Cache::remember($key, config('racing.cache_ttl'), fn () => $this->meetingParser->parseFragment(
            $page,
            $this->get('/pages/'.self::RACE_PAGES[$page][1].'.cfm', ['raceID' => $raceId, 'showIndexLink' => 'false', 'returnOption' => 'true'], $locale)
        ));
    }

    /**
     * Every horse for a breed / location filter ('' / TB / PA and 1 / 2 / 3), in the source's order.
     *
     * @return list<array{id: int, name: string, rating: ?int, label: ?string, change: ?int, rating_date: ?string, last_ran: ?string}>
     *
     * @throws RacingUnavailableException
     */
    /**
     * A cold cache means fetchHandicap() can take up to handicap_timeout (45s by default); with
     * no lock, every visitor who lands during that window independently starts its own 45s
     * upstream fetch, and enough concurrent ones can exhaust the PHP-FPM pool. The lock makes
     * only one of them actually fetch; the rest wait for it and then read what it stored.
     */
    public function handicap(string $breed, string $location, string $locale): array
    {
        $key = $this->handicapKey($breed, $location, $locale);
        $cached = Cache::get($key);

        if ($cached !== null) {
            return $cached;
        }

        $wait = (int) config('racing.handicap_timeout') + 5;

        try {
            return Cache::lock("{$key}:lock", $wait)->block(
                $wait,
                fn () => Cache::remember($key, config('racing.handicap_ttl'), fn () => $this->fetchHandicap($breed, $location, $locale)),
            );
        } catch (LockTimeoutException) {
            // Something is stuck holding the lock well past a normal fetch: fetch directly
            // rather than fail the visitor's request.
            return $this->fetchHandicap($breed, $location, $locale);
        }
    }

    /**
     * Re-fetch a handicap list and swap it into the cache in one step (no cold window for visitors),
     * for the scheduled `racing:warm` command.
     *
     * @throws RacingUnavailableException
     */
    public function refreshHandicap(string $breed, string $location, string $locale): int
    {
        $horses = $this->fetchHandicap($breed, $location, $locale);

        Cache::put($this->handicapKey($breed, $location, $locale), $horses, config('racing.handicap_ttl'));

        return count($horses);
    }

    /**
     * Every jockey, owner or trainer who has run a horse (the Statistics page, all seasons), with
     * their name in $locale: the list behind the Arabic name search. One quick call (~2 s), cached
     * like the handicap list and kept warm by `racing:warm`.
     *
     * @param  'owner'|'jockey'|'trainer'  $entity
     * @return list<array{id: int, name: string, rank: int, wins: int, runs: int}>
     *
     * @throws RacingUnavailableException
     */
    public function people(string $entity, string $locale): array
    {
        return Cache::remember($this->peopleKey($entity, $locale), config('racing.handicap_ttl'), fn () => $this->fetchPeople($entity, $locale));
    }

    /**
     * One person's all-season numbers from people(); null when they are not listed or the source is down.
     *
     * @param  'owner'|'jockey'|'trainer'  $entity
     * @return ?array{rank: int, runs: int, wins: int, win_rate: int}
     */
    public function personStats(string $entity, int $id, string $locale): ?array
    {
        try {
            $row = collect($this->people($entity, $locale))->firstWhere('id', $id);
        } catch (RacingUnavailableException) {
            return null;
        }

        return $row === null ? null : [
            'rank' => $row['rank'],
            'runs' => $row['runs'],
            'wins' => $row['wins'],
            'win_rate' => $row['runs'] > 0 ? (int) round($row['wins'] * 100 / $row['runs']) : 0,
        ];
    }

    /**
     * Re-fetch a people list and swap it into the cache, for `racing:warm`.
     *
     * @param  'owner'|'jockey'|'trainer'  $entity
     *
     * @throws RacingUnavailableException
     */
    public function refreshPeople(string $entity, string $locale): int
    {
        $people = $this->fetchPeople($entity, $locale);

        Cache::put($this->peopleKey($entity, $locale), $people, config('racing.handicap_ttl'));

        return count($people);
    }

    /**
     * A Statistics list, best prize money first: one season ('25/26', from seasons()) or every season ('').
     * ~1.5 s a call, ~8 s for the horses of every season; a season that is over is cached for a day.
     *
     * @param  'horse'|'owner'|'jockey'|'trainer'  $entity
     * @param  'TB,PA'|'TB'|'PA'  $breed
     * @return list<array{id: int, name: string, rank: int, wins: int, places: list<int>, runs: int, prize_money: float}>
     *
     * @throws RacingUnavailableException
     */
    public function statistics(string $entity, string $season, string $breed, string $locale): array
    {
        return Cache::remember(
            $this->statisticsKey($entity, $season, $breed, $locale),
            $this->statisticsTtl($season),
            fn () => $this->fetchStatistics($entity, $season, $breed, $locale),
        );
    }

    /**
     * Re-fetch a Statistics list and swap it into the cache, for `racing:warm`.
     *
     * @throws RacingUnavailableException
     */
    public function refreshStatistics(string $entity, string $season, string $breed, string $locale): int
    {
        $rows = $this->fetchStatistics($entity, $season, $breed, $locale);

        Cache::put($this->statisticsKey($entity, $season, $breed, $locale), $rows, $this->statisticsTtl($season));

        return count($rows);
    }

    private function statisticsKey(string $entity, string $season, string $breed, string $locale): string
    {
        return sprintf('racing:statistics:%s:%s:%s:%s', $entity, $season ?: 'all', $breed, $this->lang($locale));
    }

    private function statisticsTtl(string $season): int
    {
        $over = $season !== '' && self::seasonRange($season)['to'] < date('Y-m-d');

        return (int) config($over ? 'racing.past_day_ttl' : 'racing.handicap_ttl');
    }

    private function peopleKey(string $entity, string $locale): string
    {
        return sprintf('racing:people:%s:%s', $entity, $this->lang($locale));
    }

    /** @throws RacingUnavailableException */
    private function fetchPeople(string $entity, string $locale): array
    {
        return $this->fetchStatistics($entity, '', 'TB,PA', $locale);
    }

    /** @throws RacingUnavailableException */
    private function fetchStatistics(string $entity, string $season, string $breed, string $locale): array
    {
        $component = $entity === 'horse' ? 'Horse' : $entity; // the source's own spelling

        return $this->statsParser->parse($this->get("/components/{$component}.cfc", [
            'method' => 'get'.ucfirst($entity).'Stats',
            'jqgrid' => 'true',
            'breed' => $breed,
            'season' => $season,
            'rows' => 10000,
            'page' => 1,
        ], $locale, config('racing.handicap_timeout')));
    }

    private function handicapKey(string $breed, string $location, string $locale): string
    {
        return sprintf('racing:handicap:%s:%s:%s', $breed ?: 'all', $location, $this->lang($locale));
    }

    /** @throws RacingUnavailableException */
    private function fetchHandicap(string $breed, string $location, string $locale): array
    {
        return $this->handicapParser->parse($this->get('/components/race.cfc', [
            'method' => 'getHandicapRatings',
            'jqgrid' => 'true',
            'horseName' => '',
            'horseBreed' => $breed,
            'horseLoc' => $location,
            'rows' => 10000,
            'page' => 1,
        ], $locale, config('racing.handicap_timeout')));
    }

    /**
     * Which of our race-day pages a source link (e.g. "?page=RaceEntry&raceFile=10005") stands for.
     *
     * @return 'results'|'entries'|'card'|'form-guide'
     */
    public static function pageKey(string $sourcePage): string
    {
        return match (true) {
            stripos($sourcePage, 'raceentry') !== false => 'entries',
            stripos($sourcePage, 'racecard') !== false => 'card',
            stripos($sourcePage, 'raceformguide') !== false => 'form-guide',
            default => 'results',
        };
    }

    /**
     * A season runs 1 October to 30 September: "25/26" => 2025-10-01 .. 2026-09-30.
     *
     * @return array{from: string, to: string}
     */
    public static function seasonRange(string $season): array
    {
        $yy = (int) substr($season, 0, 2);
        $year = $yy > 50 ? 1900 + $yy : 2000 + $yy;

        return ['from' => "{$year}-10-01", 'to' => ($year + 1).'-09-30'];
    }

    /** The season a date belongs to: October to December start it, January to September finish it. */
    public static function seasonOf(string $date): string
    {
        [$year, $month] = array_map('intval', explode('-', $date));
        $start = $month >= 10 ? $year : $year - 1;

        return sprintf('%02d/%02d', $start % 100, ($start + 1) % 100);
    }

    /**
     * The seasons the calendar offers, newest first.
     *
     * @return list<string>
     *
     * @throws RacingUnavailableException
     */
    public function seasons(): array
    {
        return Cache::remember('racing:calendar:seasons', 86400, function () {
            $seasons = $this->calendarParser->parseSeasons($this->get('/', ['page' => 'RaceCalendar', 'showIndexLink' => 'false']));

            if ($seasons !== []) {
                return $seasons;
            }

            // the season list is a <select> on the source's page; if that markup ever changes, still offer
            // every season back to the earliest data (2011/12) rather than a broken calendar
            $latest = (int) date('n') >= 9 ? (int) date('Y') : (int) date('Y') - 1;

            return array_map(fn (int $y) => sprintf('%02d/%02d', $y % 100, ($y + 1) % 100), range($latest, 2011));
        });
    }

    /**
     * Every race day of a season. The season must come from seasons(): the source answers a malformed
     * date range with every race it has ever run (98 KB, ~11 s), so only dates we build are ever sent.
     *
     * @return array<string, ?string> Y-m-d => meeting name (English only, the source does not translate it)
     *
     * @throws RacingUnavailableException
     */
    public function raceDays(string $season): array
    {
        if (preg_match('#^\d{2}/\d{2}$#', $season) !== 1) {
            throw new \InvalidArgumentException("Not a season: {$season}");
        }

        ['from' => $from, 'to' => $to] = self::seasonRange($season);

        return Cache::remember("racing:calendar:days:{$from}", config('racing.calendar_ttl'), fn () => $this->calendarParser->parseDays(
            $this->get('/components/race.cfc', ['method' => 'getRaceDetailsWeb', 'returnType' => 'raceDates', 'dateFrom' => $from, 'dateTo' => $to])
        ));
    }

    /**
     * The race days of the season a date falls in; empty when the calendar does not offer that season
     * (so only seasons from seasons() ever reach the source).
     *
     * @return array<string, ?string> Y-m-d => meeting name
     *
     * @throws RacingUnavailableException
     */
    public function raceDaysOfSeasonOf(string $date): array
    {
        $season = self::seasonOf($date);

        return in_array($season, $this->seasons(), true) ? $this->raceDays($season) : [];
    }

    /**
     * The race day to open on: the next one from today; once the season is over, the first of the next
     * season; else the last one run. Like the source's own widget (the website's and the app's).
     *
     * @throws RacingUnavailableException
     */
    public function defaultRaceDay(string $today): ?string
    {
        $current = $this->raceDaysOfSeasonOf($today);

        foreach (array_keys($current) as $day) {
            if ($day >= $today) {
                return $day;
            }
        }

        // raceDays() is sorted, so the first key is the earliest
        $next = $this->raceDaysOfSeasonOf(date('Y-m-d', strtotime(self::seasonRange(self::seasonOf($today))['to'].' +1 day')));

        if ($next !== []) {
            return array_key_first($next);
        }

        // today's season is not offered (yet): the newest one's last race day rather than nothing
        $seasons = $this->seasons();
        $latest = $current !== [] ? $current : ($seasons !== [] ? $this->raceDays($seasons[0]) : []);

        return array_key_last($latest);
    }

    /**
     * The races run (or scheduled) on one day, with which of their pages / video / photo exist. The date
     * must be one raceDays() lists. The source pages this call three rows at a time unless `rows` is
     * given, so a generous page size is always sent.
     *
     * @return list<array<string, mixed>> see RacingCalendarParser::parseRaces()
     *
     * @throws RacingUnavailableException
     */
    public function raceDay(string $date, string $locale): array
    {
        if (preg_match('#^(\d{4})-(\d{2})-(\d{2})$#', $date, $m) !== 1 || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            throw new \InvalidArgumentException("Not a date: {$date}");
        }

        // a race day that is over never changes again, so the archive is cached far longer than today / upcoming days
        $ttl = $date < now()->format('Y-m-d') ? config('racing.past_day_ttl') : config('racing.cache_ttl');

        return Cache::remember("racing:calendar:races:{$date}:{$this->lang($locale)}", $ttl, fn () => $this->calendarParser->parseRaces(
            $this->get('/components/race.cfc', ['method' => 'getRaceDetailsWeb', 'dateFrom' => $date, 'dateTo' => $date, 'rows' => 100, 'page' => 1], $locale)
        ));
    }

    /**
     * Where the source sends a click on a calendar date: the results of that meeting's first race once it
     * has run, its entries before that. Only call for a date that raceDays() lists.
     *
     * @return ?array{page: string, race: int}
     *
     * @throws RacingUnavailableException
     */
    public function raceLinkByDate(string $date): ?array
    {
        if (preg_match('#^(\d{4})-(\d{2})-(\d{2})$#', $date, $m) !== 1 || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return Cache::remember("racing:calendar:link:{$date}", config('racing.calendar_ttl'), fn () => $this->calendarParser->parseLink(
            $this->get('/components/race.cfc', ['method' => 'getRaceLinkByDate', 'raceDate' => $date])
        ));
    }

    /**
     * Fetch an image (owner silks, ...) so the browser never needs the source's http:// URL.
     * Only /img/* paths are accepted.
     *
     * @return ?array{body: string, type: string}
     */
    public function image(string $path): ?array
    {
        if (! preg_match('#^/img/[\w\s./()\'-]+\.(jpe?g|png|gif)$#i', $path) || str_contains($path, '..')) {
            return null;
        }

        // kept a day (a race card shows the same silks to everyone); a miss for a few minutes, so a
        // broken image does not send every visitor to the source either
        $key = 'racing:image:'.md5($path);
        $cached = Cache::get($key);

        if ($cached !== null) {
            return $cached === false ? null : ['body' => base64_decode($cached['body']), 'type' => $cached['type']];
        }

        $response = $this->request()->get($path);
        $image = $response->successful() && str_starts_with((string) $response->header('Content-Type'), 'image/')
            ? ['body' => $response->body(), 'type' => $response->header('Content-Type')]
            : null;

        // base64: the database cache stores text
        Cache::put($key, $image ? ['body' => base64_encode($image['body']), 'type' => $image['type']] : false, $image ? now()->addDay() : now()->addMinutes(5));

        return $image;
    }

    /** The source keeps language in its session, so it is sent explicitly on every call. */
    private function lang(string $locale): string
    {
        return $locale === 'ar' ? 'ar' : 'en';
    }

    private function request(?int $timeout = null): PendingRequest
    {
        return Http::baseUrl(config('racing.base_url'))
            ->timeout($timeout ?? config('racing.timeout'))
            ->retry(1, 250, throw: false)
            ->withUserAgent('HRS-Website/1.0');
    }

    /** @throws RacingUnavailableException */
    private function get(string $path, array $query, ?string $locale = null, ?int $timeout = null): string
    {
        // a source that hangs would hold a web worker per visitor for the whole timeout: once it fails, stop asking for a minute
        if (Cache::has(self::DOWN_KEY)) {
            throw new RacingUnavailableException('Racing source marked down after a recent failure');
        }

        // under load the source answers some requests with an HTTP 200 "showError()" page; the same request works moments later
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            if ($attempt > 1) {
                usleep(300_000);
            }

            try {
                $response = $this->request($timeout)->get($path, $locale === null ? $query : $query + ['lang' => $this->lang($locale)]);
            } catch (ConnectionException $e) {
                Cache::put(self::DOWN_KEY, true, 60);

                throw new RacingUnavailableException('Racing source unreachable: '.$e->getMessage(), 0, $e);
            }

            if ($response->failed()) {
                if ($response->serverError()) {
                    Cache::put(self::DOWN_KEY, true, 60);
                }

                throw new RacingUnavailableException('Racing source responded with HTTP '.$response->status());
            }

            if (! str_contains($response->body(), 'showError')) {
                return $response->body();
            }
        }

        throw new RacingUnavailableException('Racing source kept answering with its error page: '.$path.' '.($query['method'] ?? $query['page'] ?? ''));
    }
}
