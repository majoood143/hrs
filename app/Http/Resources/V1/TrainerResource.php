<?php

namespace App\Http\Resources\V1;

use App\Models\Trainer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A trainer (list card and detail: the same fields; the detail adds the racing statistics).
 *
 * @mixin Trainer
 */
class TrainerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $options = Trainer::typeOptions();

        return [
            'id' => (int) $this->id,
            'name' => (string) $this->name,
            /** @var array<int, array{value: string, label: string}> */
            'types' => collect($this->types ?? [])
                ->filter(fn ($type) => isset($options[$type]))
                ->map(fn (string $type) => ['value' => $type, 'label' => $options[$type]])
                ->values()
                ->all(),
            'years_experience' => $this->years_experience,
            'country' => LookupResource::make($this->whenLoaded('country')),
            'region' => LookupResource::make($this->whenLoaded('region')),
            'city' => LookupResource::make($this->whenLoaded('city')),
            'description' => $this->description,
            'cover_photo_url' => $this->cover_photo_url,
            'contact_number' => (string) $this->contact_number,
            /** Their racing club profile (`racing/trainer/{id}`), once an admin checked it; else null. */
            'racing_trainer_id' => $this->verified_racing_id,
            /**
             * All-season numbers from the racing club (rank among trainers, runners, wins, win rate in %);
             * detail only, null on lists, when unverified or while the racing source is down.
             *
             * @var array{rank: int, runs: int, wins: int, win_rate: int}|null
             */
            'racing_stats' => $this->when($request->route('id') !== null, fn () => $this->racingStats(), null),
            'views_count' => (int) $this->views_count,
            'created_at' => $this->created_at?->toIso8601String(),
            /** The trainer's page on the website, for sharing. */
            'share_url' => route('trainers.show', $this->resource),
        ];
    }
}
