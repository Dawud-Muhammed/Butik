<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\Settings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class IdentitySeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            DB::select('SELECT pg_advisory_xact_lock(9810271)');
            $existing = DB::table('installations')->first();
            if ($existing && $existing->demo !== Settings::demo()) {
                throw new \RuntimeException('This installation has a different demo mode. Use a separate empty database.');
            }
            $this->call([PermissionSeeder::class, RoleSeeder::class, AdminGrantSeeder::class]);
            if (! Settings::demo()) {
                $this->call([InitialAdminSeeder::class, BusinessDefaultsSeeder::class]);

                return;
            }
            $this->call(BranchSeeder::class);
            $ids = DB::table('branches')->whereIn('code', ['BDR', 'ADD'])->orderByDesc('code')->pluck('id')->all();
            $roles = DB::table('roles')->whereNotNull('template')->pluck('id', 'template');
            $secret = config('identity.demo_password');
            if (app()->environment('demo') && (! is_string($secret) || strlen(trim($secret)) < 20 || strlen($secret) > 72)) {
                throw new \RuntimeException('A private hosted demo password is required.');
            }
            $password = Hash::make($secret);
            $demo = [
                'owner' => ['Butik owner', 'owner', []],
                'manager' => ['Sara Bekele', 'Branch manager', [0, 1]],
                'customer' => ['Abel Tesfaye', 'customer', []],
                'measurer' => ['Dawit Abebe', 'Measurer', [0]],
                'measurer2' => ['Fikir Ali', 'Measurer', [1]],
                'tailor' => ['Samuel Taye', 'Tailor', [0, 1]],
                'cashier' => ['Hana Alemu', 'Cashier', [0]],
                'sales' => ['Biniam Desta', 'Sales associate', [0]],
                'reviewer' => ['Amina Hassan', 'Payment reviewer', [0]],
                'stock' => ['Liya Yonas', 'Stockkeeper', [0, 1]],
                'inspector' => ['Selam Hailu', 'Quality inspector', [0, 1]],
            ];
            foreach ($demo as $account => [$name,$kind,$locations]) {
                $email = $account.'@butik.test';
                if (User::where('email', $email)->exists()) {
                    continue;
                }
                $user = User::forceCreate([
                    'email' => $email, 'name' => $name, 'kind' => $locations ? 'staff' : $kind,
                    'active' => true, 'password' => $password, 'phone' => '+251900000'.str_pad((string) array_search($account, array_keys($demo)), 3, '0', STR_PAD_LEFT),
                ]);
                foreach ($locations as $ix) {
                    DB::table('branch_user_roles')->insert([
                        'branch_id' => $ids[$ix], 'user_id' => $user->id, 'role_id' => $roles[$kind],
                    ]);
                }
                if ($account === 'manager') {
                    DB::table('branches')->whereIn('id', $ids)->whereNull('manager_id')->update(['manager_id' => $user->id]);
                }
            }
            $this->call(BusinessDefaultsSeeder::class);
        });
    }
}
