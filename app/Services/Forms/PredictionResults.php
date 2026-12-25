<?php

namespace App\Services\Forms;

use App\Models\RaceResult;
use App\Services\Racing\RacingClient;
use App\Services\Racing\RacingUnavailableException;
use App\Support\Localized;
use Illuminate\Support\Carbon;
use Packstub\FormBuilder\FormBuilder;
use Packstub\FormBuilder\Models\Form;
use Packstub\FormBuilder\Models\FormSubmission;

/**
 * Who predicted best: the entries of a race prediction form ranked by the official finishing place of
 * each picked horse. A race's places are saved once (RaceResult) and the points worked out from them.
 */
class PredictionResults
{
    /** Finishing place => points; any other place, or a horse that did not finish or run, earns 0. */
    public const POINTS = [1 => 5, 2 => 4, 3 => 3, 4 => 2, 5 => 1];

    /** How many days back the scheduled check still looks for a result; "Refresh results" has no limit. */
    public const RECENT_DAYS = 7;

    public function __construct(private readonly RacingClient $racing) {}

    /**
     * The form's races, in its order.
     *
     * @return list<array{key: string, label: string, race_id: int, race_date: string}>
     */
    public function races(Form $form): array
    {
        return collect((array) $form->fields)
            ->filter(fn (mixed $item): bool => is_array($item)
                && ($item['type'] ?? null) === RaceWinnerField::id()
                && (int) ($item['data']['race_id'] ?? 0) > 0)
            ->map(fn (array $item): array => [
                'key' => (string) $item['data']['key'],
                'label' => (string) (Localized::value($item['data'], 'label') ?? $item['data']['key']),
                'race_id' => (int) $item['data']['race_id'],
                'race_date' => (string) ($item['data']['race_date'] ?? ''),
            ])
            ->values()
            ->all();
    }

    /**
     * Read a race's places from the source and save them; false while none are published (what is
     * already saved then stays).
     *
     * @throws RacingUnavailableException
     */
    public function save(int $raceId, string $date): bool
    {
        // an unknown id makes the source answer with megabytes, so vet it first (as the site does)
        $places = $this->racing->raceInfo($raceId)['exists']
            ? $this->places($this->racing->raceDetail('results', $raceId, 'en'))
            : [];

        if ($places === []) {
            return false;
        }

        RaceResult::updateOrCreate(['race_id' => $raceId], ['race_date' => $date, 'places' => $places]);

        return true;
    }

    /**
     * Read every race of the form run so far again, for a corrected result or an old form.
     *
     * @return int races with a result
     *
     * @throws RacingUnavailableException
     */
    public function refresh(Form $form): int
    {
        $today = self::today();

        return collect($this->races($form))
            ->filter(fn (array $race): bool => $race['race_date'] !== '' && $race['race_date'] <= $today)
            ->filter(fn (array $race): bool => $this->save($race['race_id'], $race['race_date']))
            ->count();
    }

    /**
     * The scheduled check: the last days' races of every prediction form, open or closed, not saved yet.
     *
     * @return int races saved
     *
     * @throws RacingUnavailableException
     */
    public function saveRecent(): int
    {
        $today = self::today();
        $from = Carbon::parse($today)->subDays(self::RECENT_DAYS)->format('Y-m-d');

        $races = FormBuilder::formModel()::query()
            ->where('fields', 'like', '%"'.RaceWinnerField::id().'"%')
            ->get()
            ->flatMap(fn (Form $form): array => $this->races($form))
            ->filter(fn (array $race): bool => $race['race_date'] >= $from && $race['race_date'] <= $today)
            ->unique('race_id');

        $saved = RaceResult::query()->whereIn('race_id', $races->pluck('race_id'))->pluck('race_id')->all();

        return $races
            ->whereNotIn('race_id', $saved)
            ->filter(fn (array $race): bool => $this->save($race['race_id'], $race['race_date']))
            ->count();
    }

    /** How many of the form's races have a saved result. */
    public function finished(Form $form): int
    {
        $ids = array_unique(array_column($this->races($form), 'race_id'));

        return RaceResult::query()->whereIn('race_id', $ids)->count();
    }

    /**
     * The entries, best first: total points, then more winners picked, then the earlier entry.
     * A race without a result yet has null points.
     *
     * @return list<array{id: int, rank: int, name: string, mobile: string, points: array<string, ?int>, firsts: int, total: int}>
     */
    public function ranking(Form $form): array
    {
        $races = $this->races($form);
        $places = RaceResult::query()->whereIn('race_id', array_column($races, 'race_id'))->get()->pluck('places', 'race_id');
        $name = $this->fieldKey($form, 'name', 'text');
        $mobile = $this->fieldKey($form, 'mobile', 'phone');

        return $form->submissions()->select(['id', 'form_id', 'data', 'created_at'])->oldest()->orderBy('id')->get()
            ->map(function (FormSubmission $entry) use ($races, $places, $name, $mobile): array {
                $points = [];
                $firsts = 0;

                foreach ($races as $race) {
                    $result = $places->get($race['race_id']);
                    $place = $result[self::text($entry, $race['key'])] ?? null;
                    $points[$race['key']] = $result === null ? null : (self::POINTS[$place] ?? 0);
                    $firsts += $place === 1 ? 1 : 0;
                }

                return [
                    'id' => $entry->id,
                    'name' => self::text($entry, $name),
                    'mobile' => self::text($entry, $mobile),
                    'points' => $points,
                    'firsts' => $firsts,
                    'total' => array_sum($points),
                ];
            })
            // the sort is stable: level entries stay in the order they came in
            ->sortBy([['total', 'desc'], ['firsts', 'desc']])
            ->values()
            ->map(fn (array $row, int $index): array => ['rank' => $index + 1] + $row)
            ->all();
    }

    private static function today(): string
    {
        return now(RacePredictions::timezone())->format('Y-m-d');
    }

    /** The field with the usual key, else the form's first one of that type. */
    private function fieldKey(Form $form, string $key, string $type): ?string
    {
        $keys = collect((array) $form->fields)->where('type', $type)->pluck('data.key');

        return $keys->contains($key) ? $key : $keys->first();
    }

    private static function text(FormSubmission $entry, ?string $key): string
    {
        $value = $key === null ? null : ($entry->data[$key] ?? null);

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * @param  array<string, mixed>  $detail  RacingClient::raceDetail() of the results page
     * @return array<int, int> horse id => finishing place, leaving out horses without one
     */
    private function places(array $detail): array
    {
        $column = array_search('fp', array_map('strtolower', $detail['table']['headers'] ?? []), true);
        $places = [];

        foreach ($column === false ? [] : ($detail['table']['rows'] ?? []) as $row) {
            $horse = (int) (collect($row)->firstWhere('link.type', 'horse')['link']['id'] ?? 0);

            if ($horse > 0 && preg_match('/\d+/', (string) ($row[$column]['text'] ?? ''), $m) && (int) $m[0] > 0) {
                $places[$horse] = (int) $m[0];
            }
        }

        return $places;
    }
}
