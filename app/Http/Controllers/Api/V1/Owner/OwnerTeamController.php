<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Enums\StableRole;
use App\Http\Controllers\Api\V1\Owner\Concerns\FindsOwnerStable;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\Owner\OwnerTeamMemberResource;
use App\Models\Stable;
use App\Models\User;
use App\Services\Stables\StableTeam;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The stable's team, like the /stable panel's Team page: owners only (403 `not_allowed` for the
 * rest). Rules in Services\Stables\StableTeam; a refused change is a 422 on `phone`, `email` or `role`.
 */
class OwnerTeamController extends Controller
{
    use FindsOwnerStable;

    public function __construct(private readonly StableTeam $team) {}

    /**
     * My stable's team
     *
     * Everyone in it with their role, and the roles to pick from with what each may do.
     */
    public function index(Request $request, string $slug): JsonResponse
    {
        $stable = $this->ownerStable($request, $slug, StableRole::SETTINGS);

        return response()->json([
            'roles' => collect(StableRole::cases())->map(fn (StableRole $role) => [
                /** owner | manager | staff */
                'value' => $role->value,
                'label' => $role->label(),
                'hint' => $role->description(),
            ])->all(),
            'data' => OwnerTeamMemberResource::collection(StableTeam::members($stable)->orderBy('joined_at')->get()),
        ]);
    }

    /**
     * Add someone to the team
     *
     * By their mobile number, which they then sign in with (they are sent an SMS). Someone who already
     * has a stable account joins with it, and the name and email are not used.
     */
    public function store(Request $request, string $slug): JsonResponse
    {
        $stable = $this->ownerStable($request, $slug, StableRole::SETTINGS);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            /** @example 92001122 */
            'phone' => ['required', 'string', 'max:30'],
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', Rule::enum(StableRole::class)],
        ]);

        $member = $this->team->add($stable, $data['name'], $data['phone'], $data['email'], StableRole::from($data['role']), $this->me($request));

        return response()->json([
            'data' => OwnerTeamMemberResource::make($this->member($stable, $member->getKey())),
            'message' => __('stable_panel.team.added'),
        ], 201);
    }

    /** Change someone's role */
    public function update(Request $request, string $slug, int $id): JsonResponse
    {
        $stable = $this->ownerStable($request, $slug, StableRole::SETTINGS);
        $data = $request->validate(['role' => ['required', Rule::enum(StableRole::class)]]);

        $this->team->changeRole($stable, $this->member($stable, $id), StableRole::from($data['role']), $this->me($request));

        return response()->json([
            'data' => OwnerTeamMemberResource::make($this->member($stable, $id)),
            'message' => __('stable_panel.team.updated'),
        ]);
    }

    /** Remove someone from the team (their access to the stable ends at once). */
    public function destroy(Request $request, string $slug, int $id): JsonResponse
    {
        $stable = $this->ownerStable($request, $slug, StableRole::SETTINGS);

        $this->team->remove($stable, $this->member($stable, $id), $this->me($request));

        return response()->json(['message' => __('stable_panel.team.removed')]);
    }

    private function member(Stable $stable, int|string $id): User
    {
        return StableTeam::members($stable)->where('users.id', $id)->firstOrFail();
    }

    private function me(Request $request): User
    {
        /** @var User $user */
        $user = $request->user('owner_api');

        return $user;
    }
}
