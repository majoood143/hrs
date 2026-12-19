<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Services\Racing\RacingStatistics;
use App\Services\Racing\RacingUnavailableException;
use App\Support\RacingSeo;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

class RacingStatisticsController extends Controller
{
    public function __construct(private readonly RacingStatistics $statistics) {}

    public function index(Request $request): View
    {
        $entity = $this->choice($request->query('entity'), RacingStatistics::ENTITIES, 'horse');
        $breed = $this->choice($request->query('breed'), array_keys(RacingStatistics::BREEDS), 'all');
        $sort = $this->choice($request->query('sort'), RacingStatistics::SORTS, 'prize');
        $season = is_string($request->query('season')) ? $request->query('season') : null;
        $raw = $request->query('q');
        $q = is_string($raw) ? mb_substr(trim($raw), 0, config('racing.max_query_length')) : '';

        $state = compact('entity', 'breed', 'sort', 'q') + ['minRuns' => RacingStatistics::minRuns($entity)]
            + RacingSeo::for(__('racing.pages.statistics.title'), __('racing.pages.statistics.subtitle'));

        try {
            $table = $this->statistics->table($entity, $season, $breed, $sort, $q, app()->getLocale());
        } catch (RacingUnavailableException $e) {
            report($e);

            return view('site.racing.statistics', $state + ['unavailable' => true, 'season' => '', 'seasons' => [], 'totals' => null, 'rows' => null]);
        }

        $perPage = config('racing.handicap_per_page');
        $page = max(1, (int) $request->query('page', 1));
        $season = $table['season'];

        $rows = new LengthAwarePaginator(
            array_slice($table['rows'], ($page - 1) * $perPage, $perPage),
            count($table['rows']),
            $perPage,
            $page,
            ['path' => route('racing.statistics'), 'query' => array_filter(compact('entity', 'season', 'breed', 'sort', 'q'), fn ($v) => $v !== '')],
        );

        return view('site.racing.statistics', ['rows' => $rows, 'unavailable' => false] + $table + $state);
    }

    /** A whitelisted query value; anything else (unknown value, array, ...) falls back to the default. */
    private function choice(mixed $value, array $allowed, string $default): string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : $default;
    }
}
