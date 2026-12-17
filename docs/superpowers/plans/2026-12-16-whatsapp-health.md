# WhatsApp Status Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Show on admin → Maintenance whether WhatsApp (Evolution API) works, alert super admins when it stops, and send codes by SMS meanwhile.

**Architecture:** `WhatsAppHealth` checks Evolution and the recent sends, and keeps the result in the cache. A command runs it every 5 minutes and sends the alerts. The Maintenance page and `CustomerOtpService` only read the saved result.

**Tech Stack:** Laravel 12, Filament v4, Livewire, PHPUnit, Evolution API 2.3.8.

**Spec:** `docs/superpowers/specs/2026-12-16-whatsapp-health-design.md`

## Global Constraints

- Work in `../hrs` only. No migration, no new package, never edit `vendor/`.
- Every text in both `lang/en` and `lang/ar`, same keys (`LanguageFilesTest`). Arabic terms: `واتساب`, `رمز QR`, `جلسة`.
- Never write `WhatsappInstance.status` from the check.
- All sending goes through `WhatsAppNotifier`.
- Run `vendor/bin/pint <touched files>` before finishing a task.
- **Running tests:** first `php artisan config:clear` and confirm `bootstrap/cache/config.php` is gone, then `php artisan test --filter=<name>`. With that file present, tests run against the real MySQL database. Never use `composer test -- --filter`.
- **One commit at the end** (Task 6), once the user agrees. No commit per task.

## Review Focus

1. Another program answers on Evolution's port with a 200 HTML page → `unreachable`, not "scan the QR code" (Task 1).
2. Failed rows from before this change have no `http_status` → they never count, so going live raises no false alarm (Task 1).
3. The kind of fault changes while it lasts (`unreachable` → `disconnected`) → no second alert (Task 3).
4. SMTP fails while alerting → the bell still arrives and the command still succeeds (Task 3).
5. Nothing has been checked yet, or the cache was cleared → the page opens with "Not checked recently" and codes still try WhatsApp (Tasks 4 and 5).

## Files

| File | Change |
|---|---|
| `app/Enums/WhatsAppState.php` | New: the seven results |
| `app/Services/WhatsApp/WhatsAppHealth.php` | New: check, saved result, restart |
| `app/Services/WhatsApp/WhatsAppNotifier.php` | Adds `http_status` to failed rows |
| `app/Services/WhatsApp/WhatsAppHealthAlert.php` | New: email and bell to super admins |
| `app/Mail/WhatsAppHealthMail.php`, `resources/views/emails/whatsapp-health.blade.php` | New |
| `app/Console/Commands/CheckWhatsApp.php`, `routes/console.php` | New command, scheduled |
| `app/Filament/Support/WhatsAppTestAction.php` | New: the test button, moved out of `GeneralSettings` |
| `app/Filament/Pages/Maintenance.php`, `resources/views/filament/pages/maintenance.blade.php` | The card |
| `app/Services/Auth/CustomerOtpService.php` | SMS while WhatsApp is down |
| `lang/{en,ar}/maintenance.php`, `lang/{en,ar}/admin_whatsapp.php` | Texts |
| `tests/Feature/WhatsAppHealthTest.php` | New |
| `tests/Feature/Api/V1/PostingTest.php` | Code tests |
| `CLAUDE.md` | Short note |

---

### Task 1: The check

**Files:** create the enum, `WhatsAppHealth.php` and the test file; modify `WhatsAppNotifier::deliver()`.

**Interfaces, produces:**

```php
enum WhatsAppState: string {
    case Off = 'off'; case NoInstance = 'no_instance'; case Unreachable = 'unreachable';
    case BadKey = 'bad_key'; case Disconnected = 'disconnected';
    case SendingFails = 'sending_fails'; case Ok = 'ok';
    public function isFault(): bool; // everything except Off and Ok
}

final class WhatsAppHealth {
    public const CACHE_KEY = 'whatsapp.health';
    public const FRESH_MINUTES = 15;
    public const RETRY_MINUTES = 10;
    /** @param bool $counts only the scheduled command counts bad checks */
    public function check(bool $counts = false): array;
    public function last(): ?array;      // the saved result, null when there is none
    public function isFresh(): bool;     // a result less than FRESH_MINUTES old
    public function isDown(): bool;      // used by the codes
    public function markAlerted(bool $alerted): void;
    public function instance(): ?WhatsappInstance;
}
```

