<?php

namespace Database\Seeders;

use App\Models\City;
use App\Models\Stable;
use App\Models\StableService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Stables and riding schools in Oman (`data/oman-stables.json`, from the December 2026 contact sheet).
 * The ones with `is_active` false were found on the web and wait for an admin to check them.
 *
 * Safe to run again (local and production): a stable already there (same slug or phone) is left as its
 * owner or an admin has it. One that objects must be switched off, not deleted: a deleted one comes back.
 * No model events, so no push or WhatsApp per stable.
 *
 * php artisan db:seed --class=OmanStablesSeeder --force
 */
class OmanStablesSeeder extends Seeder
{
    /** Live before the sheet: only their empty fields are filled. */
    private const FILL = ['almutamez'];

    public function run(): void
    {
        $rows = json_decode(file_get_contents(__DIR__.'/data/oman-stables.json'), true, flags: JSON_THROW_ON_ERROR);

        $created = DB::transaction(fn () => Stable::withoutEvents(fn () => count(array_filter(array_map($this->seed(...), $rows)))));

        $this->command?->info("Stables: {$created} added, ".(count($rows) - $created).' already there.');
    }

    /** @param  array<string, mixed>  $row */
    private function seed(array $row): bool
    {
        $phone = $row['phone'];
        $stable = Stable::query()
            ->where('slug', $row['slug'])
            ->when($phone, fn (Builder $q) => $q->orWhereIn('phone', [$phone, '+'.$phone, substr($phone, 3)]))
            ->first();

        if ($stable) {
            if (in_array($row['slug'], self::FILL, true)) {
                $this->fillBlanks($stable, $row);
            }

            return false;
        }

        $city = City::query()->with('region')
            ->where('en_name', $row['city'])
            ->whereHas('region.country', fn (Builder $q) => $q->where('en_name', 'Oman'))
            ->firstOrFail();

        $stable = Stable::query()->create(Arr::except($row, ['city', 'services']) + [
            'country_id' => $city->region->country_id,
            'region_id' => $city->region_id,
            'city_id' => $city->id,
        ]);

        $stable->services()->sync(array_map($this->service(...), $row['services']));

        return true;
    }

    /** @param  array<string, mixed>  $row */
    private function fillBlanks(Stable $stable, array $row): void
    {
        // a pin belongs to its link: taken only where there is none
        $fields = ['instagram_url', 'en_description', 'ar_description', ...($stable->latitude === null ? ['map_link', 'latitude', 'longitude'] : [])];

        $stable->update(array_filter(
            Arr::only($row, $fields),
            fn (string $field) => blank($stable->getAttribute($field)) || $field === 'map_link',
            ARRAY_FILTER_USE_KEY,
        ));
    }

    private function service(string $name): int
    {
        return $name === 'Beach & Trail Rides'
            ? StableService::query()->firstOrCreate(['en_name' => $name], ['ar_name' => 'جولات ركوب على الشاطئ والمسارات'])->id
            : StableService::query()->where('en_name', $name)->firstOrFail()->id;
    }
}
