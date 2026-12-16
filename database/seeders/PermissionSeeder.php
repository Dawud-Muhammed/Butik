<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PermissionSeeder extends Seeder
{
    public static function matrix(): array
    {
        $fh = fopen(database_path('data/permissions.csv'), 'rb');
        $columns = fgetcsv($fh, escape: '');
        $columns[0] = 'key';
        $rows = [];
        while (($row = fgetcsv($fh, escape: '')) !== false) {
            $rows[] = array_combine($columns, $row);
        }
        fclose($fh);

        return $rows;
    }

    public function run(): void
    {
        $rows = array_map(fn ($row) => array_slice($row, 0, 3), self::matrix());
        DB::table('permissions')->upsert($rows, ['key'], ['label', 'scope']);
    }
}
