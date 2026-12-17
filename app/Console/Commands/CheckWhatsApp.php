<?php

namespace App\Console\Commands;

use App\Enums\WhatsAppState;
use App\Services\WhatsApp\WhatsAppHealth;
use App\Services\WhatsApp\WhatsAppHealthAlert;
use Illuminate\Console\Command;

/** Alerts after two bad checks in a row (one may be a restart), once per fault, then once when it works again. */
class CheckWhatsApp extends Command
{
    protected $signature = 'whatsapp:check';

    protected $description = 'Check that WhatsApp (the Evolution API) works, and tell the super admins when it stops or recovers';

    public function handle(WhatsAppHealth $health, WhatsAppHealthAlert $alert): int
    {
        $result = $health->check(counts: true);
        $state = WhatsAppState::from($result['state']);

        if ($state->isFault() && $result['bad_checks'] >= 2 && ! $result['alerted']) {
            $alert->send($state);
            $health->markAlerted(true);
        } elseif (! $state->isFault() && $result['alerted']) {
            if ($state === WhatsAppState::Ok) {
                $alert->send($state);
            }
            $health->markAlerted(false);
        }

        $this->line($state->value);

        return self::SUCCESS;
    }
}
