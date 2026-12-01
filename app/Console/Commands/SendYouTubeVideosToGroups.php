<?php

namespace App\Console\Commands;

use App\Services\YouTube\GroupVideoSender;
use Illuminate\Console\Command;

/** New channel videos an admin published since the last run → the WhatsApp groups (GroupVideoSender). */
class SendYouTubeVideosToGroups extends Command
{
    protected $signature = 'youtube:send-to-groups';

    protected $description = 'Send the WhatsApp groups the new YouTube channel videos now showing on the website';

    public function handle(GroupVideoSender $sender): int
    {
        $this->info($sender->send().' videos sent to the groups');

        return self::SUCCESS;
    }
}
