# WhatsApp (Evolution API) status on the Maintenance page

Date: 2026-12-16. Status: approved and built 2026-12-16.

## Why

On 2026-12-16 every WhatsApp message from production failed: Evolution was set to use Redis and no Redis was running. Messages timed out after 30 seconds, then failed with a 500. The admin showed nothing wrong; the fault was found from the error of a failed message, and the cause only by reading logs on the server.

## Goals

- An admin sees on one page whether WhatsApp works, and what to do when it does not.
- Super admins hear about a fault within about 10 minutes, without using WhatsApp to tell them.
- Customers asking for a code do not wait for a WhatsApp that is known to be down.

## Not included

- Restarting Docker, Evolution or Redis from the admin: the website would need near-root access to the server.
- Resending failed messages automatically: a message that timed out may have arrived.
- Knowing that the whole server is down: that needs a monitor outside it.
- Other checks on the existing Health page, which has no scheduled run today.

## Approaches

| Approach | For | Against |
|---|---|---|
| **Card on the Maintenance page (chosen)** | Status and actions together | A little more to build |
| Check on the existing Health page | Least work | Shows results only, no buttons |
| Outside monitor (Uptime Kuma) | Works when the server is down | Cannot see failed messages |

## How it works today

- `WhatsAppNotifier` is the only sender. Each attempt is a `notification_logs` row (`channel = whatsapp`).
- `WhatsappInstance.status` changes only by webhook or a manual refresh, so it can be out of date.
- `CustomerOtpService` tries WhatsApp first when the customer asks for it, then SMS. A hanging Evolution delays the SMS by the client's 30-second timeout.

## Design

### 1. The check

`App\Services\WhatsApp\WhatsAppHealth`, run by a new command `whatsapp:check` every 5 minutes (`withoutOverlapping`) and by "Check now".

It calls `GET /instance/connectionState/{name}` with a 5-second timeout, then reads the recent rows of `notification_logs`. The first matching line is the result:

| Result | When | What the card tells the admin |
|---|---|---|
| `off` | Evolution is not set up, or both the admin alerts and WhatsApp codes are switched off | Nothing to do |
| `no_instance` | No instance in the admin, Evolution answers 404, or the session is open but the notifier finds no instance to send from | Create or choose the instance |
| `unreachable` | No answer, or a 5xx | Check that the Evolution container is running, and its log |
| `bad_key` | 401 or 403 | Check `EVOLUTION_API_KEY` in `.env` |
| `disconnected` | The state is anything but `open` | Scan the QR code again |
| `sending_fails` | The state is `open`, but the last 2 or more sends failed with no success after them | Restart the session, then send a test |
| `ok` | None of the above | Nothing to do |

- **Only faults of the service count as failed sends**: no connection, a timeout, a 5xx, or a 400 that carries an error text. Evolution 2.3.8 answers 400 both for a dead session (`Error: Connection Closed`) and for a number that is not on WhatsApp (an object with `exists: false`); the second does not count. `ReasonedEvolutionClient` tells them apart, and `WhatsAppNotifier` adds `http_status` (0 when there was no answer) and `fault` to the failed row's `response`. No migration.
- **The instance checked** is the one chosen in the settings, else the one the notifier would use, else the newest. The check never writes `WhatsappInstance.status`: closing the only open instance there would make the notifier stop finding it.
- **The version** comes from `GET /` and is for display only. That page also asks WhatsApp for its current version, so it can be slow when Evolution itself is fine. A failure shows "—" and never changes the result.
- **The result is kept in the cache** with its time, the number of bad checks in a row and whether an alert went out. "Clear App Cache" forgets it, so a fault still going on may be alerted twice. That is acceptable, and saves a table.

### 2. The card

A section near the top of `Filament\Pages\Maintenance`, with the page's existing permission:

```
WhatsApp (Evolution API)                    ● Working
Version 2.3.8 · majalis_test · Connected
Last 24 hours: 42 sent, 1 failed · Last sent 10:42
Last error: timed out, 09:15
Checked 2 minutes ago
[Check now] [Send test] [Restart session] [Scan QR code]
```

- The page shows the saved result and never calls Evolution while loading. No polling.
- A result older than 15 minutes shows "Not checked recently: is the scheduler (cron) running?" in place of the status.
- **Send test** asks for a number (the first admin number is filled in) and sends the existing `whatsapp.test` text, as General Settings does. Then it checks again.
- **Restart session** asks for confirmation. It shows only for `ok` and `sending_fails`: Evolution refuses to restart a closed session. It does not check right after, because a session still connecting would show as disconnected.
- **Scan QR code** opens the plugin's own instance page, which already has the connect action.

**The plugin's restart cannot be used.** It sends `PUT /instance/restart/{name}`, and Evolution 2.3.8 accepts only `POST`. Evolution also reports a failed restart as a success status with `{"error": true, "message": …}`. `WhatsAppHealth` therefore sends its own `POST` and reads `error` in the answer.

### 3. Alerts

- Sent after **two bad checks in a row**, then once when WhatsApp works again. `off` never alerts.
- To super admins only, each in their own language: an email and the admin bell. Both link to the Maintenance page and say what to do.
- Both go out from the command itself, not through the queue, so a stopped queue worker cannot hold them back. Filament's bell notification is queued by default, so it needs `notifyNow`.
- One failing (no SMTP set up, for example) is reported and does not stop the other.

`sending_fails` alerts only when the failed sends are at least 5 minutes apart: one short interruption can fail several at once. The card shows it either way.

After `sending_fails`, "works again" needs a message that was really sent. Time passing is not enough.

### 4. Codes go straight to SMS

`CustomerOtpService::whatsappAvailable()` also returns false while WhatsApp is known to be down, under these rules:

- The result is less than 15 minutes old. A stopped scheduler must not switch WhatsApp codes off for good.
- For `sending_fails`, the last failed send (read from the log at that moment) is less than 10 minutes old. After that one code tries WhatsApp again, so it recovers even when nothing else is being sent.
- SMS can be sent. Without SMS, a slow try on WhatsApp is better than no code.

This method also tells the app and the website whether to offer WhatsApp, so the choice disappears during a fault and comes back by itself.

### 5. Texts

English and Arabic: the card in `lang/*/maintenance.php`, the alerts in `lang/*/admin_whatsapp.php`.

## Tests

`tests/Feature/WhatsAppHealthTest.php`, with `Http::fake`:

- every result in the table, including a 4xx send that must not count
- one bad check sends nothing, the second alerts once, the third stays quiet, recovery alerts once
- `sending_fails` does not recover without a successful send
- restart sends `POST`, and `{"error": true}` is shown as a failure
- codes: straight to SMS while down; WhatsApp again after the limits above; WhatsApp still tried when SMS cannot send
- the page opens without any call to Evolution, and is refused without its permission

## Putting it live

- The server needs Laravel's cron (`schedule:run` every minute). The card shows when it is missing.
- Email alerts need working SMTP settings.
- To try it on a test server: stop the Evolution container, wait for two checks, see the alert, start it again, see the recovery. On production this would interrupt real messages.
- Only `../hrs` changes. No migration, no new package, and no app release.
