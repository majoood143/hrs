<?php

namespace App\Mail;

use App\Enums\WhatsAppState;
use App\Filament\Pages\Maintenance;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To the super admins: WhatsApp stopped working, or works again (Ok). Never queued: see WhatsAppHealthAlert. */
class WhatsAppHealthMail extends Mailable
{
    public function __construct(public WhatsAppState $state) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('admin_whatsapp.health.alert.'.($this->state->isFault() ? 'down_title' : 'up_title')));
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.whatsapp-health', with: [
            'state' => $this->state,
            'url' => Maintenance::getUrl(panel: 'admin'),
        ]);
    }
}
