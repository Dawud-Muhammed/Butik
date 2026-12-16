<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_allocations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('job_id')->constrained('jobs', 'id', 'work_allocations_job_id_fk')->restrictOnDelete();
            $t->foreignId('staff_id')->constrained('users', 'id', 'work_allocations_staff_id_fk')->restrictOnDelete();
            $t->date('day');
            $t->integer('hours');
            $t->index(['staff_id', 'day'], 'work_allocations_staff_id_day_idx');
            $t->index(['job_id'], 'work_allocations_job_id_idx');
        });
        DB::statement('ALTER TABLE work_allocations ADD CONSTRAINT work_allocations_valid CHECK (hours > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('work_allocations');
    }
};
