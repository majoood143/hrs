<?php

namespace App\Models\Concerns;

use App\Services\Racing\RacingClient;
use App\Services\Racing\RacingUnavailableException;

/**
 * A directory person (jockey, trainer) linked to a racing club profile: their all-season numbers
 * from the club's statistics list. Needs `RACING_ENTITY` and `verified_racing_id`.
 */
trait HasRacingStats
{
    /**
     * From RacingClient::people() (cached, kept warm by `racing:warm`), once the profile is verified;
     * null when unverified, not in the list or the source is down.
     *
     * @return ?array{rank: int, runs: int, wins: int, win_rate: int}
     */
    public function racingStats(): ?array
    {
        if ($this->verified_racing_id === null) {
            return null;
        }

        try {
            $row = collect(app(RacingClient::class)->people(static::RACING_ENTITY, app()->getLocale()))->firstWhere('id', $this->verified_racing_id);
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
}
