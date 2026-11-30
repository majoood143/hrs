<?php

namespace App\Http\Resources\V1\Owner;

use App\Enums\StableRole;
use App\Http\Resources\V1\OptionResource;
use App\Models\Stable;
use App\Support\StablePos;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One of the member's stables (any role in its team): where it stands with the admins and whether customers can book it.
 *
 * @property-read Stable $resource
 */
class OwnerStableResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $stable = $this->resource;
        $approval = $stable->approval_status;
        $role = StableRole::fromPivot($stable->pivot?->role);

        return [
            'id' => (int) $stable->id,
            'slug' => (string) $stable->slug,
            'name' => (string) $stable->name,
            /** @var string|null */
            'cover_photo_url' => $stable->cover_photo_url,
            /** pending | approved | rejected | suspended */
            'approval' => OptionResource::of($approval->value, $approval->label()),
            /** success | warning | danger */
            'approval_tone' => $approval->color(),
            /** Shown on the site, approved and with a commission agreed: customers can book it. */
            'accepts_bookings' => $stable->acceptsBookings(),
            /** Its desk (POS) is open: the app shows "New sale" and the desk's sales. */
            'pos' => StablePos::openFor($stable),
            /** Their place in its team: `owner`, `manager` or `staff`. */
            'role' => $role->value,
            'role_label' => $role->label(),
            /**
             * What their role may do beyond the bookings (which every member sees, marks and checks in):
             * cancel, schedule, setup, pos, refund, money, settings. The app hides the rest; the server refuses it.
             *
             * @var list<string>
             */
            'permissions' => $role->permissions(),
            /** The website's /stable panel for it (services, schedules, prices, statements…). */
            'panel_url' => url('/stable/'.$stable->slug),
            /** Its public page, once it is shown on the site. @var string|null */
            'page_url' => $stable->is_active && $stable->isApproved() ? route('stables.show', $stable->slug) : null,
        ];
    }
}
