<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Models\Branch;
use App\Models\User;
use App\Services\AccountSecurity;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\ActionGroup;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Password;
use Spatie\Activitylog\Models\Activity;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-user-group';

    protected static ?string $navigationGroup = 'People';

    protected static ?string $navigationLabel = 'Staff & Admins';

    // ---------------------------------------------------------------
    // Access: staff.manage to see the list; admin accounts can only be
    // touched by a super admin; scoped sub-admins see their branch only.
    // ---------------------------------------------------------------

    public static function canViewAny(): bool
    {
        return auth()->user()?->hasEffectivePermission('staff.manage') ?? false;
    }

    public static function canCreate(): bool
    {
        return static::canViewAny();
    }

    public static function canView(Model $record): bool
    {
        return static::canViewAny() && static::inScope($record);
    }

    public static function canEdit(Model $record): bool
    {
        $me = auth()->user();

        return static::canView($record) && ($me->isSuperAdmin() || ! $record->hasRole('admin'));
    }

    /**
     * Only a super admin may delete, never themselves, and never someone who
     * already has a history — deleting them would orphan the audit trail.
     * Suspend those accounts instead.
     */
    public static function canDelete(Model $record): bool
    {
        $me = auth()->user();

        return $me->isSuperAdmin() && ! $me->is($record) && ! static::hasHistory($record);
    }

    public static function hasHistory(User $user): bool
    {
        return Activity::where('causer_type', $user->getMorphClass())->where('causer_id', $user->id)
            ->where('log_name', '!=', 'security')->exists()
            || $user->assignedTasks()->exists();
    }

    protected static function inScope(User $record): bool
    {
        $me = auth()->user();

        return ! $me->isScoped() || in_array($record->branch_id, $me->scopedBranchIds(), true);
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $me = auth()->user();

        if ($me?->isScoped()) {
            $query->whereIn('branch_id', $me->scopedBranchIds());
        }

        return $query;
    }

    public static function form(Form $form): Form
    {
        $isSuper = fn () => auth()->user()->isSuperAdmin();

        return $form->schema([
            Section::make('Account')->columns(2)->schema([
                TextInput::make('name')->required(),
                TextInput::make('email')->email()->required()->unique(ignoreRecord: true),
                TextInput::make('phone'),
                // Initial password on create. Changing an existing user's
                // password is a super-admin "Reset password" action so it is
                // always explicitly logged — see AccountSecurity.
                TextInput::make('password')->password()->revealable()
                    ->rule(Password::min(8))
                    ->required()
                    ->visibleOn('create')
                    ->helperText('Minimum 8 characters. Share it with the user securely.'),
            ]),
            Section::make('Role, Branch & Delegation')
                ->description('Assign a role (bundle of permissions) and, for a delegated Sub-Admin, the branch they may manage.')
                ->columns(2)
                ->schema([
                    Select::make('roles')
                        ->relationship('roles', 'name', fn (Builder $query) => $isSuper() ? $query : $query->where('name', '!=', 'admin'))
                        ->multiple()->preload()->required()
                        ->helperText(fn () => $isSuper() ? null : 'Only a super admin can grant the admin role.'),
                    Select::make('branch_id')->label('Branch / Scope')->options(fn () => Branch::pluck('name', 'id'))->searchable(),
                    Select::make('reports_to_id')->label('Reports To')->relationship('manager', 'name')->searchable(),
                    Select::make('status')->options(['active' => 'Active', 'invited' => 'Invited', 'suspended' => 'Suspended'])
                        ->default('active')
                        ->disabled(fn (?User $record) => $record !== null && ! $isSuper())
                        ->helperText(fn (?User $record) => $record !== null && ! $isSuper()
                            ? 'Suspending / reactivating is a super-admin action.'
                            : null),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $isSuper = fn () => auth()->user()->isSuperAdmin();

        return $table
            ->columns([
                TextColumn::make('name')->searchable(['name', 'email'])->sortable()
                    ->description(fn (User $r) => $r->email),
                TextColumn::make('roles.name')->badge()->label('Role(s)'),
                TextColumn::make('branch.name')->label('Branch')->placeholder('— org-wide —'),
                TextColumn::make('status')->badge()->color(fn (string $state) => match ($state) {
                    'active' => 'success', 'suspended' => 'danger', default => 'warning',
                }),
                TextColumn::make('last_login_at')->label('Last Sign-in')->since()->sortable()->placeholder('Never')
                    ->description(fn (User $r) => $r->last_login_ip)
                    ->visible($isSuper),
                TextColumn::make('password_changed_at')->label('Password Changed')->since()->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->visible($isSuper),
            ])
            ->filters([
                SelectFilter::make('roles')->relationship('roles', 'name'),
                SelectFilter::make('status')->options(['active' => 'Active', 'invited' => 'Invited', 'suspended' => 'Suspended']),
            ])
            ->actions([
                ViewAction::make(),
                EditAction::make(),
                ActionGroup::make(static::securityTableActions())
                    ->label('Security')->icon('heroicon-o-shield-exclamation')->color('danger')
                    ->visible($isSuper),
                DeleteAction::make(),
            ]);
    }

    /** Super-admin controls for the users table (the View page has page-header equivalents). */
    public static function securityTableActions(): array
    {
        $security = fn () => app(AccountSecurity::class);

        return [
            Action::make('reset_password')->label('Reset password')->icon('heroicon-o-key')
                ->visible(fn (User $record) => ! auth()->user()->is($record))
                ->modalDescription('The new password is never shown in or written to the audit log. The reset itself is logged under your name.')
                ->form(static::resetPasswordForm())
                ->action(function (User $record, array $data) use ($security) {
                    $security()->resetPassword(auth()->user(), $record, $data['password'], (bool) $data['sign_out'], $data['reason'] ?? null);
                    Notification::make()->title("Password reset for {$record->name}")->success()->send();
                }),
            Action::make('sign_out_everywhere')->label('Sign out of all devices')->icon('heroicon-o-arrow-right-start-on-rectangle')
                ->requiresConfirmation()
                ->modalDescription('Ends every active browser session and revokes API tokens for this user.')
                ->action(function (User $record) use ($security) {
                    $count = $security()->terminateSessions(auth()->user(), $record);
                    Notification::make()->title("Ended {$count} session(s) for {$record->name}")->success()->send();
                }),
            Action::make('suspend')->label('Suspend account')->icon('heroicon-o-no-symbol')->color('danger')
                ->visible(fn (User $record) => $record->status !== 'suspended' && ! auth()->user()->is($record))
                ->form([Textarea::make('reason')->label('Reason (recorded in the audit log)')->required()])
                ->action(function (User $record, array $data) use ($security) {
                    $security()->suspend(auth()->user(), $record, $data['reason']);
                    Notification::make()->title("{$record->name} suspended and signed out")->success()->send();
                }),
            Action::make('reactivate')->label('Reactivate account')->icon('heroicon-o-check-circle')->color('success')
                ->visible(fn (User $record) => $record->status === 'suspended')
                ->form([Textarea::make('reason')->label('Reason (optional)')])
                ->action(function (User $record, array $data) use ($security) {
                    $security()->reactivate(auth()->user(), $record, $data['reason'] ?? null);
                    Notification::make()->title("{$record->name} reactivated")->success()->send();
                }),
        ];
    }

    public static function resetPasswordForm(): array
    {
        return [
            TextInput::make('password')->label('New password')->password()->revealable()
                ->required()->rule(Password::min(8))->confirmed(),
            TextInput::make('password_confirmation')->label('Confirm new password')->password()->revealable()->required(),
            Textarea::make('reason')->label('Reason (optional, recorded in the audit log)')->rows(2),
            Toggle::make('sign_out')->label('Sign the user out of all devices')->default(true),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'view' => Pages\ViewUser::route('/{record}'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
