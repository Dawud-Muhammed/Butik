<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $matrix = PermissionSeeder::matrix();
        foreach (array_keys(array_slice($matrix[0], 3)) as $template) {
            if (DB::table('roles')->where('template', $template)->exists()) {
                continue;
            }
            $name = $template;
            while (DB::table('roles')->where('name', $name)->exists()) {
                $name .= ' (starter)';
            }
            $id = DB::table('roles')->insertGetId([
                'template' => $template, 'name' => $name, 'protected' => $template === 'Administrator',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $grants = [];
            foreach ($matrix as $row) {
                if ($row[$template]) {
                    $grants[] = ['role_id' => $id, 'permission' => $row['key'], 'scope' => $row[$template]];
                }
            }
            DB::table('role_permissions')->insert($grants);
        }
    }
}
