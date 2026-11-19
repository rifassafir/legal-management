<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ClientResource\Pages;
use App\Filament\Support\ScopesToCurrentUser;
use App\Models\Branch;
use App\Models\Client;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ClientResource extends Resource
{
    use ScopesToCurrentUser;

    protected static ?string $model = Client::class;

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationGroup = 'People';

    /** Branch scoping, reusable by other resources' client pickers. */
    public static function applyScope(Builder $query): Builder
    {
        return static::scopeQueryToCurrentUser($query);
    }

    public static function getEloquentQuery(): Builder
    {
        return static::scopeQueryToCurrentUser(parent::getEloquentQuery());
    }

    public static function form(Form $form): Form
    {
        return $form->columns(2)->schema(static::formSchema());
    }

    /**
     * Client fields — shared with the "+ New client" pop-up on the Create
     * File Case form so a client can be added without leaving that page.
     */
    public static function formSchema(): array
    {
        $me = fn () => auth()->user();

        return [
            TextInput::make('name')->required()->maxLength(255)->autofocus(),
            TextInput::make('phone')->tel()->maxLength(30)
                ->live(onBlur: true)
                // Warn (don't block — family members can share a number).
                ->helperText(function (?string $state, ?Client $record) {
                    if (blank($state)) {
                        return null;
                    }
                    $existing = Client::where('phone', $state)->when($record, fn ($q) => $q->whereKeyNot($record->id))->value('name');

                    return $existing ? "⚠ {$existing} already has this number — check they aren't the same client." : null;
                }),
            TextInput::make('email')->email()->maxLength(255)
                ->unique(table: 'clients', column: 'email', ignoreRecord: true)
                ->validationMessages(['unique' => 'A client with this email already exists — select them instead.']),
            TextInput::make('city')->maxLength(100),
            Select::make('branch_id')->label('Branch')
                ->options(fn () => Branch::when($me()->isScoped(), fn ($q) => $q->whereIn('id', $me()->scopedBranchIds()))->pluck('name', 'id'))
                ->default(fn () => $me()->branch_id)
                ->required(fn () => $me()->isScoped()),
            Select::make('portal_status')->label('Client portal')->options([
                'not_invited' => 'Not Invited', 'invited' => 'Invited', 'active' => 'Active',
            ])->default('not_invited')->required(),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->searchable(),
            TextColumn::make('email'),
            TextColumn::make('phone'),
            TextColumn::make('city'),
            TextColumn::make('portal_status')->badge(),
            TextColumn::make('file_cases_count')->counts('fileCases')->label('Files'),
        ])->actions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListClients::route('/'),
            'create' => Pages\CreateClient::route('/create'),
            'edit' => Pages\EditClient::route('/{record}/edit'),
        ];
    }
}