The saved array: `state` (string value), `checked_at` (ISO 8601), `instance` (name or null), `version` (string or null), `bad_checks` (int), `alerted` (bool), `last_fault_at` (ISO 8601 or null: the newest counted failed send). Save with `Cache::forever`.

- [ ] **Step 1: Set up the test class.** Use `PreparesStableBookings` with `prepareStableBookings(['whatsapp.enabled' => true])` (it makes users, permissions and `notification_logs`). Run the two `whatsapp_*` table migrations and the Evolution config as in `WhatsAppAdminAlertsTest::setUp()`. Helpers:

```php
private function evolution(string $state = 'open', int $status = 200): void  // Http::swap(new Factory) first, then fakes GET / (version 2.3.8) and connectionState
private function failedSend(?int $httpStatus, ?Carbon $at = null): void      // null = an old row without http_status
private function sentOk(?Carbon $at = null): void
private function state(): string                                             // app(WhatsAppHealth::class)->check()['state']
```

- [ ] **Step 2: Write the failing tests.**

| Test | Expected |
|---|---|
| `test_an_open_session_is_ok` | `ok`, `version` is `2.3.8` |
| `test_off_when_nothing_uses_whatsapp` (alerts and codes off) | `off`, `Http::assertNothingSent()` |
| `test_off_when_evolution_is_not_set_up` (URL `''`) | `off` |
| `test_no_instance` (no rows; and a 404) | `no_instance` |
| `test_unreachable` (`ConnectionException`; a 500; a 200 HTML page) | `unreachable` |
| `test_a_wrong_key` (401; 403) | `bad_key` |
| `test_a_closed_session` (`close`; `connecting`; no `state` key) | `disconnected` |
| `test_two_failed_sends_in_a_row` (`failedSend(0)`, `failedSend(500)`) | `sending_fails` |
| `test_one_failed_send_is_not_enough` | `ok` |
| `test_a_refused_number_or_an_old_row_does_not_count` (400, 400, null, null) | `ok` |
| `test_a_success_after_the_failures_clears_them` | `ok` |
| `test_time_alone_does_not_clear_failed_sends` (two faults 3 hours ago) | `sending_fails` |
| `test_the_saved_status_of_the_instance_is_not_changed` | still `open` in the table after a `close` check |
| `test_a_slow_version_page_changes_nothing` (`GET /` throws) | `ok`, `version` null |
| `test_the_instance_name_is_encoded` (`my shop`) | URL contains `/instance/connectionState/my%20shop` |
| `test_a_failed_send_keeps_its_http_status` (notifier, a 500 and a `ConnectionException`) | `response.http_status` is `500` and `0` |

- [ ] **Step 3: Run** `php artisan test --filter=WhatsAppHealthTest`. Expected: FAIL, class `WhatsAppHealth` not found.

- [ ] **Step 4: Implement.**
  - Notifier: when the caught exception is an `EvolutionApiException`, the row's `response` is `['instance' => $instance->name, 'http_status' => $e->getCode()]`. Other failures keep today's value.
  - Evolution is not set up when the URL or key is empty in config. Check that first: `EvolutionClient`, and so `WhatsAppNotifier`, cannot be built without them. For the same reason `WhatsAppHealth` has no constructor argument and calls `app(WhatsAppNotifier::class)` when it needs the notifier.
  - `instance()`: the notifier's instance, else `WhatsappInstance::latest()->first()`.
  - Requests use `Http` with the `apikey` header and `timeout(5)->connectTimeout(5)`. A 200 without an `instance` array in its JSON is `unreachable`. Ask for the version only when `connectionState` answered.
  - Failed sends: rows with `channel = whatsapp`, `status = failed` and an id above the last `sent` one; take the newest 50 and count in PHP those whose `http_status` is `0` or `>= 500`.
  - With `$counts`, a fault adds 1 to `bad_checks`, and `ok` / `off` set it to 0. Without it, `bad_checks` stays. `alerted` is always carried over.

