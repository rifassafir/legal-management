<?php

namespace App\Filament\Resources;

use App\Filament\Resources\StaffAttendanceResource\Pages;
use App\Models\StaffAttendance;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Read-mostly oversight table for Admin/Manager: everyone's punch records,
 * work mode, and hours — the same picture the reference app's static
 * "Staff & Attendance" screen showed, but sourced from real StaffAttendance
 * rows created by each person's own My Attendance punch clock.
 */
class StaffAttendanceResource extends Resource
{
    protected static ?string $model = StaffAttendance::class;

    protected static ?string $navigationIcon = 'heroicon-o-clock';

    protected static ?string $navigationGroup = 'People';

    protected static ?string $navigationLabel = 'Staff Attendance (All)';

    protected static ?string $modelLabel = 'Attendance Record';

    public static function shouldRegisterNavigation(): bool
    {
        return auth()->user()?->hasEffectivePermission('staff.manage') ?? false;
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        if (\Illuminate\Support\Facades\Schema::hasTable('staff_attendance_breaks')) {
            $query->with('breaks');
        }
        $user = auth()->user();

        if ($user->isScoped()) {
            $query->whereHas('user', fn ($q) => $q->whereIn('branch_id', $user->scopedBranchIds()));
        }

        return $query;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('user.name')->label('Staff')->searchable(),
                TextColumn::make('user.roles.name')->label('Role')->badge(),
                TextColumn::make('work_date')->date('d M Y')->sortable(),
                TextColumn::make('work_mode')->badge()->formatStateUsing(fn (string $state) => strtoupper($state))
                    ->color(fn (string $state) => match ($state) {
                        'office' => 'success', 'wfh' => 'info', default => 'warning',
                    }),
                TextColumn::make('clock_in')->time('H:i')->label('In')->placeholder('—'),
                TextColumn::make('clock_out')->time('H:i')->label('Out')->placeholder('—'),
                TextColumn::make('break_minutes')->label('Breaks')
                    ->formatStateUsing(fn (?int $state) => StaffAttendance::formatMinutes($state))
                    ->tooltip(fn (StaffAttendance $record): string => $record->break_times_label),
                TextColumn::make('worked_minutes')->label('Hours')
                    ->formatStateUsing(fn (?int $state) => StaffAttendance::formatMinutes($state)),
                TextColumn::make('clock_in_label')->label('Location')->placeholder('—')->toggleable(),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (string $state) => StaffAttendance::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        'present' => 'success', 'late' => 'warning', 'half_day' => 'gray', 'on_leave' => 'info', default => 'danger',
                    })
                    ->description(fn (StaffAttendance $record) => $record->leave_request_id ? $record->leaveRequest?->leaveType?->name : null),
            ])
            ->filters([
                SelectFilter::make('work_mode')->options(['office' => 'Office', 'wfh' => 'WFH', 'field' => 'Field']),
                SelectFilter::make('status')->options(StaffAttendance::STATUSES),
                Filter::make('work_date')->form([
                    \Filament\Forms\Components\DatePicker::make('from'),
                    \Filament\Forms\Components\DatePicker::make('until'),
                ])->query(function (Builder $query, array $data) {
                    return $query
                        ->when($data['from'], fn ($q, $d) => $q->whereDate('work_date', '>=', $d))
                        ->when($data['until'], fn ($q, $d) => $q->whereDate('work_date', '<=', $d));
                }),
            ])
            ->defaultSort('work_date', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListStaffAttendances::route('/'),
        ];
    }
}
