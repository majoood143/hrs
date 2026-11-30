<?php

namespace App\Http\Controllers\Api\V1\Owner\Concerns;

use App\Models\Stable;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * The stable in the URL, among the signed-in member's own: someone else's is simply not found. With a
 * permission (StableRole::MONEY…), a role without it gets a 403 `code: not_allowed`.
 */
trait FindsOwnerStable
{
    protected function ownerStable(Request $request, string $slug, ?string $permission = null): Stable
    {
        /** @var User $user */
        $user = $request->user('owner_api');
        $stable = $user->stables()->where('stables.slug', $slug)->firstOrFail();

        abort_if($permission !== null && ! $user->mayInStable($stable->getKey(), $permission),
            response()->json(['message' => __('api.owner.not_allowed'), 'code' => 'not_allowed'], 403));

        return $stable;
    }

    /** The signed-in member's role in that stable allows it. */
    protected function mayIn(Request $request, Stable|int $stable, string $permission): bool
    {
        /** @var User $user */
        $user = $request->user('owner_api');

        return $user->mayInStable($stable instanceof Stable ? $stable->getKey() : $stable, $permission);
    }
}
