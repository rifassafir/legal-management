<?php

namespace App\Filament\Resources;

use App\Filament\Resources\LeaveRequestResource\Pages;
use App\Models\LeaveRequest;
use App\Models\LeaveRequestApproval;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\LeaveService;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Section as FormSection;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

class LeaveRequestResource extends Resource
{
    protected static ?string $model = LeaveRequest::class;

    protected static ?string $navigationIcon = 'heroicon-o-calendar';

    protected static ?string $navigationGroup = 'Leave';

    protected static ?string $navigationLabel = 'Leave Requests';

    protected static ?int $navigationSort = 1;

    protected static function service(): LeaveService
    {
        return app(LeaveService::class);
    }

    /**
     * What you can see: your own requests, anything waiting on you or that
     * you've acted on, and — with staff.manage — your team (branch-limited
     * for scoped sub-admins).
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with(['user.roles', 'leaveType', 'approvals']);
        $me = auth()->user();

        if ($me->hasEffectivePermission('staff.manage')) {
            return $me->isScoped()
                ? $query->where(fn (Builder $q) => $q->where('user_id', $me->id)
                    ->orWhereHas('user', fn (Builder $u) => $u->whereIn('branch_id', $me->scopedBranchIds())))
                : $query;
        }

        return $query->where(fn (Builder $q) => $q
            ->where('user_id', $me->id)
            ->orWhere(fn (Builder $q) => $q->awaitingActionBy($me))
            ->orWhereHas('approvals', fn (Builder $a) => $a->where('acted_by', $me->id)));
    }

    public static function getNavigationBadge(): ?string
    {
        $count = LeaveRequest::query()->awaitingActionBy(auth()->user())->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Leave requests waiting on your approval';
    }

    // ── Apply form ────────────────────────────────────────────────────

    public static function form(Form $form): Form
    {
        $canApplyForOthers = fn () => auth()->user()->hasEffectivePermission('staff.manage');
        $applicant = fn (Get $get) => User::find($get('user_id')) ?? auth()->user();
        $type = fn (Get $get) => LeaveType::find($get('leave_type_id'));

        return $form->schema([
            FormSection::make()->columns(2)->schema([
                Select::make('user_id')->label('Apply for')
                    ->options(fn () => User::staff()->where('status', 'active')
                        ->when(auth()->user()->isScoped(), fn (Builder $q) => $q->whereIn('branch_id', auth()->user()->scopedBranchIds()))
                        ->orderBy('name')->pluck('name', 'id'))
                    ->default(fn () => auth()->id())
                    ->searchable()->live()
                    ->visible($canApplyForOthers)
                    ->columnSpanFull(),

                Select::make('leave_type_id')->label('Leave type')->required()->live()
                    ->options(function (Get $get) use ($applicant) {
                        $user = $applicant($get);

                        return static::service()->balances($user)->mapWithKeys(fn (array $b) => [
                            $b['type']->id => $b['type']->name.' — '.($b['available'] === null
                                ? 'unpaid'
                                : static::fmt($b['available']).' of '.static::fmt($b['entitled']).' days left'),
                        ]);
                    }),

                Select::make('day_portion')->label('Duration')
                    ->options(LeaveRequest::PORTIONS)->default('full')->required()->live()
                    ->visible(fn (Get $get) => $type($get)?->allow_half_day && $get('start_date') && $get('start_date') === ($get('end_date') ?: $get('start_date')))
                    ->helperText('Half days apply to a single date.'),

                DatePicker::make('start_date')->label('From')->required()->native(false)->default(today())->live()
                    ->afterStateUpdated(function (Get $get, \Filament\Forms\Set $set, ?string $state) {
                        if ($state && (! $get('end_date') || $get('end_date') < $state)) {
                            $set('end_date', $state);
                        }
                    }),
                DatePicker::make('end_date')->label('To')->required()->native(false)->default(today())->live()
                    ->minDate(fn (Get $get) => $get('start_date')),

                Textarea::make('reason')->rows(3)->columnSpanFull()
                    ->required(fn (Get $get) => (bool) $type($get)?->requires_reason),

                Placeholder::make('summary')->hiddenLabel()->columnSpanFull()
                    ->content(fn (Get $get) => static::summary($applicant($get), $type($get), $get('start_date'), $get('end_date'), $get('day_portion') ?: 'full')),
            ]),
        ]);
    }

    /** Live "3 working days · 9 left after this · goes to: Kavya Manager". */
    protected static function summary(User $user, ?LeaveType $type, ?string $start, ?string $end, string $portion): HtmlString
    {
        $lines = [];

        if ($type && $start) {
            $s = Carbon::parse($start);
            $e = Carbon::parse($end ?: $start);
            $portion = $s->isSameDay($e) ? $portion : 'full';
            $days = static::service()->countDays($s, $e, $portion);
            $lines[] = '<strong>'.static::fmt($days).' working day'.($days == 1 ? '' : 's').'</strong> (weekly offs excluded)';

            if ($type->is_paid) {
                $b = static::service()->balance($user, $type, $s->year);
                $after = $b['available'] - $days;
                $lines[] = $after < 0
                    ? '<span style="color:rgb(220 38 38)">Only '.static::fmt($b['available']).' day(s) available — reduce the dates or choose Loss of Pay.</span>'
                    : static::fmt($after).' day(s) of '.e($type->name).' left after this';
            }
        }

        $chain = static::service()->planChain($user)->map(function (LeaveRequestApproval $row) use ($user) {
            $people = static::service()->resolveApprovers($row, $user)->pluck('name');

            return 'Level '.$row->level.': '.e($people->isEmpty() ? 'Administrator' : $people->take(3)->implode(' / ').($people->count() > 3 ? ' …' : ''));
        });
        $lines[] = 'Approval: '.$chain->implode(' → ');

        return new HtmlString('<div class="text-sm text-gray-600 dark:text-gray-300 space-y-1">'.implode('<br>', $lines).'</div>');
    }

