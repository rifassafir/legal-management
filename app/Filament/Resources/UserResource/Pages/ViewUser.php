<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use App\Models\User;
use App\Services\AccountSecurity;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

/**
 * Account overview. Super admins additionally get the security panel
 * (sign-ins, live sessions, password age) and the read-only trails of what
 * this person did and what was done to their account.
 */
class ViewUser extends ViewRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        $security = fn () => app(AccountSecurity::class);
        $isSuper = fn () => auth()->user()->isSuperAdmin();

        return [
            EditAction::make(),
            ActionGroup::make([
                Action::make('reset_password')->label('Reset password')->icon('heroicon-o-key')
                    ->visible(fn () => ! auth()->user()->is($this->record))
                    ->modalDescription('The new password is never shown in or written to the audit log. The reset itself is logged under your name.')
                    ->form(UserResource::resetPasswordForm())
                    ->action(function (array $data) use ($security) {
                        $security()->resetPassword(auth()->user(), $this->record, $data['password'], (bool) $data['sign_out'], $data['reason'] ?? null);
                        Notification::make()->title('Password reset')->success()->send();
                    }),
                Action::make('sign_out_everywhere')->label('Sign out of all devices')->icon('heroicon-o-arrow-right-start-on-rectangle')
                    ->requiresConfirmation()
                    ->action(function () use ($security) {
                        $count = $security()->terminateSessions(auth()->user(), $this->record);
                        Notification::make()->title("Ended {$count} session(s)")->success()->send();
                    }),
                Action::make('suspend')->label('Suspend account')->icon('heroicon-o-no-symbol')->color('danger')
                    ->visible(fn () => $this->record->status !== 'suspended' && ! auth()->user()->is($this->record))
                    ->form([Textarea::make('reason')->label('Reason (recorded in the audit log)')->required()])
                    ->action(function (array $data) use ($security) {
                        $security()->suspend(auth()->user(), $this->record, $data['reason']);
                        $this->record->refresh();
                        Notification::make()->title('Account suspended and signed out')->success()->send();
                    }),
                Action::make('reactivate')->label('Reactivate account')->icon('heroicon-o-check-circle')->color('success')
                    ->visible(fn () => $this->record->status === 'suspended')
                    ->form([Textarea::make('reason')->label('Reason (optional)')])
                    ->action(function (array $data) use ($security) {
                        $security()->reactivate(auth()->user(), $this->record, $data['reason'] ?? null);
                        $this->record->refresh();
                        Notification::make()->title('Account reactivated')->success()->send();
                    }),
            ])->label('Security')->icon('heroicon-o-shield-exclamation')->color('danger')->button()
                ->visible($isSuper),
        ];
    }

    public function infolist(Infolist $infolist): Infolist
    {
        $isSuper = fn () => auth()->user()->isSuperAdmin();

        return $infolist->schema([
            Section::make('Account')->columns(4)->schema([
                TextEntry::make('name'),
                TextEntry::make('email')->copyable(),
                TextEntry::make('phone')->placeholder('—'),
                TextEntry::make('status')->badge()->color(fn (string $state) => match ($state) {
                    'active' => 'success', 'suspended' => 'danger', default => 'warning',
                }),
                TextEntry::make('roles.name')->label('Role(s)')->badge(),
                TextEntry::make('branch.name')->label('Branch')->placeholder('— org-wide —'),
                TextEntry::make('manager.name')->label('Reports To')->placeholder('—'),
                TextEntry::make('created_at')->label('Account Created')->dateTime('d M Y'),
                TextEntry::make('caseload')->label('Case worker for')
                    ->state(fn (User $record) => \App\Models\FileCase::where('case_worker_id', $record->id)->active()->count().' active file(s)')
                    ->url(fn (User $record) => \App\Filament\Resources\FileCaseResource::getUrl('index', [
                        'activeTab' => 'active', 'tableFilters' => ['case_worker_id' => ['value' => $record->id]],
                    ])),
                TextEntry::make('task_time_30d')->label('Task time (30 days)')
                    ->state(fn (User $record) => \App\Models\TaskTimeEntry::human((int) (\App\Services\TaskTimer::secondsBy('user_id', now()->subDays(30))[$record->id] ?? 0)))
                    ->helperText('From task timers; paused time excluded'),
                TextEntry::make('running_task')->label('Working on now')
                    ->state(fn (User $record) => app(\App\Services\TaskTimer::class)->runningFor($record)?->task?->title)
                    ->placeholder('—'),
            ]),

            Section::make('Security')->icon('heroicon-o-lock-closed')->columns(4)
                ->description('Visible to super admins only.')
                ->visible($isSuper)
                ->schema([
                    TextEntry::make('last_login_at')->label('Last Sign-in')->dateTime('d M Y, H:i')->placeholder('Never')
                        ->helperText(fn (User $record) => $record->last_login_at?->diffForHumans()),
                    TextEntry::make('last_login_ip')->label('Last Sign-in IP')->placeholder('—'),
                    TextEntry::make('password_changed_at')->label('Password Last Changed')->dateTime('d M Y, H:i')->placeholder('Not since tracking began'),
                    TextEntry::make('active_sessions')->label('Active Sessions')
                        ->state(fn (User $record) => $record->activeSessions()->count()),
                    ViewEntry::make('sessions')->hiddenLabel()->columnSpanFull()
                        ->view('filament.infolists.user-sessions'),
                ]),

            Section::make('Activity by this user')->icon('heroicon-o-clipboard-document-list')
                ->description('Everything this person did in the system. Read-only — entries cannot be edited or deleted.')
                ->collapsible()
                ->visible($isSuper)
                ->schema([
                    ViewEntry::make('done_by')->hiddenLabel()->view('filament.infolists.audit-trail', ['source' => 'causer']),
                ]),

            Section::make('Changes to this account')->icon('heroicon-o-shield-check')
                ->description('Profile edits, password resets, suspensions and sign-ins — with who performed each.')
                ->collapsible()->collapsed()
                ->visible($isSuper)
                ->schema([
                    ViewEntry::make('done_to')->hiddenLabel()->view('filament.infolists.audit-trail', ['source' => 'subject']),
                ]),
        ]);
    }
}
