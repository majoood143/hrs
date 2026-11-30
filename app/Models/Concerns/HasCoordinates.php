<?php

namespace App\Models\Concerns;

use App\Support\Maps\MapLink;

/**
 * A directory place's map pin (`latitude`/`longitude`), read from its `map_link` whenever that
 * changes, unless the numbers were typed in the same save (admin forms). A link that cannot be
 * read clears the pin: the old one would point at the old place.
 */
trait HasCoordinates
{
    public static function bootHasCoordinates(): void
    {
        static::saving(function (self $place) {
            if ($place->isDirty('map_link') && ! $place->isDirty(['latitude', 'longitude'])) {
                $place->locateFromMapLink();
            }
        });
    }

    public function initializeHasCoordinates(): void
    {
        $this->mergeCasts(['latitude' => 'float', 'longitude' => 'float']);
        $this->mergeFillable(['latitude', 'longitude']);
    }

    public function locateFromMapLink(): void
    {
        [$this->latitude, $this->longitude] = MapLink::coordinates($this->map_link) ?? [null, null];
    }
}
