<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AuditLogResource\Pages;
use App\Models\User;
use App\Services\AuditTrail;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Activity;

/**
 * Org-wide audit log for super admins. Strictly read-only: no create, edit
 * or delete — not even for admins — so the accountability trail can't be
 * rewritten from the panel.
 */
class AuditLogResource extends Resource
{
    protected static ?string $model = Activity::class;

    protected static ?string $navigationIcon = 'heroicon-o-shield-check';

    protected static ?string $navigationGroup = 'Security';

    protected static ?string $navigationLabel = 'Audit Log';

    protected static ?string $modelLabel = 'Audit Entry';

    protected static ?string $slug = 'audit-log';

    public static function canViewAny(): bool
    {
        return auth()->user()?->isSuperAdmin() ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['causer', 'subject']))
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime('d M Y, H:i:s')->sortable()
                    ->description(fn (Activity $r) => $r->created_at->diffForHumans()),
                TextColumn::make('causer.name')->label('By')->placeholder('System / guest')
                    ->searchable(),
                TextColumn::make('description')->label('Action')->wrap()
                    ->formatStateUsing(fn (Activity $r) => AuditTrail::headline($r))
                    ->searchable(),
                TextColumn::make('subject')->label('Record')->wrap()
                    ->state(fn (Activity $r) => AuditTrail::subjectLabel($r)),
                TextColumn::make('log_name')->label('Area')->badge()->color(fn (?string $state) => match ($state) {
                    'security' => 'danger', 'workflow' => 'warning', 'task' => 'info', default => 'gray',
                }),
                TextColumn::make('ip')->label('IP')->fontFamily('mono')->toggleable(isToggledHiddenByDefault: true)
                    ->state(fn (Activity $r) => $r->properties['ip'] ?? null)->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('causer_id')->label('Performed by')
                    ->options(fn () => User::orderBy('name')->pluck('name', 'id'))->searchable()
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $id) => $q
                        ->where('causer_type', (new User)->getMorphClass())->where('causer_id', $id))),
                SelectFilter::make('log_name')->label('Area')->options([
                    'file_case' => 'Files', 'workflow' => 'Workflow & approvals', 'task' => 'Tasks',
                    'appointment' => 'Appointments', 'document' => 'Documents', 'user' => 'User accounts',
                    'security' => 'Security (sign-ins, resets)',
                ]),
                SelectFilter::make('event')->options([
                    'login' => 'Sign-in', 'login_failed' => 'Failed sign-in', 'logout' => 'Sign-out',
                    'password_changed' => 'Password changed', 'sessions_terminated' => 'Sessions ended',
                    'account_suspended' => 'Suspended', 'account_reactivated' => 'Reactivated',
                    'stage_moved' => 'Stage moved', 'created' => 'Created', 'updated' => 'Updated', 'deleted' => 'Deleted',
                ]),
                Filter::make('created_at')->form([
                    DatePicker::make('from'),
                    DatePicker::make('until'),
                ])->query(fn (Builder $query, array $data) => $query
                    ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
                    ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))),
            ])
            ->actions([
                Action::make('details')->icon('heroicon-o-eye')->color('gray')
                    ->modalHeading(fn (Activity $r) => AuditTrail::headline($r))
                    ->modalContent(fn (Activity $r) => view('filament.infolists.activity-details', ['activity' => $r]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close'),
            ])
            ->recordAction('details')
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAuditLogs::route('/'),
        ];
    }
}
