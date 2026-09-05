<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Models\Branch;
use App\Models\User;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-user-group';

    protected static ?string $navigationGroup = 'People';

    protected static ?string $navigationLabel = 'Staff & Admins';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Section::make('Account')->columns(2)->schema([
                TextInput::make('name')->required(),
                TextInput::make('email')->email()->required()->unique(ignoreRecord: true),
                TextInput::make('phone'),
                TextInput::make('password')->password()->dehydrated(fn ($state) => filled($state))
                    ->required(fn (string $context) => $context === 'create'),
            ]),
            Section::make('Role, Branch & Delegation')
                ->description('Assign a role (bundle of permissions) and, for a delegated Sub-Admin, the branch they may manage. This is exactly the dynamic RBAC model from the architecture blueprint — no new code is needed to add a role here.')
                ->columns(2)
                ->schema([
                    Select::make('roles')->relationship('roles', 'name')->multiple()->preload()->required(),
                    Select::make('branch_id')->label('Branch / Scope')->options(fn () => Branch::pluck('name', 'id'))->searchable(),
                    Select::make('reports_to_id')->label('Reports To')->relationship('manager', 'name')->searchable(),
                    Select::make('status')->options(['active' => 'Active', 'invited' => 'Invited', 'suspended' => 'Suspended'])->default('active'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('email')->searchable(),
                TextColumn::make('roles.name')->badge()->label('Role(s)'),
                TextColumn::make('branch.name')->label('Branch')->placeholder('— org-wide —'),
                TextColumn::make('status')->badge()->color(fn (string $state) => match ($state) {
                    'active' => 'success', 'suspended' => 'danger', default => 'warning',
                }),
            ])
            ->filters([
                SelectFilter::make('roles')->relationship('roles', 'name'),
            ])
            ->actions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
