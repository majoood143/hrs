<?php

namespace App\Services\Racing;

/**
 * The racing club's Statistics page as the website and the app show it: horses, jockeys, trainers
 * and owners of one season (or all of them), ranked by prize money like the source, or by wins,
 * win rate or prize money per run. Ranks are given before the name filter, so a searched name keeps its real rank.
 */
final class RacingStatistics
{
    public const ENTITIES = ['horse', 'jockey', 'trainer', 'owner'];

    /** URL value => value the source expects. */
    public const BREEDS = ['all' => 'TB,PA', 'pa' => 'PA', 'tb' => 'TB'];

    public const SORTS = ['prize', 'wins', 'win_rate', 'prize_per_run'];

    public const ALL_SEASONS = 'all';

    public function __construct(private readonly RacingClient $racing) {}

    /** Wins between two career milestones, and how close counts as close. */
    private const MILESTONE_STEP = 50;

    private const MILESTONE_NEAR = 5;

    /** Runs needed to be ranked by a rate (win rate, prize per run), or one win from one run would lead the list. */
    public static function minRuns(string $entity): int
    {
        return $entity === 'horse' ? 5 : 20;
    }

    /**
     * @param  ?string  $season  one of the calendar's seasons or `all`; anything else = the current one
     * @return array{season: string, seasons: list<string>, totals: array{wins: int, runs: int, prize_money: float}, highlights: list<array{key: string, title: string, text: string, id: int, name: string}>, rows: list<array{id: int, name: string, rank: ?int, wins: int, places: list<int>, runs: int, win_rate: int, prize_per_run: float, prize_money: float}>}
     *
     * @throws RacingUnavailableException
     */
    public function table(string $entity, ?string $season, string $breed, string $sort, string $q, string $locale): array
    {
        $seasons = $this->racing->seasons();

        // only seasons the source offers ever reach it
        if ($season !== self::ALL_SEASONS && ! in_array($season, $seasons, true)) {
            $season = $this->currentSeason($locale);
        }

        $sourceSeason = $season === self::ALL_SEASONS ? '' : $season;
        $rows = $this->racing->statistics($entity, $sourceSeason, self::BREEDS[$breed], $locale);
        $totals = [
            'wins' => array_sum(array_column($rows, 'wins')),
            'runs' => array_sum(array_column($rows, 'runs')),
            'prize_money' => array_sum(array_column($rows, 'prize_money')),
        ];
        $highlights = [
            ...self::highlights($rows, self::minRuns($entity)),
            // career wins say nothing about a past season or one breed
            ...($breed === 'all' && $season === $this->currentSeason($locale) ? $this->milestones($entity, $rows, $locale) : []),
        ];
        $rows = self::rank($rows, $sort, self::minRuns($entity));

        if ($q !== '') {
            $rows = $this->named($rows, $q, $entity, $sourceSeason, $breed, $locale);
        }

        return ['season' => $season, 'seasons' => $seasons, 'totals' => $totals, 'highlights' => $highlights, 'rows' => $rows];
    }

    /**
     * The current season's number one (by prize money) of each kind; a kind with no runs yet is left out.
     *
     * @return array{season: string, leaders: array<string, array<string, mixed>>}
     *
     * @throws RacingUnavailableException
     */
    public function leaders(string $locale): array
    {
        $season = $this->currentSeason($locale);
        $leaders = [];

        foreach (self::ENTITIES as $entity) {
            $rows = self::rank($this->racing->statistics($entity, $season, self::BREEDS['all'], $locale), 'prize', 0);

            if ($rows !== []) {
                $leaders[$entity] = $rows[0];
            }
        }

        return ['season' => $season, 'leaders' => $leaders];
    }

    /**
     * The newest season with runs: the calendar offers a season before its first race.
     *
     * @throws RacingUnavailableException
     */
    public function currentSeason(string $locale): string
    {
        $seasons = $this->racing->seasons();

        foreach (array_slice($seasons, 0, 2) as $season) {
            if ($this->racing->statistics('jockey', $season, self::BREEDS['all'], $locale) !== []) {
                return $season;
            }
        }

        return $seasons[0];
    }

