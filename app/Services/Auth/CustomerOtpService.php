<?php

namespace App\Services\Auth;

use App\Models\Customer;
use App\Models\CustomerOtp;
use App\Models\ServiceOrder;
use App\Models\SiteSetting;
use App\Services\Sms\SmsManager;
use App\Services\WhatsApp\BilingualMessage;
use App\Services\WhatsApp\WhatsAppHealth;
use App\Services\WhatsApp\WhatsAppNotifier;
use App\Support\MobileApp\MobilePosting;
use App\Support\PhoneNumber;
use App\Support\WhatsAppSettings;

/**
 * Phone + SMS code sign-in for customers, and the same codes for other phone checks (posting from
 * the mobile app). A code goes by SMS, or by WhatsApp first when asked for (CHANNEL_WHATSAPP) and
 * allowed (WhatsAppSettings::codesEnabled()), falling back to SMS when WhatsApp cannot send it.
 *
 * A code is six digits, lives five minutes, allows five wrong tries and works once. Only a keyed
 * hash of it is stored. Asking for codes is limited per phone (one a minute, five an hour) and per
 * address (200 an hour: mobile carriers put many phones behind one address; the per-phone limits
 * are what stop one number being flooded), counted from the database so it holds whatever the cache driver is.
 */
class CustomerOtpService
{
    public const TTL_MINUTES = 5;

    public const MAX_ATTEMPTS = 5;

    public const RESEND_SECONDS = 60;

    public const MAX_PER_PHONE_PER_HOUR = 5;

    public const MAX_PER_IP_PER_HOUR = 200;

    public const VERIFIED = 'verified';

    public const WRONG = 'wrong';

    public const EXPIRED = 'expired';

    public const CHANNEL_SMS = 'sms';

    public const CHANNEL_WHATSAPP = 'whatsapp';

    /** What the code is for: the text says "sign-in code" or "verification code". */
    public const PURPOSE_SIGN_IN = 'sign_in';

    public const PURPOSE_VERIFY = 'verify';

    public function __construct(private readonly SmsManager $sms) {}

    /**
     * Whether a code asked for on WhatsApp can go that way right now (else it goes by SMS). Any
     * WhatsApp trouble (no Evolution set up, plugin tables missing, known to be down) only means "use SMS".
     */
    public function whatsappAvailable(): bool
    {
        return WhatsAppSettings::codesEnabled()
            && (bool) rescue(fn () => ($notifier = $this->whatsapp()) && $notifier->isConfigured() && $notifier->instance() !== null
                // without SMS, a slow try on WhatsApp beats no code at all
                && ! ($this->sms->canSend() && app(WhatsAppHealth::class)->isDown()), false, false);
    }

    /**
     * Built only when needed: the Evolution client cannot even be constructed without its .env
     * settings, and SMS sign-in must keep working on a server that has none.
     */
    private function whatsapp(): ?WhatsAppNotifier
    {
        return rescue(fn () => app(WhatsAppNotifier::class), null, false);
    }

    /** The phone in the one spelling we store, or null when it cannot be a real number. */
    public function normalize(?string $raw): ?string
    {
        $phone = PhoneNumber::normalize($raw);

        return $phone !== null && strlen($phone) >= 10 && strlen($phone) <= 15 ? $phone : null;
    }

