<?php

namespace App\Filament\Resources;

use App\Filament\Resources\LeaveApprovalRuleResource\Pages;
use App\Models\LeaveApprovalRule;
use App\Models\LeaveApprovalStep;
use App\Models\User;
use App\Services\LeaveService;
use Closure;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Spatie\Permission\Models\Role;

/**
 * Setup: who approves leave, as a multi-level chain.
 *
 * A rule targets everyone, one ROLE, or one INDIVIDUAL. For any employee the
 * most specific active rule wins (individual > role > everyone); with no
 * rule at all, their reporting manager approves. Each level can be the
 * reporting manager, anyone holding a role, or a named person; a level
 * nobody can fill falls back to the administrators.
 */
class LeaveApprovalRuleResource extends Resource
{
    protected static ?string $model = LeaveApprovalRule::class;

    protected static ?string $navigationIcon = 'heroicon-o-arrows-right-left';

    protected static ?string $navigationGroup = 'Leave';

    protected static ?string $navigationLabel = 'Leave Approval Rules';

    protected static ?int $navigationSort = 3;

    public static function canViewAny(): bool
    {
        return auth()->user()?->hasEffectivePermission('staff.manage') ?? false;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Section::make('Who this rule covers')->columns(2)->schema([
                TextInput::make('name')->required()->maxLength(100)->placeholder('e.g. Paralegals — two-level approval')->columnSpanFull(),
                Radio::make('applies_to')->label('Applies to')
                    ->options(['everyone' => 'Everyone (default)', 'role' => 'A role', 'user' => 'An individual'])
                    ->default('role')->inline()->live()->required()->columnSpanFull()
                    ->rule(fn (Get $get, ?LeaveApprovalRule $record) => static::oneActiveRulePerTarget($get, $record)),
                Select::make('role_id')->label('Role')
                    ->options(fn () => Role::where('name', '!=', 'client')->orderBy('name')->pluck('name', 'id'))
                    ->visible(fn (Get $get) => $get('applies_to') === 'role')
                    ->required(fn (Get $get) => $get('applies_to') === 'role'),
                Select::make('user_id')->label('Person')
                    ->options(fn () => User::staff()->orderBy('name')->pluck('name', 'id'))->searchable()
                    ->visible(fn (Get $get) => $get('applies_to') === 'user')
                    ->required(fn (Get $get) => $get('applies_to') === 'user'),
                Toggle::make('is_active')->default(true)->inline(false),
            ]),

            Section::make('Approval chain')
                ->description('Levels are approved in order; a rejection at any level ends the request. Drag to reorder.')
                ->schema([
                    Repeater::make('steps')->hiddenLabel()
                        ->relationship()
                        ->orderColumn('level')
                        ->reorderable()
                        ->minItems(1)->maxItems(5)
                        ->defaultItems(1)
                        ->addActionLabel('Add approval level')
                        ->itemLabel(fn (array $state): string => match ($state['approver_type'] ?? null) {
                            'role' => 'Anyone with role: '.(Role::find($state['approver_role_id'] ?? null)?->name ?? '…'),
                            'user' => 'Person: '.(User::find($state['approver_user_id'] ?? null)?->name ?? '…'),
                            default => 'Reporting manager',
                        })
                        ->columns(2)
                        ->schema([
                            Select::make('approver_type')->label('Approved by')
                                ->options(LeaveApprovalStep::APPROVER_TYPES)
                                ->default('reporting_manager')->required()->live(),
                            Select::make('approver_role_id')->label('Role')
                                ->options(fn () => Role::where('name', '!=', 'client')->orderBy('name')->pluck('name', 'id'))
                                ->visible(fn (Get $get) => $get('approver_type') === 'role')
                                ->required(fn (Get $get) => $get('approver_type') === 'role'),
                            Select::make('approver_user_id')->label('Person')
                                ->options(fn () => User::staff()->where('status', 'active')->orderBy('name')->pluck('name', 'id'))->searchable()
                                ->visible(fn (Get $get) => $get('approver_type') === 'user')
                                ->required(fn (Get $get) => $get('approver_type') === 'user'),
                        ]),
                ]),
        ]);
    }

    /** Only one ACTIVE rule may target everyone / a given role / a given person. */
    protected static function oneActiveRulePerTarget(Get $get, ?LeaveApprovalRule $record): Closure
    {
        return function (string $attribute, $value, Closure $fail) use ($get, $record) {
            if (! $get('is_active')) {
                return;
            }

            $clash = LeaveApprovalRule::where('is_active', true)->where('applies_to', $value)
                ->when($value === 'role', fn ($q) => $q->where('role_id', $get('role_id')))
                ->when($value === 'user', fn ($q) => $q->where('user_id', $get('user_id')))
                ->when($record, fn ($q) => $q->whereKeyNot($record->id))
                ->first();

            if ($clash) {
                $fail("\"{$clash->name}\" already covers this. Edit or deactivate it instead.");
            }
        };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['steps.approverRole', 'steps.approverUser', 'role', 'user']))
            ->description('Most specific active rule wins: individual → role → everyone. No rule? The reporting manager approves.')
            ->columns([
                TextColumn::make('name')->weight('medium'),
                TextColumn::make('target')->label('Applies to')->badge()
                    ->state(fn (LeaveApprovalRule $r) => $r->targetLabel())
                    ->color(fn (LeaveApprovalRule $r) => match ($r->applies_to) {
                        'user' => 'warning', 'role' => 'info', default => 'gray',
                    }),
                TextColumn::make('chain')->label('Approval chain')->wrap()
                    ->state(fn (LeaveApprovalRule $r) => $r->steps->values()->map(fn (LeaveApprovalStep $s, $i) => ($i + 1).'. '.match ($s->approver_type) {
                        'role' => 'Any '.str_replace('_', ' ', $s->approverRole?->name ?? '?'),
                        'user' => $s->approverUser?->name ?? '?',
                        default => 'Reporting manager',
                    })->implode(' → ')),
                IconColumn::make('is_active')->boolean()->label('Active'),
            ])
            ->headerActions([
                \Filament\Tables\Actions\Action::make('check_routing')->label('Check routing')->icon('heroicon-o-magnifying-glass')
                    ->form([
                        Select::make('user_id')->label('Employee')
                            ->options(fn () => User::staff()->orderBy('name')->pluck('name', 'id'))->searchable()->required(),
                    ])
                    ->action(function (array $data) {
                        $user = User::findOrFail($data['user_id']);
                        $service = app(LeaveService::class);
                        $rule = $service->ruleFor($user);
                        $chain = $service->planChain($user)->map(fn ($row) => "Level {$row->level}: "
                            .($service->resolveApprovers($row, $user)->pluck('name')->implode(' / ') ?: 'Administrator'));

                        Notification::make()->info()->persistent()
                            ->title("Leave for {$user->name}")
                            ->body(($rule ? "Rule: {$rule->name}" : 'No rule — reporting manager').'<br>'.$chain->implode('<br>'))
                            ->send();
                    }),
            ])
            ->actions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLeaveApprovalRules::route('/'),
            'create' => Pages\CreateLeaveApprovalRule::route('/create'),
            'edit' => Pages\EditLeaveApprovalRule::route('/{record}/edit'),
        ];
    }
}
