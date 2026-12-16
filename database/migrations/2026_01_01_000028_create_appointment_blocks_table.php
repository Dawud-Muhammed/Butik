<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointment_blocks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained('branches', 'id', 'appointment_blocks_branch_id_fk')->restrictOnDelete();
            $t->foreignId('staff_id')->nullable()->constrained('users', 'id', 'appointment_blocks_staff_id_fk')->restrictOnDelete();
            $t->timestamp('starts_at');
            $t->timestamp('ends_at');
            $t->string('reason', 180);
            $t->timestamp('created_at');
            $t->index(['branch_id', 'starts_at'], 'appointment_blocks_branch_id_starts_at_idx');
            $t->index(['staff_id', 'starts_at'], 'appointment_blocks_staff_id_starts_at_idx');
        });
        DB::statement('ALTER TABLE appointment_blocks ADD CONSTRAINT appointment_blocks_valid CHECK (ends_at > starts_at)');
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_blocks');
    }
};