    public function request(?string $rawPhone, ?string $ip = null, string $channel = self::CHANNEL_SMS, string $purpose = self::PURPOSE_SIGN_IN): OtpRequestResult
    {
        $phone = $this->normalize($rawPhone);

        if ($phone === null) {
            return new OtpRequestResult(OtpRequestResult::INVALID_PHONE);
        }

        // The app-review login (admin → Mobile app → Posting): its fixed code, nothing sent.
        if (($reviewerCode = MobilePosting::reviewerCode($phone)) !== null) {
            // its code is fixed: the same waits as any phone, so it cannot be guessed by asking again and again
            if (($wait = $this->throttleSeconds($phone, $ip)) > 0) {
                return new OtpRequestResult(OtpRequestResult::THROTTLED, $wait);
            }

            CustomerOtp::query()->where('phone', $phone)->whereNull('consumed_at')->update(['consumed_at' => now()]);
            CustomerOtp::create(['phone' => $phone, 'code_hash' => $this->hash($phone, $reviewerCode), 'expires_at' => now()->addMinutes(self::TTL_MINUTES), 'ip' => $ip]);

            return new OtpRequestResult(OtpRequestResult::SENT, self::RESEND_SECONDS, null, self::CHANNEL_SMS);
        }

        $tryWhatsApp = $channel === self::CHANNEL_WHATSAPP && $this->whatsappAvailable();

        if (! $tryWhatsApp && ! $this->sms->canSend()) {
            return new OtpRequestResult(OtpRequestResult::UNAVAILABLE);
        }

        if (($wait = $this->throttleSeconds($phone, $ip)) > 0) {
            return new OtpRequestResult(OtpRequestResult::THROTTLED, $wait);
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        // a newer code replaces any earlier one still waiting
        CustomerOtp::query()->where('phone', $phone)->whereNull('consumed_at')->update(['consumed_at' => now()]);

        CustomerOtp::create([
            'phone' => $phone,
            'code_hash' => $this->hash($phone, $code),
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
            'ip' => $ip,
        ]);

        $text = fn () => __($purpose === self::PURPOSE_VERIFY ? 'account.otp_verify_sms' : 'account.otp_sms', [
            'code' => $code,
            'minutes' => self::TTL_MINUTES,
            'site' => SiteSetting::siteName(),
        ]);

        // WhatsApp messages are always English then Arabic (BilingualMessage); SMS is in the visitor's language.
        if ($tryWhatsApp && $this->whatsapp()?->send($phone, BilingualMessage::make(fn () => $text()), 'otp', sensitive: true)->status === 'sent') {
            return new OtpRequestResult(OtpRequestResult::SENT, self::RESEND_SECONDS, null, self::CHANNEL_WHATSAPP);
        }

        $result = $this->sms->canSend()
            ? $this->sms->send($phone, $text(), 'otp', sensitive: true)
            : null;

        if (! $result?->ok) {
            // the customer cannot use a code they never got
            CustomerOtp::query()->where('phone', $phone)->whereNull('consumed_at')->update(['consumed_at' => now()]);

            return new OtpRequestResult(OtpRequestResult::UNAVAILABLE);
        }

        return new OtpRequestResult(OtpRequestResult::SENT, self::RESEND_SECONDS, $this->sms->isDemo() ? $code : null, self::CHANNEL_SMS);
    }

    /**
     * Check a code. On success the code is used up and the customer (created on first sign-in) is
     * returned in the result's second element.
     *
     * @return array{0: string, 1: ?Customer} [VERIFIED|WRONG|EXPIRED, customer]
     */
    public function verify(?string $rawPhone, ?string $rawCode): array
    {
        $status = $this->check($rawPhone, $rawCode);

        return [$status, $status === self::VERIFIED ? $this->customerFor((string) $this->normalize($rawPhone)) : null];
    }

    /**
     * Check a code and use it up when it is right, without signing anyone in: for other phone
     * checks (a stable owner's sign-up and sign-in use the same codes and limits).
     *
     * @return string VERIFIED|WRONG|EXPIRED
     */
    public function check(?string $rawPhone, ?string $rawCode): string
    {
        $phone = $this->normalize($rawPhone);
        $code = preg_replace('/\D+/', '', (string) $rawCode);

        if ($phone === null || $code === '') {
            return self::WRONG;
        }

        $otp = CustomerOtp::query()
            ->where('phone', $phone)
            ->whereNull('consumed_at')
            ->latest('id')
            ->first();

        if (! $otp || $otp->expires_at->isPast()) {
            return self::EXPIRED;
        }

        // Count the try before looking at it, so a guess is spent even if the request dies. One
        // conditional UPDATE, so guesses sent all at once cannot get past the limit together.
        $counted = CustomerOtp::query()
            ->whereKey($otp->getKey())
            ->whereNull('consumed_at')
            ->where('attempts', '<', self::MAX_ATTEMPTS)
            ->increment('attempts');

        if ($counted === 0) {
            return self::EXPIRED;
        }

        if (! hash_equals($otp->code_hash, $this->hash($phone, $code))) {
            return self::WRONG;
        }

        // and a right code works once, even when sent twice at the same moment
        $used = CustomerOtp::query()->whereKey($otp->getKey())->whereNull('consumed_at')->update(['consumed_at' => now()]);

        return $used === 1 ? self::VERIFIED : self::EXPIRED;
    }

    /**
     * The customer for a verified phone, created on their first sign-in, with every order placed
     * from that number (as a guest) now theirs.
     */
    public function customerFor(string $phone): Customer
    {
        $customer = Customer::firstOrCreate(['phone' => $phone], ['locale' => app()->getLocale()]);

        $orders = ServiceOrder::query()->where('customer_phone', $phone)->whereNull('customer_id');
        $latest = ServiceOrder::query()->where('customer_phone', $phone)->latest('id')->first();

        $customer->forceFill([
            'phone_verified_at' => $customer->phone_verified_at ?? now(),
            'name' => $customer->name ?: $latest?->customer_name,
            'email' => $customer->email ?: $latest?->customer_email,
            'last_login_at' => now(),
        ])->save();

        $orders->update(['customer_id' => $customer->getKey()]);

        return $customer;
    }

    /** Seconds until another code may be asked for, 0 when one may be asked for now. */
    private function throttleSeconds(string $phone, ?string $ip): int
    {
        $last = CustomerOtp::query()->where('phone', $phone)->latest('id')->first();

        if ($last && $last->created_at->gt(now()->subSeconds(self::RESEND_SECONDS))) {
            return max(1, self::RESEND_SECONDS - (int) $last->created_at->diffInSeconds(now(), true));
        }

        $hour = now()->subHour();
        $perPhone = CustomerOtp::query()->where('phone', $phone)->where('created_at', '>=', $hour)->count();
        $perIp = $ip ? CustomerOtp::query()->where('ip', $ip)->where('created_at', '>=', $hour)->count() : 0;

        if ($perPhone >= self::MAX_PER_PHONE_PER_HOUR || $perIp >= self::MAX_PER_IP_PER_HOUR) {
            $oldest = CustomerOtp::query()->where('phone', $phone)->where('created_at', '>=', $hour)->oldest('id')->first();

            return $oldest ? max(60, 3600 - (int) $oldest->created_at->diffInSeconds(now(), true)) : 3600;
        }

        return 0;
    }

    private function hash(string $phone, string $code): string
    {
        return hash_hmac('sha256', $code, config('app.key').'|'.$phone);
    }
}