- [ ] **Step 5: Run the tests again.** Expected: PASS. Also run `--filter=WhatsAppAdminAlertsTest`: PASS.

### Task 2: Restart the session

**Files:** `WhatsAppHealth.php`, the test file.

**Interfaces, produces:** `WhatsAppHealth::restart(): ?string` (null when it worked, else the error to show).

- [ ] **Step 1: Write the failing tests.**

```php
public function test_restart_uses_post(): void
{
    // fake restart → ['instance' => ['status' => 'connecting']]
    $this->assertNull(app(WhatsAppHealth::class)->restart());
    Http::assertSent(fn ($r) => $r->method() === 'POST' && str_contains($r->url(), '/instance/restart/muhra'));
}

public function test_a_restart_evolution_refuses_is_an_error(): void
{
    // fake restart → 200 ['error' => true, 'message' => 'not connected']
    $this->assertSame('not connected', app(WhatsAppHealth::class)->restart());
}
```

Add `test_a_restart_that_cannot_connect_is_an_error` (`ConnectionException` → a non-empty string, nothing thrown).

- [ ] **Step 2: Run** `--filter=restart`. Expected: FAIL, method not found.
- [ ] **Step 3: Implement** with a 30-second timeout. Do not use the plugin's `restartInstance()`: it sends `PUT`, which Evolution 2.3.8 does not accept. Say so in one comment.
- [ ] **Step 4: Run again.** Expected: PASS.

### Task 3: The command and the alerts

**Files:** `WhatsAppHealthAlert.php`, `WhatsAppHealthMail.php`, its view, `CheckWhatsApp.php`, `routes/console.php`, `lang/{en,ar}/admin_whatsapp.php`, the test file.

**Interfaces:**
- Consumes: `check(counts: true)`, `markAlerted()`.
- Produces: `WhatsAppHealthAlert::send(WhatsAppState $state): void` (`Ok` = the recovery notice); `new WhatsAppHealthMail(WhatsAppState $state, string $locale)`; command `whatsapp:check`.
- Texts: `admin_whatsapp.health.states.<state>`, `admin_whatsapp.health.advice.<state>`, `admin_whatsapp.health.alert.{down_title,up_title,up_body,button}`. Task 4 uses `states` and `advice` too.

- [ ] **Step 1: Add the texts.** English below; write the Arabic twin.

| State | `states` | `advice` |
|---|---|---|
| `ok` | Working | (empty) |
| `off` | Not in use | WhatsApp alerts and codes are switched off, or Evolution is not set up. |
| `no_instance` | No number connected | Create the instance under WhatsApp → Instances, or choose it in General Settings → WhatsApp. |
| `unreachable` | Not answering | Check on the server that the Evolution container is running, and read its log. |
| `bad_key` | Key refused | Check EVOLUTION_API_KEY in the website's .env. |
| `disconnected` | WhatsApp disconnected | Scan the QR code again with the sending phone. |
| `sending_fails` | Messages are failing | Restart the session, then send a test message. |

`down_title`: "WhatsApp has stopped working". `up_title`: "WhatsApp is working again". `up_body`: "Messages are being sent again." `button`: "Open Maintenance".

- [ ] **Step 2: Write the failing tests.** Use `Mail::fake()` and the `notifications` table (run `2026_11_19_000002_create_notifications_table` if the trait has not). Make a super admin with `makeAdminUser()` and `assignRole(Role::findOrCreate('super_admin', 'web'))`, as `StableOwnerAccountsTest` does, plus a plain admin who must get nothing.

