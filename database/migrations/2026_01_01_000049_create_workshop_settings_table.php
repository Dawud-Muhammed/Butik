<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workshop_settings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->unique('workshop_settings_branch_id_uq')->constrained('branches', 'id', 'workshop_settings_branch_id_fk')->restrictOnDelete();
            $t->integer('deposit');
            $t->jsonb('extra_fields');
            $t->integer('version');
        });
        DB::statement('ALTER TABLE workshop_settings ADD CONSTRAINT workshop_settings_valid CHECK (deposit BETWEEN 1 AND 100 AND version > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('workshop_settings');
    }
};
