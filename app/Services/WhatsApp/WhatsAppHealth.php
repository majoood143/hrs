<?php

namespace App\Services\WhatsApp;

use App\Enums\WhatsAppState;
use App\Models\NotificationLog;
use App\Support\WhatsAppSettings;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;
use WallaceMartinss\FilamentEvolution\Models\WhatsappInstance;

/**
 * Is WhatsApp (the Evolution API) working? Asks Evolution and looks at the last sends, since a stuck
 * session can still call itself open. The result stays in the cache: whatsapp:check renews it every
 * 5 minutes, admin → Maintenance and the sign-in codes only read it.
 *
 * Never writes WhatsappInstance.status: closing the only open instance there would leave
 * WhatsAppNotifier without one.
 */
final class WhatsAppHealth
{
    public const CACHE_KEY = 'whatsapp.health';

    /** An older result says nothing any more (the scheduler may have stopped). */
    public const FRESH_MINUTES = 15;

    /** After failed sends, how long the codes skip WhatsApp before one tries it again. */
    public const RETRY_MINUTES = 10;

    /** Failed sends must be at least this far apart to be worth an alert. */
    public const OUTAGE_MINUTES = 5;

    /**
     * @param  bool  $counts  whether a fault counts towards the alert: the scheduled check only
     * @return array{state: string, checked_at: string, instance: ?string, version: ?string, bad_checks: int, alerted: bool}
     */
    public function check(bool $counts = false): array
    {
        $instance = null;
        $version = null;
        $alertable = true;

        if (! $this->inUse()) {
            $state = WhatsAppState::Off;
        } elseif (($instance = $this->instance()) === null) {
            $state = WhatsAppState::NoInstance;
        } else {
            $state = $this->session($instance);

            if ($state === WhatsAppState::Ok || $state === WhatsAppState::Disconnected) {
                $version = $this->version();
            }

            if ($state === WhatsAppState::Ok && app(WhatsAppNotifier::class)->instance() === null) {
                // the session works, but the notifier finds no instance to send from (saved as closed, none chosen)
                $state = WhatsAppState::NoInstance;
            }

            if ($state === WhatsAppState::Ok && ($failed = $this->failedSends())->isNotEmpty()) {
                $state = WhatsAppState::SendingFails;
                // one short interruption can fail several sends at once: shown on the card, not alerted
                $alertable = $failed->last()->diffInMinutes($failed->first()) >= self::OUTAGE_MINUTES;
            }
        }

        $previous = $this->last();
        $badChecks = $previous['bad_checks'] ?? 0;

        $result = [
            'state' => $state->value,
            'checked_at' => now()->toIso8601String(),
            'instance' => $instance?->name,
            'version' => $version,
            'bad_checks' => $counts ? ($state->isFault() && $alertable ? $badChecks + 1 : 0) : $badChecks,
            'alerted' => $previous['alerted'] ?? false,
        ];

        Cache::forever(self::CACHE_KEY, $result);

        return $result;
    }

    /** @return array{state: string, checked_at: string, instance: ?string, version: ?string, bad_checks: int, alerted: bool}|null */
    public function last(): ?array
    {
        $result = Cache::get(self::CACHE_KEY);

        return is_array($result) ? $result : null;
    }

    /** What the last check found, or null when it is too old to trust or there is none. */
    public function freshState(): ?WhatsAppState
    {
        $last = $this->last();

        return $last !== null && Carbon::parse($last['checked_at'])->gt(now()->subMinutes(self::FRESH_MINUTES))
            ? WhatsAppState::from($last['state'])
            : null;
    }

    /** Known to be down right now: the codes go straight by SMS instead of waiting for a timeout. */
    public function isDown(): bool
    {
        $state = $this->freshState();

        // from the log, not the saved result, so a send that failed or worked since then counts at once
        return $state === WhatsAppState::SendingFails
            ? (bool) $this->failedSends()->first()?->gt(now()->subMinutes(self::RETRY_MINUTES))
            : ($state?->isFault() ?? false);
    }