    /**
     * The list's stories: unbeaten (2+ runs), most often in the first three, most second places without
     * a win, most runs. One with nobody to name is left out; equal ones go to the most prize money.
     *
     * @return list<array{key: string, title: string, text: string, id: int, name: string}>
     */
    private static function highlights(array $rows, int $minRuns): array
    {
        $top3 = fn (array $row) => $row['runs'] > 0 ? array_sum(array_slice($row['places'], 0, 3)) / $row['runs'] : 0;

        $scores = [
            'unbeaten' => fn (array $row) => $row['runs'] >= 2 && $row['wins'] === $row['runs'] ? $row['runs'] : 0,
            'consistent' => fn (array $row) => $row['runs'] >= $minRuns ? $top3($row) : 0,
            'waiting' => fn (array $row) => $row['wins'] === 0 && $row['places'][1] >= 2 ? $row['places'][1] : 0,
            'busiest' => fn (array $row) => $row['runs'],
        ];
        $highlights = [];

        foreach ($scores as $key => $score) {
            // a stable sort over the source's order, which is by prize money
            $best = collect($rows)->sortByDesc($score)->first();

            if ($best !== null && $score($best) > 0) {
                $highlights[] = self::highlight($key, $best, [
                    'runs' => $best['runs'],
                    'seconds' => $best['places'][1],
                    'percent' => (int) round($top3($best) * 100),
                ]);
            }
        }

        return $highlights;
    }

    /**
     * Up to three people of this season's list about to reach 50, 100, 150… wins in all seasons,
     * the closest first. Horses never win that many races.
     *
     * @return list<array{key: string, title: string, text: string, id: int, name: string}>
     */
    private function milestones(string $entity, array $rows, string $locale): array
    {
        if ($entity === 'horse') {
            return [];
        }

        try {
            $career = array_column($this->racing->people($entity, $locale), 'wins', 'id');
        } catch (RacingUnavailableException $e) {
            report($e);

            return [];
        }

        $left = fn (array $row) => self::MILESTONE_STEP - $career[$row['id']] % self::MILESTONE_STEP;

        return collect($rows)
            ->filter(fn (array $row) => isset($career[$row['id']]) && $left($row) <= self::MILESTONE_NEAR)
            ->sortBy($left)
            ->take(3)
            ->map(fn (array $row) => self::highlight('milestone', $row, [
                'wins' => $career[$row['id']],
                'left' => $left($row),
                'goal' => $career[$row['id']] + $left($row),
            ]))
            ->values()
            ->all();
    }

    /** @return array{key: string, title: string, text: string, id: int, name: string} */
    private static function highlight(string $key, array $row, array $numbers): array
    {
        return [
            'key' => $key,
            'title' => __("racing.statistics.highlights.{$key}.title"),
            'text' => __("racing.statistics.highlights.{$key}.text", $numbers),
            'id' => $row['id'],
            'name' => $row['name'],
        ];
    }

    /** @return list<array<string, mixed>> best first, with `rank` (null: too few runs for a rate), `win_rate` in % and `prize_per_run` */
    private static function rank(array $rows, string $sort, int $minRuns): array
    {
        $value = fn (array $row) => match ($sort) {
            'wins' => $row['wins'],
            'win_rate' => $row['runs'] >= $minRuns ? $row['wins'] / $row['runs'] : -1,
            'prize_per_run' => $row['runs'] >= $minRuns ? $row['prize_money'] / $row['runs'] : -1,
            default => $row['prize_money'],
        };

        // equal: the source's own order (prize money)
        usort($rows, fn (array $a, array $b) => ($value($b) <=> $value($a)) ?: ($a['rank'] <=> $b['rank']));

        foreach ($rows as $i => $row) {
            $rows[$i]['rank'] = $value($row) < 0 ? null : $i + 1;
            $rows[$i]['win_rate'] = $row['runs'] > 0 ? (int) round($row['wins'] * 100 / $row['runs']) : 0;
            $rows[$i]['prize_per_run'] = $row['runs'] > 0 ? round($row['prize_money'] / $row['runs']) : 0.0;
        }

        return $rows;
    }

    /** The rows whose name contains $q in any of the site's languages. */
    private function named(array $rows, string $q, string $entity, string $season, string $breed, string $locale): array
    {
        $names = [array_column($rows, 'name', 'id')];

        foreach (array_diff(array_keys(config('languages.available')), [$locale]) as $other) {
            try {
                $names[] = array_column($this->racing->statistics($entity, $season, self::BREEDS[$breed], $other), 'name', 'id');
            } catch (RacingUnavailableException $e) {
                report($e);
            }
        }

        $needle = ArabicNameSearch::fold($q);

        return array_values(array_filter($rows, function (array $row) use ($names, $needle) {
            foreach ($names as $list) {
                if (mb_strpos(ArabicNameSearch::fold($list[$row['id']] ?? ''), $needle) !== false) {
                    return true;
                }
            }

            return false;
        }));
    }
}
