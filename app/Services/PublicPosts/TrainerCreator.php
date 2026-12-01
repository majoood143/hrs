<?php

namespace App\Services\PublicPosts;

use App\Models\City;
use App\Models\Trainer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/** A trainer adding themselves from the app (no website form yet). */
class TrainerCreator extends PublicPostCreator
{
    public function rules(): array
    {
        return [
            'en_name' => ['required', 'string', 'max:255'],
            'ar_name' => ['required', 'string', 'max:255'],
            'types' => ['required', 'array', 'min:1'],
            'types.*' => ['string', Rule::in(Trainer::TYPES)],
            'years_experience' => ['nullable', 'integer', 'min:0', 'max:80'],
            'city_id' => ['required', 'exists:cities,id'],
            'cover_photo' => ['nullable', 'image', 'max:4096'],
            'description_en' => ['nullable', 'string', 'max:5000'],
            'description_ar' => ['nullable', 'string', 'max:5000'],
            /** Their racing club profile, if they race; an admin checks it before it shows. */
            'racing_trainer_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function attributes(): array
    {
        return [
            'en_name' => __('trainers.name_en'),
            'ar_name' => __('trainers.name_ar'),
            'types' => __('trainers.types_label'),
            'years_experience' => __('trainers.years_experience'),
            'city_id' => __('trainers.city'),
            'cover_photo' => __('trainers.cover_photo'),
            'racing_trainer_id' => __('trainers.racing_trainer_id'),
        ];
    }

    protected function make(array $data, array $files, string $contactNumber, string $status): Model
    {
        $city = City::with('region')->findOrFail($data['city_id']);

        $post = Trainer::create([
            'en_name' => $data['en_name'],
            'ar_name' => $data['ar_name'],
            'types' => array_values(array_unique($data['types'])),
            'years_experience' => $data['years_experience'] ?? null,
            'country_id' => $city->region->country_id,
            'region_id' => $city->region_id,
            'city_id' => $city->id,
            'cover_photo' => isset($files['cover_photo']) ? $this->store($files['cover_photo'], 'trainers/covers') : null,
            'description_en' => $data['description_en'] ?? null,
            'description_ar' => $data['description_ar'] ?? null,
            'contact_number' => $contactNumber,
            'racing_trainer_id' => $data['racing_trainer_id'] ?? null,
            'status' => $status,
        ]);

        return $post;
    }
}
