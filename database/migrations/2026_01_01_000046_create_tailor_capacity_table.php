<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tailor_capacity', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained('branches', 'id', 'tailor_capacity_branch_id_fk')->restrictOnDelete();
            $t->foreignId('staff_id')->constrained('users', 'id', 'tailor_capacity_staff_id_fk')->restrictOnDelete();
            $t->integer('hours');
            $t->date('day');
            $t->unique(['staff_id', 'day'], 'tailor_capacity_staff_id_day_uq');
        });
        DB::statement('ALTER TABLE tailor_capacity ADD CONSTRAINT tailor_capacity_valid CHECK (hours >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('tailor_capacity');
    }
};
