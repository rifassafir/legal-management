<?php

namespace App\Filament\Resources;

use App\Filament\Resources\LeaveTypeResource\Pages;
use App\Filament\Resources\LeaveTypeResource\RelationManagers\EntitlementsRelationManager;
use App\Models\LeaveType;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Setup: leave types and how many days each person gets. The type's
 * default applies to everyone; the Allowances tab overrides it for a whole
 * ROLE or for an INDIVIDUAL (individual wins over role).
 */
class LeaveTypeResource extends Resource
{
    protected static ?string $model = LeaveType::class;

    protected static ?string $navigationIcon = 'heroicon-o-adjustments-vertical';

    protected static ?string $navigationGroup = 'Leave';

    protected static ?string $navigationLabel = 'Leave Types & Allowances';

    protected static ?int $navigationSort = 2;

    public static function canViewAny(): bool
    {
        return auth()->user()?->hasEffectivePermission('staff.manage') ?? false;
    }

    public static function canDelete(Model $record): bool
    {
        // Types with history are deactivated, never deleted.
        return static::canViewAny() && ! $record->requests()->exists();
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Section::make()->columns(3)->schema([
                TextInput::make('name')->required()->maxLength(60)->placeholder('e.g. Casual Leave'),
                TextInput::make('code')->required()->maxLength(10)->unique(ignoreRecord: true)->placeholder('CL'),
                Select::make('color')->options([
                    'primary' => 'Green', 'info' => 'Blue', 'warning' => 'Amber', 'danger' => 'Red', 'gray' => 'Gray',
                ])->default('primary')->required(),
                TextInput::make('default_days_per_year')->label('Default days per year')->numeric()->minValue(0)->step(0.5)
                    ->required()->default(12)
                    ->helperText('Applies to everyone without a role or individual allowance.'),
                Toggle::make('is_paid')->label('Paid (counts against a balance)')->default(true)->inline(false)
                    ->helperText('Turn off for Loss of Pay — no balance limit.'),
                Toggle::make('allow_half_day')->label('Half days allowed')->default(true)->inline(false),
                Toggle::make('requires_reason')->label('Reason required')->inline(false),
                Toggle::make('is_active')->label('Active')->default(true)->inline(false),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->weight('medium')->description(fn (LeaveType $r) => $r->code),
                TextColumn::make('default_days_per_year')->label('Default / year')
                    ->formatStateUsing(fn ($state, LeaveType $r) => $r->is_paid ? LeaveRequestResource::fmt((float) $state).' days' : 'Unpaid'),
                TextColumn::make('entitlements_count')->counts('entitlements')->label('Overrides')
                    ->formatStateUsing(fn ($state) => $state ? $state.' role / individual' : '—'),
                IconColumn::make('allow_half_day')->boolean()->label('Half day'),
                IconColumn::make('is_active')->boolean()->label('Active'),
            ])
            ->actions([EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [EntitlementsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLeaveTypes::route('/'),
            'create' => Pages\CreateLeaveType::route('/create'),
            'edit' => Pages\EditLeaveType::route('/{record}/edit'),
        ];
    }
}
