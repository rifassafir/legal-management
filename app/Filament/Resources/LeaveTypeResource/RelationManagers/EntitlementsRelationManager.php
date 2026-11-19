<?php

namespace App\Filament\Resources\LeaveTypeResource\RelationManagers;

use App\Filament\Resources\LeaveRequestResource;
use App\Models\LeaveEntitlement;
use App\Models\User;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Actions\CreateAction;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;
use Spatie\Permission\Models\Role;

/** Role-based or individual allowance overrides for one leave type. */
class EntitlementsRelationManager extends RelationManager
{
    protected static string $relationship = 'entitlements';

    protected static ?string $title = 'Allowances (role / individual)';

    public function form(Form $form): Form
    {
        return $form->columns(2)->schema([
            Radio::make('applies_to')->label('Set allowance for')
                ->options(['role' => 'Everyone in a role', 'user' => 'One individual'])
                ->default('role')->inline()->live()->required()->columnSpanFull(),
            Select::make('role_id')->label('Role')
                ->options(fn () => Role::where('name', '!=', 'client')->orderBy('name')->pluck('name', 'id'))
                ->visible(fn (Get $get) => $get('applies_to') === 'role')
                ->required(fn (Get $get) => $get('applies_to') === 'role')
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule
                    ->where('leave_type_id', $this->getOwnerRecord()->id)->where('applies_to', 'role'))
                ->validationMessages(['unique' => 'This role already has an allowance for this leave type.']),
            Select::make('user_id')->label('Person')
                ->options(fn () => User::staff()->orderBy('name')->pluck('name', 'id'))->searchable()
                ->visible(fn (Get $get) => $get('applies_to') === 'user')
                ->required(fn (Get $get) => $get('applies_to') === 'user')
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule
                    ->where('leave_type_id', $this->getOwnerRecord()->id)->where('applies_to', 'user'))
                ->validationMessages(['unique' => 'This person already has an allowance for this leave type.']),
            TextInput::make('days_per_year')->label('Days per year')->numeric()->minValue(0)->step(0.5)->required(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->description(fn () => 'Default for everyone else: '.LeaveRequestResource::fmt($this->getOwnerRecord()->default_days_per_year).' days. An individual allowance overrides a role allowance.')
            ->columns([
                TextColumn::make('applies_to')->label('Type')->badge()
                    ->formatStateUsing(fn (string $state) => $state === 'role' ? 'Role' : 'Individual')
                    ->color(fn (string $state) => $state === 'role' ? 'info' : 'warning'),
                TextColumn::make('target')->label('Applies to')
                    ->state(fn (LeaveEntitlement $r) => $r->applies_to === 'role'
                        ? str_replace('_', ' ', $r->role?->name ?? '—')
                        : ($r->user?->name ?? '—')),
                TextColumn::make('days_per_year')->label('Days / year')
                    ->formatStateUsing(fn ($state) => LeaveRequestResource::fmt((float) $state)),
            ])
            ->headerActions([CreateAction::make()->label('Add allowance')])
            ->actions([EditAction::make(), DeleteAction::make()]);
    }

    public function isReadOnly(): bool
    {
        return false;
    }
}
