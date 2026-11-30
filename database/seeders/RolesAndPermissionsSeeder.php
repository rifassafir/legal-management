<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Permissions are the atomic, code-referenced building blocks
     * (files.approve is checked in FileCasePolicy / FileCaseResource, etc).
     * Roles are just named bundles of these — an admin can create a new
     * bundle (e.g. "Compliance Officer") from the Roles & Permissions page
     * with zero code changes.
     */
    protected array $permissions = [
        'files.view', 'files.edit', 'files.approve',
        'tasks.manage', 'tasks.assign',
        'clients.manage',
        'staff.manage',
        'appointments.manage',
        'analytics.view',
        'settings.manage',
    ];

    protected array $roles = [
        'admin' => [
            'label' => 'Administrator',
            'permissions' => '*',
        ],
        'sub_admin' => [
            'label' => 'Sub-Admin (Branch)',
            'permissions' => ['files.view', 'files.edit', 'files.approve', 'tasks.manage', 'tasks.assign', 'clients.manage', 'staff.manage', 'appointments.manage', 'analytics.view'],
        ],
        'manager' => [
            'label' => 'Manager',
            'permissions' => ['files.view', 'files.edit', 'files.approve', 'tasks.manage', 'tasks.assign', 'clients.manage', 'staff.manage', 'appointments.manage', 'analytics.view'],
        ],
        'front_desk' => [
            'label' => 'Front Desk Executive',
            'permissions' => ['files.view', 'files.edit', 'clients.manage', 'appointments.manage'],
        ],
        'advocate' => [
            'label' => 'Senior Advocate',
            'permissions' => ['files.view', 'files.edit', 'files.approve', 'tasks.manage', 'tasks.assign', 'appointments.manage', 'analytics.view'],
        ],
        'paralegal' => [
            'label' => 'Paralegal / Staff',
            'permissions' => ['files.view', 'files.edit', 'tasks.manage', 'clients.manage', 'appointments.manage'],
        ],
        'case_worker' => [
            'label' => 'Case Worker',
            // Owns a caseload: works the files and delegates sub-tasks.
            'permissions' => ['files.view', 'files.edit', 'tasks.manage', 'tasks.assign', 'clients.manage', 'appointments.manage'],
        ],
        'quality_check' => [
            'label' => 'Quality Check (QC)',
            'permissions' => ['files.view', 'files.edit', 'files.approve', 'tasks.manage'],
        ],
        'client' => [
            'label' => 'Client',
            'permissions' => ['files.view'],
        ],
    ];

    public function run(): void
    {
        foreach ($this->permissions as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        foreach ($this->roles as $slug => $config) {
            $role = Role::firstOrCreate(
                ['name' => $slug, 'guard_name' => 'web'],
                ['description' => $config['label'], 'is_system' => true]
            );

            $perms = $config['permissions'] === '*' ? $this->permissions : $config['permissions'];
            $role->syncPermissions($perms);
        }
    }
}
