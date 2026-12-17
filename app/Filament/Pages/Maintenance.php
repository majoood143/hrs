<?php

namespace App\Filament\Pages;

use App\Enums\WhatsAppState;
use App\Filament\Support\WhatsAppTestAction;
use App\Http\Middleware\PreventRequestsDuringMaintenance;
use App\Models\NotificationLog;
use App\Services\WhatsApp\WhatsAppHealth;
use App\Support\LogReader;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use WallaceMartinss\FilamentEvolution\Filament\Resources\WhatsappInstanceResource;

class Maintenance extends Page implements HasForms
{
    use HasPageShield;
    use InteractsWithForms;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-wrench-screwdriver';

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return __('admin_navigation.system');
    }

    protected static ?int $navigationSort = 100;

    protected string $view = 'filament.pages.maintenance';

    public ?array $data = [];

    /** Log viewer: off until opened, so the page does not read the log on every request. */
    public bool $showLogs = false;

    public string $logFile = '';

    public int $logLimit = 50;

    public string $logLevel = '';

    public string $logSearch = '';

    public function getTitle(): string
    {
        return __('maintenance.title');
    }

    public static function getNavigationLabel(): string
    {
        return __('maintenance.navigation_label');
    }

    public function mount(): void
    {
        $data = $this->currentPayload();

        $this->form->fill([
            'secret' => $data['secret'] ?? Str::random(20),
            'retry' => $data['retry'] ?? null,
            'refresh' => $data['refresh'] ?? null,
            'allowed_ips' => implode("\n", (array) ($data['allowed'] ?? [])),
            'message_en' => $data['message']['en'] ?? __('maintenance.default_message_en'),
            'message_ar' => $data['message']['ar'] ?? __('maintenance.default_message_ar'),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('maintenance.sections.message'))
                    ->description(__('maintenance.sections.message_desc'))
                    ->schema([
                        Grid::make(2)->schema([
                            Textarea::make('message_en')
                                ->label(__('maintenance.fields.message_en'))
                                ->rows(3)
                                ->maxLength(500)
                                ->required(),

                            Textarea::make('message_ar')
                                ->label(__('maintenance.fields.message_ar'))
                                ->rows(3)
                                ->maxLength(500)
                                ->required(),
                        ]),
                    ]),

                Section::make(__('maintenance.sections.access'))
                    ->description(__('maintenance.sections.access_desc'))
                    ->schema([
                        TextInput::make('secret')
                            ->label(__('maintenance.fields.secret'))
                            ->helperText(__('maintenance.fields.secret_helper'))
                            ->suffixAction(
                                Action::make('regenerate')
                                    ->icon('heroicon-o-arrow-path')
                                    ->action(fn ($set) => $set('secret', Str::random(20)))
                            )
                            ->maxLength(64),

                        Textarea::make('allowed_ips')
                            ->label(__('maintenance.fields.allowed_ips'))
                            ->helperText(__('maintenance.fields.allowed_ips_helper'))
                            ->rows(2),
                    ]),

                Section::make(__('maintenance.sections.behavior'))
                    ->description(__('maintenance.sections.behavior_desc'))
                    ->schema([
                        Grid::make(2)->schema([
                            TextInput::make('retry')
                                ->label(__('maintenance.fields.retry'))
                                ->helperText(__('maintenance.fields.retry_helper'))
                                ->numeric()
                                ->minValue(1),

                            TextInput::make('refresh')
                                ->label(__('maintenance.fields.refresh'))
                                ->helperText(__('maintenance.fields.refresh_helper'))
                                ->numeric()
                                ->minValue(1),
                        ]),
                    ]),
            ])
            ->statePath('data');
    }

    public function isDown(): bool
    {
        return app()->isDownForMaintenance();
    }

    public function downSince(): ?Carbon
    {
        $startedAt = $this->currentPayload()['started_at'] ?? null;

        return $startedAt ? Carbon::parse($startedAt) : null;
    }

    public function bypassUrl(): ?string
    {
        $secret = $this->currentPayload()['secret'] ?? null;

        return $secret ? rtrim(config('app.url'), '/').'/'.$secret : null;
    }

    public function enable(): void
    {
        $state = $this->form->getState();

        $allowed = collect(preg_split('/[\s,]+/', (string) ($state['allowed_ips'] ?? ''), -1, PREG_SPLIT_NO_EMPTY))
            ->map(fn ($ip) => trim($ip))
            ->filter()
            ->values()
            ->all();

        $payload = [
            'except' => app(PreventRequestsDuringMaintenance::class)->getExcludedPaths(),
            'redirect' => null,
            'retry' => filled($state['retry'] ?? null) ? (int) $state['retry'] : null,
            'refresh' => filled($state['refresh'] ?? null) ? (int) $state['refresh'] : null,
            'secret' => filled($state['secret'] ?? null) ? $state['secret'] : null,
            'status' => 503,
            'template' => null,
            'allowed' => $allowed,
            'message' => [
                'en' => $state['message_en'] ?? '',
                'ar' => $state['message_ar'] ?? '',
            ],
            'started_at' => $this->currentPayload()['started_at'] ?? now()->toIso8601String(),
        ];

        app(MaintenanceMode::class)->activate($payload);

        Notification::make()
            ->title(__('maintenance.notifications.enabled'))
            ->body($payload['secret'] ? __('maintenance.notifications.bypass_hint', ['url' => $this->bypassUrl()]) : null)
            ->warning()
            ->send();
    }

    public function disable(): void
    {
        app(MaintenanceMode::class)->deactivate();

        Notification::make()
            ->title(__('maintenance.notifications.disabled'))
            ->success()
            ->send();
    }

    protected function currentPayload(): array
    {
        if (! app()->isDownForMaintenance()) {
            return [];
        }

        try {
            return app(MaintenanceMode::class)->data();
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * A grouped, at-a-glance snapshot of the environment this app is running
     * on — mirrors the "System Information" panel of a typical ops dashboard.
     *
     * @return array<string, array{label: string, items: array<int, array<string, mixed>>}>
     */
    public function systemInfoGroups(): array
    {
        $dbConnection = config('database.default');
        $environment = app()->environment();
        $debug = (bool) config('app.debug');
        $isDown = $this->isDown();
        $webServer = Str::before($_SERVER['SERVER_SOFTWARE'] ?? php_sapi_name(), '/');

        return [
            'application' => [
                'label' => __('maintenance.system.groups.application'),
                'items' => [
                    ['label' => __('maintenance.system.laravel'), 'value' => 'v'.app()->version()],
                    ['label' => __('maintenance.system.php'), 'value' => PHP_VERSION],
                    [
                        'label' => __('maintenance.system.environment'),
                        'badge' => ucfirst($environment),
                        'color' => match (true) {
                            $environment === 'production' => 'danger',
                            in_array($environment, ['staging', 'testing'], true) => 'warning',
                            default => 'success',
                        },
                    ],
                    ['label' => __('maintenance.system.timezone'), 'value' => config('app.timezone')],
                ],
            ],
            'status' => [
                'label' => __('maintenance.system.groups.status'),
                'items' => [
                    [
                        'label' => __('maintenance.system.debug_mode'),
                        'badge' => $debug ? __('maintenance.system.enabled') : __('maintenance.system.disabled'),
                        'color' => $debug ? 'danger' : 'success',
                    ],
                    [
                        'label' => __('maintenance.system.maintenance'),
                        'badge' => $isDown ? __('maintenance.system.active') : __('maintenance.system.inactive'),
                        'color' => $isDown ? 'danger' : 'success',
                    ],
                    ['label' => __('maintenance.system.queue'), 'value' => ucfirst((string) config('queue.default'))],
                    ['label' => __('maintenance.system.cache'), 'value' => ucfirst((string) config('cache.default'))],
                ],
            ],
            'infrastructure' => [
                'label' => __('maintenance.system.groups.infrastructure'),
                'items' => [
                    ['label' => __('maintenance.system.db_driver'), 'value' => ucfirst((string) $dbConnection)],
                    ['label' => __('maintenance.system.database'), 'value' => config("database.connections.{$dbConnection}.database", '—')],
                    ['label' => __('maintenance.system.session'), 'value' => ucfirst((string) config('session.driver'))],
                    ['label' => __('maintenance.system.mail'), 'value' => ucfirst((string) config('mail.default'))],
                ],
            ],
            'server' => [
                'label' => __('maintenance.system.groups.server'),
                'items' => [
                    ['label' => __('maintenance.system.os'), 'value' => PHP_OS],
                    ['label' => __('maintenance.system.php_memory'), 'value' => ini_get('memory_limit')],
                    ['label' => __('maintenance.system.extensions'), 'value' => __('maintenance.system.extensions_loaded', ['count' => count(get_loaded_extensions())])],
                    ['label' => __('maintenance.system.web_server'), 'value' => $webServer ?: 'CLI'],
                ],
            ],
        ];
    }

    /**
     * @return array{log: array{bytes: int, percent: float}, cache: array{bytes: int, percent: float}, disk: array{total: int, used: int, free: int, percent: float}}
     */
    public function usageStats(): array
    {
        $logBytes = $this->directorySize(storage_path('logs'));
        $cacheBytes = $this->directorySize(storage_path('framework/cache'));

        return [
            'log' => [
                'bytes' => $logBytes,
                'percent' => round(min(($logBytes / (10 * 1024 * 1024)) * 100, 100), 1),
            ],
            'cache' => [
                'bytes' => $cacheBytes,
                'percent' => round(min(($cacheBytes / (20 * 1024 * 1024)) * 100, 100), 1),
            ],
            'disk' => $this->diskUsage(),
        ];
    }

    public function storageLinked(): bool
    {
        return is_link(public_path('storage'));
    }

    /**
     * @return array{total: int, used: int, free: int, percent: float}
     */
    protected function diskUsage(): array
    {
        $path = storage_path();
        $total = (int) (@disk_total_space($path) ?: 0);
        $free = (int) (@disk_free_space($path) ?: 0);
        $used = max($total - $free, 0);

        return [
            'total' => $total,
            'used' => $used,
            'free' => $free,
            'percent' => $total > 0 ? round(($used / $total) * 100, 1) : 0.0,
        ];
    }

    protected function directorySize(string $path): int
    {
        if (! is_dir($path)) {
            return 0;
        }

        try {
            $size = 0;

            foreach (File::allFiles($path) as $file) {
                $size += $file->getSize();
            }

            return $size;
        } catch (\Throwable) {
            return 0;
        }
    }

    public static function formatBytes(int $bytes): string
    {
        if ($bytes <= 0) {
            return '0 B';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $power = min((int) floor(log($bytes, 1024)), count($units) - 1);

        return round($bytes / (1024 ** $power), 1).' '.$units[$power];
    }

    /**
     * Empties every *.log file under storage/logs. The files are truncated, not
     * deleted, so running processes (queue workers, php-fpm) keep writing to
     * them with the same owner and permissions.
     */
    public function clearLogs(): void
    {
        $freed = 0;
        $failed = 0;

        foreach (File::allFiles(storage_path('logs')) as $file) {
            if ($file->getExtension() !== 'log') {
                continue;
            }

            $size = $file->getSize();

            if (@file_put_contents($file->getPathname(), '', LOCK_EX) === false) {
                $failed++;

                continue;
            }

            $freed += $size;
        }

        clearstatcache();

        Notification::make()
            ->title(__('maintenance.notifications.logs_cleared', ['size' => static::formatBytes($freed)]))
            ->body($failed ? __('maintenance.notifications.logs_failed', ['count' => $failed]) : null)
            ->{$failed ? 'warning' : 'success'}()
            ->send();
    }

    /**
     * @return array<string, array{size: int, modified: int}>
     */
    public function logFiles(): array
    {
        return LogReader::files();
    }

    /** The chosen log file, only ever one of the files in storage/logs. */
    protected function logPath(): ?string
    {
        $files = $this->logFiles();
        $name = array_key_exists($this->logFile, $files) ? $this->logFile : array_key_first($files);

        return $name ? storage_path('logs/'.$name) : null;
    }

    /**
     * @return array{entries: list<array{time: string, env: string, level: string, message: string, details: string}>, truncated: bool}
     */
    public function logEntries(): array
    {
        $path = $this->logPath();

        if (! $this->showLogs || ! $path) {
            return ['entries' => [], 'truncated' => false];
        }

        return LogReader::tail(
            $path,
            in_array($this->logLimit, [25, 50, 100, 200], true) ? $this->logLimit : 50,
            in_array($this->logLevel, LogReader::LEVELS, true) ? $this->logLevel : null,
            mb_substr($this->logSearch, 0, 200),
        );
    }

    public function toggleLogs(): void
    {
        $this->showLogs = ! $this->showLogs;
    }

    public function downloadLog(): void
    {
        $path = $this->logPath();

        if ($path && is_file($path)) {
            $this->redirect(URL::temporarySignedRoute('admin.logs.download', now()->addMinutes(5), ['file' => basename($path)]));
        }
    }

    public function clearLogFile(): void
    {
        $path = $this->logPath();

        if (! $path || @file_put_contents($path, '', LOCK_EX) === false) {
            Notification::make()->title(__('maintenance.notifications.logs_failed', ['count' => 1]))->warning()->send();

            return;
        }

        clearstatcache();

        Notification::make()
            ->title(__('maintenance.notifications.log_file_cleared', ['file' => basename($path)]))
            ->success()
            ->send();
    }

    /**
     * The WhatsApp card: the saved result of the last check (never asks Evolution while the page loads)
     * and what the log says about the last day. `state` is null without a recent check.
     *
     * @return array<string, mixed>
     */
    public function whatsAppCard(): array
    {
        $health = app(WhatsAppHealth::class);
        $last = $health->last();
        $log = fn () => NotificationLog::query()->where('channel', 'whatsapp');
        $day = $log()->where('created_at', '>=', now()->subDay())
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $error = $log()->where('status', 'failed')->latest('id')->first(['error', 'created_at']);
        $instance = $health->instance();

        return [
            'state' => $health->freshState(),
            'configured' => $health->isConfigured(),
            'instance' => $instance?->name,
            'version' => $last['version'] ?? null,
            'checked_at' => isset($last['checked_at']) ? Carbon::parse($last['checked_at']) : null,
            'sent' => (int) ($day['sent'] ?? 0),
            'failed' => (int) ($day['failed'] ?? 0),
            'last_sent_at' => $log()->where('status', 'sent')->latest('id')->first(['created_at'])?->created_at,
            'last_error' => $error ? Str::limit((string) $error->error, 200) : null,
            'last_error_at' => $error?->created_at,
            'instance_url' => match (true) {
                ! WhatsappInstanceResource::canViewAny() => null,
                $instance !== null => WhatsappInstanceResource::getUrl('view', ['record' => $instance]),
                default => WhatsappInstanceResource::getUrl('index'),
            },
        ];
    }

    public function checkWhatsApp(): void
    {
        $state = WhatsAppState::from(app(WhatsAppHealth::class)->check()['state']);

        Notification::make()
            ->title(__('maintenance.whatsapp.checked_now', ['state' => $state->label()]))
            ->body($state->advice())
            ->status($state->isFault() ? 'danger' : 'success')
            ->send();
    }

    public function restartWhatsApp(): void
    {
        $error = app(WhatsAppHealth::class)->restart();

        // no check right after: the session is still connecting and would show as disconnected
        $error === null
            ? Notification::make()->title(__('maintenance.whatsapp.restarted'))->success()->send()
            : Notification::make()->title(__('maintenance.whatsapp.restart_failed'))->body($error)->danger()->send();
    }

    public function sendWhatsAppTestAction(): Action
    {
        return WhatsAppTestAction::make('sendWhatsAppTest')
            ->size('sm')
            ->after(fn () => app(WhatsAppHealth::class)->check());
    }

    public function runArtisan(string $command): void
    {
        $allowed = [
            'cache:clear',
            'config:clear',
            'route:clear',
            'view:clear',
            'optimize',
            'queue:restart',
            'storage:link',
        ];

        if (! in_array($command, $allowed, true)) {
            abort(403);
        }

        Artisan::call($command);

        Notification::make()
            ->title(__('maintenance.notifications.command_ran', ['command' => $command]))
            ->success()
            ->send();
    }
}
