<?php

namespace App\Enums;

/**
 * A person's place in a stable's team (`stable_user.role`). Every member sees the bookings, marks
 * attended / no-show and checks tickets in; the rest is what their role allows. Only owners see
 * money (the stable's share, commission, balance, statements, insights, expenses) and manage the
 * team and the stable's settings. Unknown values count as staff (least access).
 */
enum StableRole: string
{
    case Owner = 'owner';
    case Manager = 'manager';
    case Staff = 'staff';

    /** cancel a booking (a paid one becomes a refund due) */
    public const CANCEL = 'cancel';

    /** close / reopen times and days */
    public const SCHEDULE = 'schedule';

    /** services, weekly schedules, prices, packages, extras, trainers, horses, review replies */
    public const SETUP = 'setup';

    /** sell at the desk and see the desk's sales */
    public const POS = 'pos';

    /** refund a desk sale */
    public const REFUND = 'refund';

    /** income, statements, insights, expenses, the share and commission of each booking */
    public const MONEY = 'money';

    /** the stable's profile, booking settings (payments, gateway accounts), change log and team */
    public const SETTINGS = 'settings';

    public const ALL = [self::CANCEL, self::SCHEDULE, self::SETUP, self::POS, self::REFUND, self::MONEY, self::SETTINGS];

    /** @return list<string> */
    public function permissions(): array
    {
        return match ($this) {
            self::Owner => self::ALL,
            self::Manager => [self::CANCEL, self::SCHEDULE, self::SETUP, self::POS],
            self::Staff => [],
        };
    }

    public function may(string $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    public static function fromPivot(?string $value): self
    {
        return self::tryFrom((string) $value) ?? self::Staff;
    }

    public function label(): string
    {
        return __('stable_panel.team.roles.'.$this->value);
    }

    public function description(): string
    {
        return __('stable_panel.team.role_hints.'.$this->value);
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case) => [$case->value => $case->label()])->all();
    }
}
