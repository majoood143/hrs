<?php

namespace App\Filament\Stable\Pages;

use App\Enums\StableRole;
use App\Filament\Stable\Support\StableAccess;
use App\Models\Stable;
use App\Models\User;
use App\Services\Stables\StableTeam;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;

/**
 * The stable's team: owners add people by phone with a role (manager or staff: bookings without the
 * money), change it or remove them. Owners only. Rules in Services\Stables\StableTeam.
 */
class Team extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static ?int $navigationSort = 90;

    protected string $view = 'filament.stable.pages.team';

    public static function getNavigationGroup(): ?string
    {
        return __('stable_panel.navigation.setup');
    }

    public static function getNavigationLabel(): string
    {
        return __('stable_panel.team.title');
    }

    public function getTitle(): string
    {
        return __('stable_panel.team.title');
    }

    public static function canAccess(): bool
    {
        return StableAccess::may(StableRole::SETTINGS);
    }

    private function stable(): Stable
    {
        /** @var Stable $stable */
        $stable = Filament::getTenant();

        return $stable;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => StableTeam::members($this->stable()))
            ->defaultSort('joined_at')
            ->paginated(false)
            ->columns([
                TextColumn::make('name')
                    ->label(__('stable_panel.team.name'))
                    ->description(fn (User $record) => $record->email)
                    ->icon('heroicon-o-user'),
                TextColumn::make('phone')
                    ->label(__('stable_panel.team.phone'))
                    ->extraAttributes(['dir' => 'ltr'])
                    ->placeholder('—'),
                TextColumn::make('team_role')
                    ->label(__('stable_panel.team.role'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state) => StableRole::fromPivot($state)->label())
                    ->color(fn (?string $state) => match (StableRole::fromPivot($state)) {
                        StableRole::Owner => 'success',
                        StableRole::Manager => 'info',
                        StableRole::Staff => 'gray',
                    }),
                TextColumn::make('joined_at')
                    ->label(__('stable_panel.team.joined'))
                    ->date('Y-m-d'),
            ])
            ->headerActions([
                Action::make('add')
                    ->label(__('stable_panel.team.add'))
                    ->icon('heroicon-o-user-plus')
                    ->modalDescription(__('stable_panel.team.add_hint'))
                    ->schema([
                        TextInput::make('name')
                            ->label(__('stable_panel.team.name'))
                            ->placeholder(__('stable_panel.placeholders.name'))
                            ->required()
                            ->maxLength(255),
                        TextInput::make('phone')
                            ->label(__('stable_panel.team.phone'))
                            ->placeholder(__('stable_panel.placeholders.mobile'))
                            ->helperText(__('stable_panel.team.phone_hint'))
                            ->tel()
                            ->required()
                            ->maxLength(30),
                        TextInput::make('email')
                            ->label(__('stable_panel.team.email'))
                            ->placeholder(__('stable_panel.placeholders.email'))
                            ->helperText(__('stable_panel.team.email_hint'))
                            ->email()
                            ->required()
                            ->maxLength(255),
                        $this->roleField(StableRole::Staff),
                    ])
                    ->action(fn (array $data) => $this->attempt(fn () => app(StableTeam::class)->add(
                        $this->stable(), $data['name'], $data['phone'], $data['email'], StableRole::from($data['role']), $this->me(),
                    ), __('stable_panel.team.added'))),
            ])
            ->recordActions([
                Action::make('role')
                    ->label(__('stable_panel.team.change_role'))
                    ->icon('heroicon-o-adjustments-horizontal')
                    ->fillForm(fn (User $record) => ['role' => StableRole::fromPivot($record->getAttribute('team_role'))->value])
                    ->schema([$this->roleField()])
                    ->action(fn (User $record, array $data) => $this->attempt(fn () => app(StableTeam::class)->changeRole(
                        $this->stable(), $record, StableRole::from($data['role']), $this->me(),
                    ), __('stable_panel.team.updated'))),
                Action::make('remove')
                    ->label(__('stable_panel.team.remove'))
                    ->icon('heroicon-o-user-minus')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription(__('stable_panel.team.remove_hint'))
                    ->action(fn (User $record) => $this->attempt(fn () => app(StableTeam::class)->remove(
                        $this->stable(), $record, $this->me(),
                    ), __('stable_panel.team.removed'))),
            ])
            ->emptyStateIcon('heroicon-o-user-group')
            ->emptyStateHeading(__('stable_panel.team.empty'));
    }

    private function roleField(?StableRole $default = null): Select
    {
        return Select::make('role')
            ->label(__('stable_panel.team.role'))
            ->options(StableRole::options())
            ->default($default?->value)
            ->helperText(fn ($get) => $get('role') ? StableRole::from($get('role'))->description() : null)
            ->live()
            ->native(false)
            ->required();
    }

    private function me(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }

    private function attempt(callable $change, string $done): void
    {
        try {
            $change();
        } catch (ValidationException $e) {
            Notification::make()->danger()->title(collect($e->errors())->flatten()->first())->send();

            return;
        }

        Notification::make()->success()->title($done)->send();
    }
}
