<?php

namespace App\Filament\Stable\Support;

use App\Models\Stable;
use App\Models\User;
use Filament\Facades\Filament;

/** What the signed-in person may do in the stable open in the /stable panel (their team role, StableRole). */
final class StableAccess
{
    /** Their role allows it (StableRole::MONEY…); an admin standing in for the owner may do everything. */
    public static function may(string $permission): bool
    {
        $user = auth()->user();
        $stable = Filament::getTenant();

        return $user instanceof User && $stable instanceof Stable
            && ($user->isStableOwner() ? $user->mayInStable($stable->getKey(), $permission) : $user->managesStables());
    }
}