| Test | Expected |
|---|---|
| `test_the_second_bad_check_alerts_once` | mails after runs 1, 2, 3: 0, 1, 1; one bell, for the super admin only |
| `test_a_different_fault_does_not_alert_again` (500, 500, then `close`) | 1 mail |
| `test_recovery_is_told_once` (2 bad, then 2 good) | 2 mails in all, the second with `Ok` |
| `test_a_single_bad_check_then_ok_says_nothing` | 0 mails |
| `test_check_now_does_not_count` (`check()` 3 times, then one run) | 0 mails |
| `test_failed_sends_recover_only_after_a_real_send` | no recovery mail until `sentOk()` |
| `test_off_never_alerts` | 0 mails, `alerted` false |
| `test_the_bell_arrives_when_email_fails` (`Mail::shouldReceive` throws) | 1 bell, exit code 0 |
| `test_nothing_is_queued` (`Queue::fake()`) | `Queue::assertNothingPushed()`, 1 bell |
| `test_the_alert_is_in_the_admins_language` (`locale` = `ar`) | Arabic title in the bell and the mail's subject |
| `test_the_check_is_scheduled` | `whatsapp:check` is in the schedule as `*/5 * * * *` |

- [ ] **Step 3: Run** `--filter=WhatsAppHealthTest`. Expected: the new tests FAIL.

- [ ] **Step 4: Implement.**
  - Recipients: users with the `config('filament-shield.super_admin.name', 'super_admin')` role.
  - Per user: `Locale::within($user->locale ?: config('languages.default', 'en'), …)`, with the mail and the bell each in its own `try` / `report()`.
  - Mail: `Mail::to($user->email)->send(...)`, skipped without a valid address. The markdown view follows `emails/stables/registered.blade.php`.
  - Bell: `$user->notifyNow($notification->toDatabase())`, because `sendToDatabase()` would queue it.
  - Both link to `Maintenance::getUrl(panel: 'admin')`.
  - Command: a fault with `bad_checks >= 2` and not `alerted` → send, `markAlerted(true)`. `ok` while `alerted` → send `Ok`, `markAlerted(false)`. `off` → `markAlerted(false)`. It prints the state and returns `SUCCESS`.
  - Schedule: `Schedule::command('whatsapp:check')->everyFiveMinutes()->withoutOverlapping();`

- [ ] **Step 5: Run again, plus** `--filter=LanguageFilesTest`. Expected: PASS.

### Task 4: The card

**Files:** `WhatsAppTestAction.php`, `GeneralSettings.php`, `Maintenance.php`, `maintenance.blade.php`, `lang/{en,ar}/maintenance.php`, the test file.

