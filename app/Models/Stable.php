<?php

namespace App\Models;

use App\Enums\FeeType;
use App\Enums\StableApprovalStatus;
use App\Models\Concerns\FiltersDirectoryPlaces;
use App\Models\Concerns\HasCoordinates;
use App\Models\Concerns\HasRichDescription;
use App\Models\Concerns\LogsStableActivity;
use App\Models\Concerns\RefusesDeleteWhileReferenced;
use App\Support\PhoneNumber;
use App\Support\StableBookingSettings;
use Filament\Models\Contracts\HasAvatar;
use Filament\Models\Contracts\HasName;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * A stable in the directory. Admins can create one directly (it starts approved); an owner who
 * registers one from the /stable panel runs it there, and it waits for an admin to approve it and
 * set its commission before it shows on the site. It is the tenant of the stable owner panel.
 *
 * approval_status, the commission and booking_settings are deliberately not fillable: they change
 * only through StableApproval (admins) and the owner's settings page.
 */
class Stable extends Model implements HasAvatar, HasName
{
    use FiltersDirectoryPlaces;
    use HasCoordinates;
    use HasRichDescription;
    use LogsStableActivity;
    use RefusesDeleteWhileReferenced;

    /**
     * Money and customers' records: deleting the stable would cascade them away (bookings,
     * payouts, packages) and leave its paid orders pointing at nothing. Suspend it instead.
     */
    public const DELETE_REFERENCES = [
        'service_orders' => 'stable_id',
        'stable_bookings' => 'stable_id',
        'stable_settlements' => 'stable_id',
        'stable_package_purchases' => 'stable_id',
    ];

    /** Network => column: the website and social accounts shown on the stable's page when filled. */
    public const SOCIAL = [
        'website' => 'website_url',
        'instagram' => 'instagram_url',
        'x' => 'x_url',
        'facebook' => 'facebook_url',
        'tiktok' => 'tiktok_url',
        'youtube' => 'youtube_url',
    ];

    public const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    protected $fillable = [
        'en_name',
        'ar_name',
        'slug',
        'country_id',
        'region_id',
        'city_id',
        'en_address',
        'ar_address',
        'map_link',
        'website_url',
        'instagram_url',
        'x_url',
        'facebook_url',
        'tiktok_url',
        'youtube_url',
        'en_description',
        'ar_description',
        'logo',
        'cover_photo',
        'gallery',
        'opening_hours',
        'is_active',
        'phone',
        'email',
    ];

    protected $casts = [
        'gallery' => 'array',
        'opening_hours' => 'array',
        'is_active' => 'boolean',
        'approval_status' => StableApprovalStatus::class,
        'approved_at' => 'datetime',
        'commission_type' => FeeType::class,
        'commission_value' => 'decimal:3',
        'vat_registered' => 'boolean',
        'booking_settings' => 'array',
        'pos_enabled' => 'boolean',
        'extras_enabled' => 'boolean',
        'sales_report' => 'array',
    ];

    protected $attributes = [
        'approval_status' => 'approved',
    ];

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function services(): BelongsToMany
    {
        return $this->belongsToMany(StableService::class, 'stable_stable_service');
    }

