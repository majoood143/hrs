<?php

namespace App\Console\Commands;

use App\Services\Racing\RacingClient;
use App\Services\Racing\RacingStatistics;
use App\Services\Racing\RacingUnavailableException;
use Illuminate\Console\Command;

class WarmRacingCache extends Command
{
    protected $signature = 'racing:warm {--declared : Only the declared runners of the next race days, behind the profiles\' upcoming races}';

    protected $description = 'Refresh the racing lists (handicap ratings, and the statistics behind the Arabic name search) so visitors never wait for a cold cache';

    public function handle(RacingClient $racing, RacingStatistics $statistics): int
    {
        $failed = false;

        foreach (array_keys(config('languages.available')) as $locale) {
            if ($this->option('declared')) {
                try {
                    $count = $racing->refreshDeclared($locale);

                    $this->info("Declared runners ({$locale}): {$count} cached.");
                } catch (RacingUnavailableException $e) {
                    $this->error("Declared runners ({$locale}): {$e->getMessage()}");
                    $failed = true;
                }

                continue;
            }

            try {
                $count = $racing->refreshHandicap('', '1', $locale);

                $this->info("Handicap ratings ({$locale}): {$count} horses cached.");
            } catch (RacingUnavailableException $e) {
                $this->error("Handicap ratings ({$locale}): {$e->getMessage()}");
                $failed = true;
            }

            // the lists behind the Arabic name search
            foreach (['owner', 'jockey', 'trainer'] as $entity) {
                try {
                    $count = $racing->refreshPeople($entity, $locale);

                    $this->info("Statistics, {$entity}s ({$locale}): {$count} cached.");
                } catch (RacingUnavailableException $e) {
                    $this->error("Statistics, {$entity}s ({$locale}): {$e->getMessage()}");
                    $failed = true;
                }
            }

            // the Statistics page as it opens, and its one slow list (the horses of every season)
            try {
                $season = $statistics->currentSeason($locale);

                foreach (RacingStatistics::ENTITIES as $entity) {
                    $racing->refreshStatistics($entity, $season, RacingStatistics::BREEDS['all'], $locale);
                }

                $racing->refreshStatistics('horse', '', RacingStatistics::BREEDS['all'], $locale);

                $this->info("Season statistics {$season} ({$locale}): cached.");
            } catch (RacingUnavailableException $e) {
                $this->error("Season statistics ({$locale}): {$e->getMessage()}");
                $failed = true;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
