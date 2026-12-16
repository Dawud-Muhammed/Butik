<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class InitialAdminSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            DB::select('SELECT pg_advisory_xact_lock(9810271)');
            if (DB::table('installations')->exists() || User::where('kind', 'owner')->exists()) {
                return;
            }
            $this->call(BranchSeeder::class);
            $data = Validator::make([
                'name' => config('identity.owner_name'), 'email' => strtolower(config('identity.owner_email') ?? ''),
                'password' => config('identity.owner_password'),
            ], ['name' => 'required|string|max:100', 'email' => 'required|email|unique:users', 'password' => 'required|string|min:12|max:72'])->validate();
            User::forceCreate($data + ['kind' => 'owner', 'active' => true]);
        });
    }
}
