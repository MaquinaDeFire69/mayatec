<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['ciudadano', 'validador', 'administrador', 'autoridad', 'cliente_b2b'] as $name) {
            Role::findOrCreate($name, 'web');
        }
    }
}
