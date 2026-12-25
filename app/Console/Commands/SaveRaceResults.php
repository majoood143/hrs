<?php

namespace App\Console\Commands;

use App\Services\Forms\PredictionResults;
use App\Services\Racing\RacingUnavailableException;
use Illuminate\Console\Command;

class SaveRaceResults extends Command
{
    protected $signature = 'forms:race-results';

    protected $description = 'Save the results of the races in prediction forms, to rank their entries';

    public function handle(PredictionResults $results): int
    {
        try {
            $this->info("{$results->saveRecent()} race(s) saved.");
        } catch (RacingUnavailableException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
