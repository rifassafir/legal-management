<x-filament-panels::page>
    <div class="fi-section rounded-xl bg-white p-4 shadow-sm dark:bg-gray-900 dark:ring-1 dark:ring-white/10">
        <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">
            Toggle a cell to grant or revoke a permission for a role — this writes directly to the
            <code>role_has_permissions</code> table and takes effect on the next request, no deploy required.
        </p>

        <div class="overflow-x-auto">
            <table class="w-full text-sm border-collapse">
                <thead>
                    <tr>
                        <th class="text-left p-2 border-b border-gray-200 dark:border-gray-700">Role</th>
                        @foreach ($this->getPermissions() as $permission)
                            <th class="p-2 border-b border-gray-200 dark:border-gray-700 text-xs font-medium text-gray-500">
                                {{ $permission->name }}
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($this->getRoles() as $role)
                        <tr class="border-b border-gray-100 dark:border-gray-800">
                            <td class="p-2 font-medium">{{ $role->name }}</td>
                            @foreach ($this->getPermissions() as $permission)
                                <td class="p-2 text-center">
                                    <button
                                        type="button"
                                        wire:click="toggle({{ $role->id }}, {{ $permission->id }})"
                                        @class([
                                            'inline-block w-8 h-4 rounded-full transition',
                                            'bg-emerald-500' => $role->hasPermissionTo($permission),
                                            'bg-gray-300 dark:bg-gray-700' => ! $role->hasPermissionTo($permission),
                                        ])
                                    >
                                        <span @class([
                                            'block w-3 h-3 bg-white rounded-full transition transform mt-0.5',
                                            'translate-x-4' => $role->hasPermissionTo($permission),
                                            'translate-x-0.5' => ! $role->hasPermissionTo($permission),
                                        ])></span>
                                    </button>
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="fi-section rounded-xl bg-white p-4 shadow-sm dark:bg-gray-900 dark:ring-1 dark:ring-white/10 mt-4 max-w-md">
        <h3 class="text-sm font-semibold mb-2">Add a custom role</h3>
        <form wire:submit="createRole">
            {{ $this->form }}
            <x-filament::button type="submit" class="mt-3">Create Role</x-filament::button>
        </form>
    </div>
</x-filament-panels::page>
