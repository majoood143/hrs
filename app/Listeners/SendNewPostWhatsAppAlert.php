<?php

namespace App\Listeners;

use App\Events\PublicPostSubmitted;
use App\Services\WhatsApp\NewPostAlert;

/**
 * The WhatsApp alert for a visitor's new post (what admins add or approve: Jobs\AnnounceLiveContent).
 * Auto-discovered (app/Listeners): never register it with Event::listen.
 */
class SendNewPostWhatsAppAlert
{
    public function handle(PublicPostSubmitted $event): void
    {
        NewPostAlert::send($event->post);
    }
}
