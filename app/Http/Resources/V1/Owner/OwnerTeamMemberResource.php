<?php

namespace App\Http\Resources\V1\Owner;

use App\Enums\StableRole;
use App\Http\Resources\V1\OptionResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Someone in a stable's team, with their role there (the user row carries `team_role` / `joined_at`
 * from `stable_user`).
 *
 * @property-read User $resource
 */
class OwnerTeamMemberResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $this->resource;
        $role = StableRole::fromPivot($user->getAttribute('team_role'));

        return [
            'id' => (int) $user->id,
            'name' => (string) $user->name,
            /** @var string|null */
            'email' => $user->email,
            /** With the country code, digits only. @var string|null */
            'phone' => $user->phone,
            /** owner | manager | staff */
            'role' => OptionResource::of($role->value, $role->label()),
            /** The signed-in owner themselves. */
            'is_me' => (int) $user->id === (int) $request->user('owner_api')?->getKey(),
            /** @var string|null */
            'joined_at' => $user->getAttribute('joined_at') ? (string) $user->getAttribute('joined_at') : null,
        ];
    }
}
