<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cloth_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('roll_id')->constrained('cloth_rolls', 'id', 'cloth_movements_roll_id_fk')->restrictOnDelete();
            $t->foreignId('job_id')->nullable()->constrained('jobs', 'id', 'cloth_movements_job_id_fk')->restrictOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users', 'id', 'cloth_movements_user_id_fk')->restrictOnDelete();
            $t->integer('quantity');
            $t->string('action');
            $t->text('note')->nullable();
            $t->timestamp('created_at');
            $t->index(['roll_id', 'created_at'], 'cloth_movements_roll_id_created_at_idx');
            $t->index(['job_id'], 'cloth_movements_job_id_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cloth_movements');
    }
};
