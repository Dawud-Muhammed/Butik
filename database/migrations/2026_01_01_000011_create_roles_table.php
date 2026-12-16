<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique('roles_name_uq');
            $t->string('template')->nullable()->unique('roles_template_uq');
            $t->string('description', 400)->nullable();
            $t->boolean('protected')->default(false);
            $t->boolean('archived')->default(false);
            $t->timestamps();
        });
        DB::statement("ALTER TABLE roles ADD CONSTRAINT roles_valid CHECK (NOT protected OR (template IS NOT DISTINCT FROM 'Administrator' AND NOT archived))");
    }

    public function down(): void
    {
        Schema::dropIfExists('roles');
    }
};
