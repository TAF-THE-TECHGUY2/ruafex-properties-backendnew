<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions = [
            'view dashboard',
            'view applications',
            'manage applications',
            'reserve units',
            'approve applications',
            'decline applications',
            'manage properties',
            'manage units',
            'manage tenancies',
            'manage users',
            'manage settings',
        ];

        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $roles = [
            'admin' => $permissions,
            'manager' => array_values(array_diff($permissions, [
                'manage users',
                'manage settings',
            ])),
            'agent' => [
                'view dashboard',
                'view applications',
                'manage applications',
                'reserve units',
                'approve applications',
                'decline applications',
                'manage units',
                'manage tenancies',
            ],
            'clerk' => [
                'view dashboard',
                'view applications',
                'manage applications',
                'reserve units',
            ],
            'read_only' => [
                'view dashboard',
                'view applications',
            ],
        ];

        foreach ($roles as $name => $grantedPermissions) {
            $role = Role::findOrCreate($name, 'web');
            $role->syncPermissions($grantedPermissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
