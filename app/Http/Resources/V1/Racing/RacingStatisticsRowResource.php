<?php

namespace App\Http\Resources\V1\Racing;

use App\Http\Resources\V1\MoneyResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A horse, jockey, trainer or owner in the season statistics (opens the racing profile by `id`).
 *
 * @property array{id: int, name: string, rank: ?int, wins: int, places: list<int>, runs: int, win_rate: int, prize_per_run: float, prize_money: float} $resource
 */
class RacingStatisticsRowResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->resource['id'],
            'name' => (string) $this->resource['name'],
            /** @var int|null In the order asked for; null when there are too few runs for a win-rate or prize-per-run rank. */
            'rank' => $this->resource['rank'],
            'wins' => (int) $this->resource['wins'],
            /** @var list<int> How many times 1st, 2nd, 3rd, 4th and 5th. */
            'places' => $this->resource['places'],
            'runs' => (int) $this->resource['runs'],
            /** Wins per 100 runs. */
            'win_rate' => (int) $this->resource['win_rate'],
            /** To the nearest whole unit. */
            'prize_per_run' => new MoneyResource($this->resource['prize_per_run']),
            'prize_money' => new MoneyResource($this->resource['prize_money']),
        ];
    }
}
