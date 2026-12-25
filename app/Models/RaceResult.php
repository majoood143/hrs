<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A race's official finishing places, by the source's horse id (App\Services\Forms\PredictionResults). */
class RaceResult extends Model
{
    protected $fillable = ['race_id', 'race_date', 'places'];

    protected function casts(): array
    {
        return [
            'race_date' => 'date',
            'places' => 'array',
        ];
    }
}