    public function markAlerted(bool $alerted): void
    {
        if (($last = $this->last()) !== null) {
            Cache::forever(self::CACHE_KEY, ['alerted' => $alerted] + $last);
        }
    }

    /** The instance messages go from, else the newest one (they may all be saved as closed). */
    public function instance(): ?WhatsappInstance
    {
        return ($this->isConfigured() ? app(WhatsAppNotifier::class)->instance() : null)
            ?? WhatsappInstance::query()->latest()->first();
    }

    /**
     * Reconnects the session. Not the plugin's restartInstance(): that sends PUT, and Evolution 2.3
     * only takes POST. Evolution answers 200 with `error: true` when it refuses.
     *
     * @return string|null what went wrong, null when it worked
     */
    public function restart(): ?string
    {
        if (! $this->isConfigured() || ($instance = $this->instance()) === null) {
            return WhatsAppState::NoInstance->label();
        }

        try {
            $response = $this->http(30)->post('instance/restart/'.rawurlencode($instance->name));
        } catch (Throwable $e) {
            return $e->getMessage();
        }

        if ($response->failed()) {
            return trim($response->json('error').' ('.$response->status().')');
        }

        return $response->json('error') ? (string) $response->json('message') : null;
    }

    private function inUse(): bool
    {
        return $this->isConfigured() && (WhatsAppSettings::enabled() || WhatsAppSettings::codesEnabled());
    }

    /** From the config, not EvolutionClient: that one cannot even be built without its .env settings. */
    public function isConfigured(): bool
    {
        return filled(config('filament-evolution.api.base_url')) && filled(config('filament-evolution.api.api_key'));
    }

    private function http(int $timeout = 5): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('filament-evolution.api.base_url'), '/'))
            ->withHeaders(['apikey' => (string) config('filament-evolution.api.api_key')])
            ->acceptJson()
            ->connectTimeout(5)
            ->timeout($timeout);
    }

    private function session(WhatsappInstance $instance): WhatsAppState
    {
        try {
            $response = $this->http()->get('instance/connectionState/'.rawurlencode($instance->name));
        } catch (Throwable) {
            return WhatsAppState::Unreachable;
        }

        return match (true) {
            in_array($response->status(), [401, 403], true) => WhatsAppState::BadKey,
            $response->status() === 404 => WhatsAppState::NoInstance,
            // a 200 that is not Evolution's answer: something else is on its port
            $response->failed(), ! is_array($response->json('instance')) => WhatsAppState::Unreachable,
            $response->json('instance.state') === 'open' => WhatsAppState::Ok,
            default => WhatsAppState::Disconnected,
        };
    }

    /** For display only: this page also asks WhatsApp for its version, so it can be slow when all is well. */
    private function version(): ?string
    {
        $version = rescue(fn () => $this->http()->get('/')->json('version'), null, false);

        return is_string($version) ? $version : null;
    }

    /**
     * When the last sends failed, newest first, if 2 or more did with no success after them (else empty).
     * Only Evolution's own faults count (`fault`, see WhatsAppNotifier), not a number it refuses.
     *
     * @return Collection<int, Carbon>
     */
    private function failedSends(): Collection
    {
        $whatsapp = fn () => NotificationLog::query()->where('channel', 'whatsapp');

        $times = $whatsapp()
            ->where('status', 'failed')
            ->where('id', '>', (int) $whatsapp()->where('status', 'sent')->max('id'))
            ->latest('id')
            ->limit(50)
            ->get(['id', 'response', 'created_at'])
            ->filter(fn (NotificationLog $log): bool => ($log->response['fault'] ?? false) === true)
            ->toBase()
            ->map(fn (NotificationLog $log): Carbon => $log->created_at)
            ->values();

        return $times->count() >= 2 ? $times : collect();
    }
}
