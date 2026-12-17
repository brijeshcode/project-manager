<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleSeeder extends Seeder
{
    public const ROLES = [
        'super_admin',
        'project_manager',
        'developer',
        'designer',
        'tester',
        'client',
    ];

    public function run(): void
    {
        foreach (self::ROLES as $role) {
            Role::findOrCreate($role, 'web');
        }
        foreach (array_keys(\App\Livewire\Team\Index::PERMISSIONS) as $p) {
            Permission::findOrCreate($p, 'web');
        }
    }
}
