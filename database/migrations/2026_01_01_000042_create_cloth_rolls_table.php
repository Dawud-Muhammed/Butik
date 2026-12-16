<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cloth_rolls', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained('branches', 'id', 'cloth_rolls_branch_id_fk')->restrictOnDelete();
            $t->foreignId('job_id')->nullable()->constrained('jobs', 'id', 'cloth_rolls_job_id_fk')->restrictOnDelete();
            $t->string('code');
            $t->string('description');
            $t->string('unit');
            $t->string('supplier')->nullable();
            $t->string('lot')->nullable();
            $t->string('reference')->nullable();
            $t->integer('width')->nullable();
            $t->bigInteger('cost')->nullable();
            $t->string('condition');
            $t->string('location');
            $t->integer('on_hand');
            $t->integer('reserved')->default(0);
            $t->foreignId('received_by')->constrained('users', 'id', 'cloth_rolls_received_by_fk')->restrictOnDelete();
            $t->timestamps();
            $t->unique(['branch_id', 'code'], 'cloth_rolls_branch_id_code_uq');
            $t->index(['job_id'], 'cloth_rolls_job_id_idx');
        });
        DB::statement('ALTER TABLE cloth_rolls ADD CONSTRAINT cloth_rolls_valid CHECK (on_hand >= reserved AND reserved >= 0 AND cost >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('cloth_rolls');
    }
};
