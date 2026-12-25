<?php

use App\Models\AppEvent;
use App\Models\CustomerOtp;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('transfer-posts:expire')->dailyAt('00:05');
Schedule::command('horse-sale-posts:expire')->dailyAt('00:10');

// Stable bookings: weekly schedules become dated slots up to each stable's booking window.
Schedule::command('stables:generate-slots')->dailyAt('00:20')->withoutOverlapping();
Schedule::command('stables:send-reminders')->hourly()->withoutOverlapping();
Schedule::command('stables:send-sales-reports')->hourly()->withoutOverlapping();
// sessions nobody marked within the attendance window count as attended (pay-at-the-stable ones are billed)
Schedule::command('stables:close-attendance')->dailyAt('00:40')->withoutOverlapping();

// Push campaigns set to go out at a time (admin → Mobile app → Notifications).
Schedule::command('push:send-due')->everyMinute()->withoutOverlapping();
// Expo's receipts: phones the app was removed from (counted in the admin, never pushed to again).
Schedule::command('push:check-receipts')->everyFiveMinutes()->withoutOverlapping();

// Auction lots whose time is up become sold / unsold (a bid can never land after a lot's ends_at).
Schedule::command('auctions:close-due')->everyMinute()->withoutOverlapping();
// watchers of a lot closing within 15 minutes get one SMS
Schedule::command('auctions:remind-ending')->everyMinute()->withoutOverlapping();
// winners' invoices: a reminder a day before they are due, then the overdue flag
Schedule::command('auctions:invoices')->hourly()->withoutOverlapping();

// Unpaid service orders are cancelled after config('payments.pending_ttl_minutes'); a Thawani
// session can still be paid for 24 hours afterwards, so recently cancelled ones are re-checked.
Schedule::command('orders:expire-pending')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('orders:recover-late-payments')->everyFiveMinutes()->withoutOverlapping();

// One-time codes are only needed for minutes; keep a day of them for the rate limits, then drop them.
Schedule::command('model:prune', ['--model' => [CustomerOtp::class, AppEvent::class]])->daily();
// app sign-in tokens (customers 180 days, stable owners 90) that have expired
Schedule::command('sanctum:prune-expired', ['--hours' => 24])->daily();

// The handicap ratings list is cached for racing.handicap_ttl (1 hour by default) and can take
// up to racing.handicap_timeout (45s) to fetch cold; warming it well inside that window means
// a visitor essentially never hits a cold cache (RacingClient::handicap() still holds a lock
// around a cold fetch as a safety net, e.g. right after a deploy).
Schedule::command('racing:warm')->everyThirtyMinutes()->withoutOverlapping();

// Profiles' upcoming races come from the race cards of the next race days (~1 s a card, so never
// fetched while a visitor waits); kept fresh enough that a run moves to the results soon after it.
Schedule::command('racing:warm', ['--declared'])->everyTenMinutes()->withoutOverlapping();

// Race prediction forms still open follow the race card (declarations, scratched horses) until they close.
Schedule::command('forms:reload-race-runners')->hourly()->withoutOverlapping();

// The official results of the races in prediction forms, each saved once: they rank the entries.
Schedule::command('forms:race-results')->everyTenMinutes()->withoutOverlapping();

// Race results to the admins by WhatsApp (admin → Race results), each race once it is published.
Schedule::command('racing:result-alerts')->everyTenMinutes()->withoutOverlapping();

// Watched YouTube channels (admin → YouTube channels): new videos → the inbox + a WhatsApp alert.
// Channels live on the app's Home are asked through the API each time (3 quota units, ~860 a day per channel
// of the free 10,000), the others every 15 minutes: their feeds are that old anyway.
// One job, so two checks never take the same channel; its lock ends after 10 minutes (see whatsapp:check).
Schedule::command('youtube:check --due')->everyFiveMinutes()->withoutOverlapping(10);
// …and to the WhatsApp groups once an admin publishes them on the website (each video once).
Schedule::command('youtube:send-to-groups')->everyFiveMinutes()->withoutOverlapping();

// Is WhatsApp working? Tells the super admins when it stops (admin → Maintenance shows the result).
// The lock ends after 10 minutes: left by a reboot, the default one would stop the checks for a day.
Schedule::command('whatsapp:check')->everyFiveMinutes()->withoutOverlapping(10);

// WhatsApp (Evolution API plugin): drop old webhook events and message history
// (config/filament-evolution.php → cleanup; the admin alerts' own log is notification_logs).
Schedule::command('evolution:cleanup')->dailyAt('03:30');

// Game races nobody finished (admin → Games → Races shows them as abandoned).
Schedule::command('games:expire-attempts')->everyTenMinutes()->withoutOverlapping();
