<?php

namespace App\Mail;

use App\Models\MobileAnnouncement;
use App\Models\PushCampaign;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** A notification campaign by email (App\Jobs\SendCampaignMessage), in the customer's language. */
class CampaignMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(public PushCampaign $campaign, string $locale)
    {
        $this->locale($locale);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: (string) $this->campaign->localized('title'));
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.campaigns.message', with: [
            'url' => $this->campaign->action_type === MobileAnnouncement::ACTION_URL ? $this->campaign->action_url : null,
        ]);
    }
}
