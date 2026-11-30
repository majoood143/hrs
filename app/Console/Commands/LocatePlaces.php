<?php

namespace App\Console\Commands;

use App\Models\Center;
use App\Models\Clinic;
use App\Models\Shop;
use App\Models\Stable;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;

/** Fills the directory places' map pins from their map links (re-runnable). */
class LocatePlaces extends Command
{
    protected $signature = 'places:locate {--force : Read every link again, also where a pin is set}';

    protected $description = 'Read the map pins of stables, clinics, centers and shops from their map links';

    public function handle(): int
    {
        foreach ([Stable::class, Clinic::class, Center::class, Shop::class] as $model) {
            $found = 0;

            $model::query()
                ->whereNotNull('map_link')
                ->where('map_link', '!=', '')
                ->when(! $this->option('force'), fn ($q) => $q->whereNull('latitude'))
                // by id, not by page: each place located leaves the "no pin" set, which would shift the pages
                ->lazyById()
                ->each(function (Model $place) use (&$found) {
                    $place->locateFromMapLink();
                    $found += $place->latitude !== null ? 1 : 0;
                    $place->saveQuietly();
                });

            $this->line((new $model)->getTable().": {$found}");
        }

        return self::SUCCESS;
    }
}
