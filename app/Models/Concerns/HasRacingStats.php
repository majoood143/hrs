<?php

namespace App\Models\Concerns;

use App\Services\Racing\RacingClient;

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
        return $this->verified_racing_id === null
            ? null
            : app(RacingClient::class)->personStats(static::RACING_ENTITY, $this->verified_racing_id, app()->getLocale());
    }
}
