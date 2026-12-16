<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_materials', function (Blueprint $t) {
            $t->id();
            $t->foreignId('job_id')->constrained('jobs', 'id', 'job_materials_job_id_fk')->restrictOnDelete();
            $t->foreignId('roll_id')->constrained('cloth_rolls', 'id', 'job_materials_roll_id_fk')->restrictOnDelete();
            $t->integer('quantity');
            $t->integer('used')->nullable();
            $t->integer('waste')->nullable();
            $t->integer('remnant')->nullable();
            $t->string('state');
            $t->timestamps();
            $t->index(['job_id', 'state'], 'job_materials_job_id_state_idx');
            $t->index(['roll_id'], 'job_materials_roll_id_idx');
        });
        DB::statement('ALTER TABLE job_materials ADD CONSTRAINT job_materials_valid CHECK (quantity > 0 AND used >= 0 AND waste >= 0 AND remnant >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('job_materials');
    }
};
