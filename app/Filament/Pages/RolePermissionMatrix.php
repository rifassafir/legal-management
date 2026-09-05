<?php

namespace App\Filament\Pages;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * The live "dynamic admin panel" screen: every role is a row and every
 * permission is a column. Toggling a cell calls syncPermissions()
 * immediately — the exact same interaction modeled in the standalone
 * dashboard_prototype.html mock, now wired to the real database.
 */
class RolePermissionMatrix extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-key';

    protected static ?string $navigationGroup = 'Administration';

    protected static ?string $navigationLabel = 'Roles & Permissions';

    protected static string $view = 'filament.pages.role-permission-matrix';

    public ?array $newRoleData = [];

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('name')->label('New role name')->placeholder('e.g. Compliance Officer')->required(),
        ])->statePath('newRoleData');
    }

    public function getRoles()
    {
        return Role::with('permissions')->orderBy('name')->get();
    }

    public function getPermissions()
    {
        return Permission::orderBy('name')->get();
    }

    public function toggle(int $roleId, int $permissionId): void
    {
        $role = Role::findOrFail($roleId);
        $permission = Permission::findOrFail($permissionId);

        if ($role->hasPermissionTo($permission)) {
            $role->revokePermissionTo($permission);
        } else {
            $role->givePermissionTo($permission);
        }
    }

    public function createRole(): void
    {
        $data = $this->form->getState();

        Role::firstOrCreate([
            'name' => \Illuminate\Support\Str::slug($data['name'], '_'),
            'guard_name' => 'web',
        ], [
            'description' => $data['name'],
        ]);

        $this->form->fill();

        Notification::make()->title('Role created')->success()->send();
    }
}