    public static function fmt(?float $n): string
    {
        return $n === null ? '—' : rtrim(rtrim(number_format($n, 1), '0'), '.');
    }

    // ── List ──────────────────────────────────────────────────────────

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('user.name')->label('Employee')->searchable()->sortable()
                    ->description(fn (LeaveRequest $r) => str_replace('_', ' ', $r->user->roles->first()?->name ?? '')),
                TextColumn::make('leaveType.name')->label('Type')->badge()
                    ->color(fn (LeaveRequest $r) => $r->leaveType->color),
                TextColumn::make('start_date')->label('Dates')->sortable()
                    ->formatStateUsing(fn (LeaveRequest $r) => $r->periodLabel()),
                TextColumn::make('days')->formatStateUsing(fn ($state) => static::fmt((float) $state)),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (string $state) => LeaveRequest::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => static::statusColor($state))
                    ->description(fn (LeaveRequest $r) => $r->cancellation_requested_at ? '↩ Cancellation requested' : null),
                TextColumn::make('waiting_on')->label('Waiting On')
                    ->state(function (LeaveRequest $r) {
                        if ($r->status !== 'pending') {
                            return null;
                        }
                        $level = $r->approvals->firstWhere('status', 'pending');

                        return $level ? $level->approverLabel() : null;
                    })
                    ->description(fn (LeaveRequest $r) => $r->status === 'pending' && $r->approvals->count() > 1
                        ? "Level {$r->current_level} of {$r->approvals->count()}" : null)
                    ->placeholder('—'),
                TextColumn::make('created_at')->label('Applied')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('leave_type_id')->label('Type')->relationship('leaveType', 'name'),
                SelectFilter::make('status')->options(LeaveRequest::STATUSES),
            ])
            ->actions([
                static::approveAction(),
                static::rejectAction(),
                static::cancelAction(),
                static::requestCancellationAction(),
                static::approveCancellationAction(),
                static::rejectCancellationAction(),
                ViewAction::make()->iconButton(),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function statusColor(string $status): string
    {
        return match ($status) {
            'approved' => 'success', 'rejected' => 'danger', 'pending' => 'warning', default => 'gray',
        };
    }

    public static function approveAction(): Action
    {
        return Action::make('approve')->icon('heroicon-o-check')->color('success')
            ->visible(fn (LeaveRequest $record) => static::service()->canAct(auth()->user(), $record))
            ->modalHeading(fn (LeaveRequest $record) => "Approve {$record->user->name}'s leave")
            ->modalDescription(fn (LeaveRequest $record) => "{$record->leaveType->name} · {$record->periodLabel()} · ".static::fmt($record->days).' day(s)')
            ->form([Textarea::make('comment')->label('Comment (optional)')->rows(2)])
            ->action(function (LeaveRequest $record, array $data) {
                $result = static::service()->approve($record, auth()->user(), $data['comment'] ?? null);
                Notification::make()->success()
                    ->title($result->status === 'approved' ? 'Leave approved' : 'Approved — sent to level '.$result->current_level)
                    ->send();
            });
    }

    public static function rejectAction(): Action
    {
        return Action::make('reject')->icon('heroicon-o-x-mark')->color('danger')
            ->visible(fn (LeaveRequest $record) => static::service()->canAct(auth()->user(), $record))
            ->modalHeading(fn (LeaveRequest $record) => "Reject {$record->user->name}'s leave")
            ->form([Textarea::make('comment')->label('Reason (sent to the employee)')->required()->rows(2)])
            ->action(function (LeaveRequest $record, array $data) {
                static::service()->reject($record, auth()->user(), $data['comment']);
                Notification::make()->title('Leave rejected')->warning()->send();
            });
    }

    public static function cancelAction(): Action
    {
        return Action::make('cancel_leave')->label('Cancel')->icon('heroicon-o-no-symbol')->color('gray')
            ->visible(fn (LeaveRequest $record) => static::service()->canCancel(auth()->user(), $record))
            ->requiresConfirmation()
            ->modalHeading('Cancel this leave?')
            ->form([Textarea::make('reason')->label('Reason (optional)')->rows(2)])
            ->action(function (LeaveRequest $record, array $data) {
                static::service()->cancel($record, auth()->user(), $data['reason'] ?? null);
                Notification::make()->title('Leave cancelled')->success()->send();
            });
    }

    public static function requestCancellationAction(): Action
    {
        return Action::make('request_cancellation')->label('Request cancellation')->icon('heroicon-o-arrow-uturn-left')->color('gray')
            ->visible(fn (LeaveRequest $record) => static::service()->canRequestCancellation(auth()->user(), $record))
            ->modalDescription(fn (LeaveRequest $record) => 'The self-cancel cutoff ('
                .static::service()->cancelCutoff($record)->format('d M Y, H:i')
                .') has passed, so your approver decides. If the leave has already begun, the days taken stay as leave.')
            ->form([Textarea::make('reason')->label('Why do you need to cancel?')->required()->rows(2)])
            ->action(function (LeaveRequest $record, array $data) {
                static::service()->requestCancellation($record, auth()->user(), $data['reason']);
                Notification::make()->title('Cancellation requested — your approver has been notified')->success()->send();
            });
    }

    public static function approveCancellationAction(): Action
    {
        return Action::make('approve_cancellation')->label('Accept cancellation')->icon('heroicon-o-check')->color('success')
            ->visible(fn (LeaveRequest $record) => static::service()->canReviewCancellation(auth()->user(), $record))
            ->modalHeading(fn (LeaveRequest $record) => "Cancel {$record->user->name}'s leave?")
            ->modalDescription(fn (LeaveRequest $record) => '“'.$record->cancellation_reason.'”  '
                .($record->status === 'approved' && today()->gt($record->start_date)
                    ? 'The leave has started: days already taken stay as leave; from today on is released.'
                    : 'The whole leave will be cancelled and the days returned to the balance.'))
            ->form([Textarea::make('comment')->label('Comment (optional)')->rows(2)])
            ->action(function (LeaveRequest $record, array $data) {
                $r = static::service()->approveCancellation($record, auth()->user(), $data['comment'] ?? null);
                Notification::make()->success()->title($r->status === 'cancelled' ? 'Leave cancelled' : 'Leave ended early — now until '.$r->end_date->format('d M'))->send();
            });
    }

    public static function rejectCancellationAction(): Action
    {
        return Action::make('reject_cancellation')->label('Decline cancellation')->icon('heroicon-o-x-mark')->color('danger')
            ->visible(fn (LeaveRequest $record) => static::service()->canReviewCancellation(auth()->user(), $record))
            ->form([Textarea::make('comment')->label('Reason (sent to the employee)')->required()->rows(2)])
            ->action(function (LeaveRequest $record, array $data) {
                static::service()->rejectCancellation($record, auth()->user(), $data['comment']);
                Notification::make()->title('Cancellation request declined')->warning()->send();
            });
    }

    // ── Detail ────────────────────────────────────────────────────────

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Section::make('Request')->columns(4)->schema([
                TextEntry::make('user.name')->label('Employee'),
                TextEntry::make('leaveType.name')->label('Type')->badge()->color(fn (LeaveRequest $r) => $r->leaveType->color),
                TextEntry::make('period')->label('Dates')->state(fn (LeaveRequest $r) => $r->periodLabel()),
                TextEntry::make('days')->formatStateUsing(fn ($state) => static::fmt((float) $state).' working day(s)'),
                TextEntry::make('status')->badge()
                    ->formatStateUsing(fn (string $state) => LeaveRequest::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => static::statusColor($state)),
                TextEntry::make('created_at')->label('Applied')->dateTime('d M Y, H:i'),
                TextEntry::make('decided_at')->label('Decided')->dateTime('d M Y, H:i')->placeholder('—'),
                TextEntry::make('rule.name')->label('Approval rule')->placeholder('Default (reporting manager)'),
                TextEntry::make('reason')->columnSpanFull()->placeholder('—'),
                TextEntry::make('cancellation_reason')->label('Cancellation requested')->columnSpanFull()->color('warning')
                    ->visible(fn (LeaveRequest $r) => $r->cancellation_requested_at !== null)
                    ->helperText(fn (LeaveRequest $r) => $r->cancellation_requested_at?->format('d M Y, H:i')),
                TextEntry::make('cutoff')->label('Self-cancel until')
                    ->state(fn (LeaveRequest $r) => static::service()->cancelCutoff($r)->format('d M Y, H:i'))
                    ->visible(fn (LeaveRequest $r) => in_array($r->status, ['pending', 'approved'], true)),
                TextEntry::make('balance')->label('Balance')->columnSpanFull()
                    ->state(function (LeaveRequest $r) {
                        $b = static::service()->balance($r->user, $r->leaveType, $r->start_date->year);

                        return $b['entitled'] === null
                            ? 'Unpaid leave — no balance applies'
                            : sprintf('%s of %s days left in %d (%s used, %s pending)',
                                static::fmt($b['available']), static::fmt($b['entitled']), $r->start_date->year,
                                static::fmt($b['used']), static::fmt($b['pending']));
                    }),
            ]),

            Section::make('Approval chain')->schema([
                RepeatableEntry::make('approvals')->hiddenLabel()->contained(false)->columns(5)->schema([
                    TextEntry::make('level')->formatStateUsing(fn ($state) => 'Level '.$state),
                    TextEntry::make('approver')->label('Approver')->state(fn (LeaveRequestApproval $record) => $record->approverLabel()),
                    TextEntry::make('status')->badge()->color(fn (string $state) => match ($state) {
                        'approved' => 'success', 'rejected' => 'danger', 'pending' => 'warning', default => 'gray',
                    })->formatStateUsing(fn (string $state) => $state === 'waiting' ? 'Not reached' : ucfirst($state)),
                    TextEntry::make('actor.name')->label('By')->placeholder('—')
                        ->helperText(fn (LeaveRequestApproval $record) => $record->acted_at?->format('d M Y, H:i')),
                    TextEntry::make('comment')->placeholder('—')
                        ->helperText(fn (LeaveRequestApproval $record) => $record->was_override ? 'Super-admin override' : null),
                ]),
            ]),

            Section::make('Activity')->collapsible()->collapsed()->schema([
                ViewEntry::make('audit')->hiddenLabel()->view('filament.infolists.audit-trail', ['source' => 'subject']),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLeaveRequests::route('/'),
            'create' => Pages\CreateLeaveRequest::route('/apply'),
            'view' => Pages\ViewLeaveRequest::route('/{record}'),
        ];
    }
}
