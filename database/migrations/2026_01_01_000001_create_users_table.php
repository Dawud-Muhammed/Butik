<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email')->unique('users_email_uq');
            $t->timestamp('email_verified_at')->nullable();
            $t->string('password');
            $t->rememberToken();
            $t->timestamps();
            $t->string('phone', 32)->nullable();
            $t->string('kind', 20)->default('customer');
            $t->boolean('active')->default(true);
            $t->boolean('email_otp')->default(false);
            $t->integer('session_epoch')->default(1);
            $t->index(['kind', 'active'], 'users_kind_active_idx');
        });
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_valid CHECK (kind IN ('customer','staff','owner') AND session_epoch > 0)");
        DB::statement('CREATE UNIQUE INDEX users_casefold_email ON users (lower(email))');
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
