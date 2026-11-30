<?php

namespace App\Services\Stables;

use App\Enums\StableRole;
use App\Models\Stable;
use App\Models\User;
use App\Services\Sms\SmsManager;
use App\Support\Locale;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * A stable's team (`stable_user`): the owner adds people by phone with a role (StableRole), changes
 * it or removes them. Members sign in like owners (the /stable panel or the app's "Stable owners",
 * phone + code), and see only what their role allows. A stable always keeps at least one owner.
 * Every change goes in the stable's change log, with who made it.
 */
class StableTeam
{
    public function __construct(private readonly SmsManager $sms) {}

    /** @return Builder<User> the stable's members, each with `team_role` and `joined_at` (from `stable_user`) */
    public static function members(Stable $stable): Builder
    {
        return User::query()
            ->join('stable_user', 'stable_user.user_id', '=', 'users.id')
            ->where('stable_user.stable_id', $stable->getKey())
            ->select('users.*', 'stable_user.role as team_role', 'stable_user.created_at as joined_at');
    }

    /**
     * Someone already registered as a stable user (by phone) joins as they are; anyone else gets an
     * account of their own (type stable_owner, no stable of their own until they register one).
     *
     * @throws ValidationException on phone / email
     */
    public function add(Stable $stable, string $name, string $phone, string $email, StableRole $role, ?User $by = null): User
    {
        $normalized = PhoneNumber::normalize($phone);

        if ($normalized === null || strlen($normalized) < 10 || strlen($normalized) > 15) {
            throw ValidationException::withMessages(['phone' => __('account.phone_invalid')]);
        }

        $member = DB::transaction(function () use ($stable, $name, $normalized, $email, $role) {
            $user = User::query()->where('phone', $normalized)->orderByDesc('phone_verified_at')->first();

            if ($user && ! $user->isStableOwner()) {
                throw ValidationException::withMessages(['phone' => __('stable_panel.team.errors.other_account')]);
            }

            if (! $user) {
                if (User::query()->where('email', $email)->exists()) {
                    throw ValidationException::withMessages(['email' => __('stable_panel.team.errors.email_taken')]);
                }

                $user = User::create([
                    'name' => $name,
                    'email' => $email,
                    'phone' => $normalized,
                    'password' => Str::random(40),
                    'type' => User::TYPE_STABLE_OWNER,
                    'locale' => app()->getLocale(),
                ]);
                // the owner vouches for the number; signing in still needs the code sent to it
                $user->forceFill(['phone_verified_at' => now()])->save();
            }

            if ($stable->members()->whereKey($user->getKey())->exists()) {
                throw ValidationException::withMessages(['phone' => __('stable_panel.team.errors.already_member')]);
            }

            $stable->members()->attach($user->getKey(), ['role' => $role->value]);

            return $user;
        });

        $this->log($stable, $by, 'team_added', $member, $role);
        $this->tell($stable, $member, $role);

        return $member;
    }

    /** @throws ValidationException on role (the last owner cannot step down) */
    public function changeRole(Stable $stable, User $member, StableRole $role, ?User $by = null): void
    {
        DB::transaction(function () use ($stable, $member, $role) {
            $this->keepAnOwner($stable, $member, $role);
            $stable->members()->updateExistingPivot($member->getKey(), ['role' => $role->value]);
        });

        $member->forgetStableRoles();
        $this->log($stable, $by, 'team_role', $member, $role);
    }

    /**
     * Access ends at once: every request checks the team. Someone left in no stable at all is also
     * signed out of the app (their tokens; their phones stop getting booking alerts).
     *
     * @throws ValidationException on role (the last owner cannot leave)
     */
    public function remove(Stable $stable, User $member, ?User $by = null): void
    {
        DB::transaction(function () use ($stable, $member) {
            $this->keepAnOwner($stable, $member, null);
            $stable->members()->detach($member->getKey());

            if (! $member->stables()->exists()) {
                $member->tokens()->delete();
            }
        });

        $member->forgetStableRoles();
        $this->log($stable, $by, 'team_removed', $member, null);
    }

    private function keepAnOwner(Stable $stable, User $member, ?StableRole $newRole): void
    {
        if ($newRole === StableRole::Owner) {
            return;
        }

        $owners = $stable->owners()->lockForUpdate()->pluck('users.id');

        if ($owners->count() === 1 && (int) $owners->first() === (int) $member->getKey()) {
            throw ValidationException::withMessages(['role' => __('stable_panel.team.errors.last_owner')]);
        }
    }

    private function log(Stable $stable, ?User $by, string $event, User $member, ?StableRole $role): void
    {
        activity('stable')
            ->performedOn($stable)
            ->causedBy($by)
            ->event($event)
            ->withProperties([
                'stable_id' => $stable->getKey(),
                'as_admin' => $by !== null && ! $by->belongsToStable($stable->getKey()) && $by->managesStables(),
                'attributes' => array_filter(['name' => $member->name, 'phone' => $member->phone, 'role' => $role?->label()]),
            ])
            ->log($event);
    }

    /** An SMS in their language: which stable, which role, where to sign in. */
    private function tell(Stable $stable, User $member, StableRole $role): void
    {
        if (! $member->phone || ! $this->sms->canSend()) {
            return;
        }

        $locale = $member->locale ?: config('languages.default', 'en');

        try {
            $this->sms->send($member->phone, Locale::within($locale, fn () => __('stable_panel.team.sms', [
                'stable' => $stable->name,
                'role' => $role->label(),
                'url' => url('/stable'),
            ])), 'stable_team');
        } catch (Throwable $e) {
            report($e);
        }
    }
}
