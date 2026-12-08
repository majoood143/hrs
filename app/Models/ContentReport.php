<?php

namespace App\Models;

use App\Filament\Resources\FarrierResource;
use App\Filament\Resources\HorseSalePostResource;
use App\Filament\Resources\JockeyResource;
use App\Filament\Resources\StableResource;
use App\Filament\Resources\ToolSalePostResource;
use App\Filament\Resources\TrainerResource;
use App\Filament\Resources\TransferPostResource;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;

/**
 * A visitor post reported from the app (`POST /api/v1/reports`), or a stable reported or corrected
 * from the app or its website page, handled in admin → Mobile app → Reports: the admin opens the
 * post or stable, hides or edits it, and marks the report resolved.
 */
class ContentReport extends Model
{
    public const STATUS_OPEN = 'open';

    public const STATUS_RESOLVED = 'resolved';

    public const REASONS = ['spam', 'fraud', 'offensive', 'wrong_info', 'other'];

    /** What the stables' form offers, a correction first. */
    public const STABLE_REASONS = ['wrong_info', 'fraud', 'offensive', 'other'];

    /** Section (the API's path) => [model, admin resource]. */
    public const SECTIONS = [
        'horses-for-sale' => [HorseSalePost::class, HorseSalePostResource::class],
        'tools-for-sale' => [ToolSalePost::class, ToolSalePostResource::class],
        'farriers' => [Farrier::class, FarrierResource::class],
        'transfer-board' => [TransferPost::class, TransferPostResource::class],
        'jockeys' => [Jockey::class, JockeyResource::class],
        'trainers' => [Trainer::class, TrainerResource::class],
        'stables' => [Stable::class, StableResource::class],
    ];

    protected $fillable = ['section', 'post_id', 'reason', 'details', 'phone', 'ip', 'install_id', 'status'];

    /**
     * Keep a report of a post visitors can see (404 otherwise).
     *
     * @param  array{reason: string, details?: ?string, phone?: ?string}  $data
     */
    public static function submit(Request $request, string $section, int $id, array $data): void
    {
        $model = self::SECTIONS[$section][0];
        ($section === 'stables' ? Stable::active() : $model::visible())->whereKey($id)->firstOrFail();

        // once per app install (one carrier address is many phones), per address only without one
        $install = AppEvent::installId($request);
        $same = ['section' => $section, 'post_id' => $id, 'status' => self::STATUS_OPEN]
            + ($install !== null ? ['install_id' => $install] : ['ip' => $request->ip(), 'install_id' => null]);
        $report = ['reason' => $data['reason'], 'details' => $data['details'] ?? null];

        // a second, different correction of a stable is news: only the same text again adds nothing
        if ($section === 'stables') {
            $same += $report;
        }

        self::query()->firstOrCreate($same, $report + ['phone' => PhoneNumber::toAscii($data['phone'] ?? null), 'ip' => $request->ip()]);
    }

    /** The reported stable; only for the `stables` section. */
    public function stable(): BelongsTo
    {
        return $this->belongsTo(Stable::class, 'post_id');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_OPEN);
    }

    /** The post's page in the admin, null when its section is unknown or the stable is gone. */
    public function adminUrl(): ?string
    {
        // stables are opened by slug, not id
        if ($this->section === 'stables') {
            return $this->stable ? StableResource::getUrl('view', ['record' => $this->stable]) : null;
        }

        $resource = self::SECTIONS[$this->section][1] ?? null;

        return $resource ? $resource::getUrl('view', ['record' => $this->post_id]) : null;
    }
}