    /** The users who run this stable (role "owner" or "staff" on the pivot). */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'stable_user')->withPivot('role')->withTimestamps();
    }

    public function owners(): BelongsToMany
    {
        return $this->members()->wherePivot('role', 'owner');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function offerings(): HasMany
    {
        return $this->hasMany(StableOffering::class);
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(StableSchedule::class);
    }

    public function closures(): HasMany
    {
        return $this->hasMany(StableClosure::class);
    }

    public function slots(): HasMany
    {
        return $this->hasMany(BookingSlot::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(StableBooking::class);
    }

    public function trainers(): HasMany
    {
        return $this->hasMany(StableTrainer::class);
    }

    public function horses(): HasMany
    {
        return $this->hasMany(StableHorse::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function packages(): HasMany
    {
        return $this->hasMany(StablePackage::class);
    }

    public function extras(): HasMany
    {
        return $this->hasMany(StableExtra::class);
    }

    public function packagePurchases(): HasMany
    {
        return $this->hasMany(StablePackagePurchase::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(StableReview::class);
    }

    /** @return array{average: ?float, count: int} over the visible reviews */
    public function rating(): array
    {
        $row = $this->reviews()->visible()->selectRaw('avg(rating) as average, count(*) as total')->first();

        return [
            'average' => $row && $row->total ? round((float) $row->average, 1) : null,
            'count' => (int) ($row->total ?? 0),
        ];
    }

    public function settlements(): HasMany
    {
        return $this->hasMany(StableSettlement::class);
    }

    public function paymentAccounts(): HasMany
    {
        return $this->hasMany(StablePaymentAccount::class);
    }

    /**
     * The account online payments go to: the stable's own, when it chose to take payments itself
     * and an admin approved the keys of the gateway it chose; else null (our merchant account).
     */
    public function activePaymentAccount(): ?StablePaymentAccount
    {
        $settings = $this->bookingSettings();

        if ($settings->paymentMode() !== 'own' || ! $settings->paymentGateway()) {
            return null;
        }

        $account = $this->paymentAccounts()->where('gateway', $settings->paymentGateway())->first();

        return $account?->isApproved() && $account->isComplete() ? $account : null;
    }

    /** Where to email the stable about its bookings: its alert address, its own, or its owners'. */
    public function alertEmails(): array
    {
        $email = $this->bookingSettings()->alertEmail() ?? (filter_var($this->email, FILTER_VALIDATE_EMAIL) ? $this->email : null);

        return $email ? [$email] : $this->owners()->pluck('email')->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))->values()->all();
    }

    /** The number SMS and WhatsApp alerts go to: its alert number, its own, or its first owner's. */
    public function alertPhone(): ?string
    {
        return $this->bookingSettings()->alertPhone()
            ?? PhoneNumber::normalize($this->phone)
            ?? PhoneNumber::normalize($this->owners()->value('phone'));
    }

    /** The language messages to the stable go out in: its first owner's. */
    public function ownerLocale(): string
    {
        return (string) ($this->owners()->value('locale') ?: config('languages.default', 'en'));
    }

    /** Shown on the site: switched on by the stable and approved by the admins. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->where('approval_status', StableApprovalStatus::Approved->value);
    }

    public function scopePendingApproval(Builder $query): Builder
    {
        return $query->where('approval_status', StableApprovalStatus::Pending->value);
    }

    public function isApproved(): bool
    {
        return $this->approval_status === StableApprovalStatus::Approved;
    }

    public function hasCommission(): bool
    {
        return $this->commission_type !== null && $this->commission_value !== null;
    }

    /** Whether customers can book it: shown on the site and with a commission agreed. */
    public function acceptsBookings(): bool
    {
        return $this->is_active && $this->isApproved() && $this->hasCommission();
    }

    public function bookingSettings(): StableBookingSettings
    {
        return StableBookingSettings::from($this->booking_settings);
    }

    public function getFormattedCommissionAttribute(): ?string
    {
        if (! $this->hasCommission()) {
            return null;
        }

        return $this->commission_type === FeeType::Percentage
            ? rtrim(rtrim(number_format((float) $this->commission_value, 3), '0'), '.').'%'
            : SiteSetting::formatCurrency((float) $this->commission_value);
    }

    public function getFilamentName(): string
    {
        return (string) $this->name;
    }

    public function getFilamentAvatarUrl(): ?string
    {
        return $this->logo ? $this->profile_photo_url : $this->cover_photo_url;
    }

    public function getNameAttribute(): string
    {
        return app()->getLocale() === 'ar' ? $this->ar_name : $this->en_name;
    }

    /** @return array<string, string> network => url, only the filled ones */
    public function socialLinks(): array
    {
        return array_filter(array_map(fn (string $column) => $this->getAttribute($column), self::SOCIAL));
    }

    /** Falls back to the English address while the Arabic one is empty. */
    public function getAddressAttribute(): ?string
    {
        return app()->getLocale() === 'ar' ? ($this->ar_address ?: $this->en_address) : $this->en_address;
    }

    public function getDescriptionAttribute(): ?string
    {
        return app()->getLocale() === 'ar' ? $this->ar_description : $this->en_description;
    }

    /** The uploaded profile picture, else the app's logo (General Settings, then the bundled copy), so the circle is never empty. */
    public function getProfilePhotoUrlAttribute(): string
    {
        return $this->logo ? Storage::disk('public')->url($this->logo) : (SiteSetting::appLogoUrl() ?? asset('images/app-logo.jpg'));
    }

    public function getCoverPhotoUrlAttribute(): ?string
    {
        return $this->cover_photo ? Storage::disk('public')->url($this->cover_photo) : null;
    }

    public function getGalleryUrlsAttribute(): array
    {
        return collect($this->gallery ?? [])
            ->map(fn (string $path) => Storage::disk('public')->url($path))
            ->all();
    }

    /** @return list<string> */
    protected function stableActivityAttributes(): array
    {
        return ['en_name', 'ar_name', 'slug', 'country_id', 'region_id', 'city_id', 'en_address', 'ar_address', 'map_link', 'website_url', 'instagram_url', 'x_url', 'facebook_url', 'tiktok_url', 'youtube_url', 'en_description', 'ar_description', 'logo', 'cover_photo', 'gallery', 'opening_hours', 'is_active', 'phone', 'email', 'approval_status', 'commission_type', 'commission_value', 'vat_registered', 'vat_number', 'booking_settings', 'pos_enabled', 'extras_enabled', 'sales_report', 'rejection_reason'];
    }
}