**Interfaces:**
- Consumes: Tasks 1 to 3.
- Produces: `WhatsAppTestAction::make(string $name): Action` (today's `sendWhatsAppTest` action moved as it is); on `Maintenance`: `whatsAppCard(): array`, `checkWhatsApp(): void`, `restartWhatsApp(): void`, `sendWhatsAppTestAction(): Action`.

`whatsAppCard()` returns `state` (`?WhatsAppState`, null when there is no fresh result), `instance`, `version`, `checked_at`, `sent` and `failed` (WhatsApp rows of the last 24 hours), `last_sent_at`, `last_error`, `last_error_at`, `instance_url`.

- [ ] **Step 1: Write the failing tests**, with a stub admin as in `WhatsAppAdminAlertsTest::admin()`.

| Test | Expected |
|---|---|
| `test_the_page_opens_without_calling_evolution` | 200, `Http::assertNothingSent()` |
| `test_without_a_recent_check_the_card_says_so` (no result; one 16 minutes old) | sees `maintenance.whatsapp.stale` |
| `test_the_card_shows_the_fault_and_the_advice` (`disconnected`) | sees both texts, no `restartWhatsApp` button |
| `test_the_card_counts_the_last_day` (2 sent, 1 failed, 1 sent 25 hours ago) | `sent` 2, `failed` 1 |
| `test_check_now_updates_the_card` | state `ok`, notified |
| `test_restart_shows_evolutions_refusal` | danger notification with its message |
| `test_send_test_checks_again` | one `test` row, `checked_at` renewed |
| `test_the_page_is_refused_without_its_permission` (no `Gate::before`) | `Maintenance::canAccess()` is false |

- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement.** Move the test action first and rerun `--filter=WhatsAppAdminAlertsTest` (PASS). Then add the card as the second section of the page, after the site status:
  - Header badge: success for `ok`, gray for `off` or no recent check, danger otherwise.
  - Buttons with icons: Check now, Send test, Restart session (`wire:confirm`; hidden for `disconnected`, `off` and `no_instance`), Scan QR code.
  - `instance_url` is the plugin's `WhatsappInstanceResource` view page, or its list when there is no instance. Hide the button without the `ViewAny:WhatsappInstance` permission.
  - Times through `diffForHumans()`. Escape `last_error` and cut it with `Str::limit(…, 200)`.
  - The only texts added are `maintenance.whatsapp.*`.
- [ ] **Step 4: Run again, plus** `--filter=LanguageFilesTest`. Expected: PASS.

### Task 5: Codes by SMS while WhatsApp is down

**Files:** `WhatsAppHealth.php` (`isDown()`), `CustomerOtpService.php`, `PostingTest.php`.

- [ ] **Step 1: Write the failing tests** in `PostingTest`, with an open instance and the result saved straight into `WhatsAppHealth::CACHE_KEY`.

| Test | Expected |
|---|---|
| `test_codes_skip_whatsapp_while_it_is_down` (`unreachable`, now) | `channel` is `sms`, nothing sent to `evo.test` |
| `test_the_app_is_not_offered_whatsapp_while_it_is_down` | `app-config` `verification.whatsapp` is false |
| `test_an_old_result_is_ignored` (16 minutes) | `channel` is `whatsapp` |
| `test_whatsapp_is_tried_again_after_failed_sends` (`sending_fails`, `last_fault_at` 11 minutes ago) | `channel` is `whatsapp`; with 9 minutes: `sms` |
| `test_whatsapp_is_still_tried_without_sms` (`sms.driver` `''`, `unreachable`) | `channel` is `whatsapp` |
| `test_no_result_changes_nothing` | `channel` is `whatsapp` |

- [ ] **Step 2: Run** `--filter=PostingTest`. Expected: the first, second and the 9-minute case FAIL.
- [ ] **Step 3: Implement.** `isDown()`: a fresh fault, and for `sending_fails` also `last_fault_at` less than `RETRY_MINUTES` ago. `whatsappAvailable()` also returns false when `$this->sms->canSend()` and `isDown()`, inside the existing `rescue`.
- [ ] **Step 4: Run** `--filter=PostingTest`, then `--filter=CustomerOtpTest`. Expected: PASS.

### Task 6: Check it all and finish

- [ ] **Step 1: Document it** in `CLAUDE.md`: `whatsapp:check` in the schedule line, and a short "WhatsApp status" paragraph under "WhatsApp admin alerts" (results, where they are kept, why restart is our own `POST`).
- [ ] **Step 2: Run** the filters `WhatsApp`, `PostingTest`, `CustomerOtpTest`, `StableOwnerAccountsTest`, `LanguageFilesTest`. Expected: all PASS. Then `vendor/bin/pint --test` on the touched files: no changes needed.
- [ ] **Step 3: Look at the page** in the local admin, in English and Arabic, light and dark: working, down, and not checked recently.
- [ ] **Step 4: Restore the local caches** with `php artisan optimize`.
- [ ] **Step 5: Show the user the result, then commit** only the files above, the spec and this plan, once they agree: `feat: WhatsApp status, alerts and SMS fallback`.

## Going live (the user's steps)

1. Deploy, then `php artisan optimize` and `php artisan queue:restart`.
2. Check the cron: `crontab -l` for the website's user should have a line running `php artisan schedule:run` every minute.
3. Run `php artisan whatsapp:check`. Expected: `ok`.
4. Open admin → Maintenance and press "Send test".
