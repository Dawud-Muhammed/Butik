<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shifts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained('branches', 'id', 'shifts_branch_id_fk')->restrictOnDelete();
            $t->foreignId('user_id')->constrained('users', 'id', 'shifts_user_id_fk')->restrictOnDelete();
            $t->bigInteger('opening');
            $t->bigInteger('counted')->nullable();
            $t->bigInteger('expected')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->text('note')->nullable();
            $t->foreignId('reviewer_id')->nullable()->constrained('users', 'id', 'shifts_reviewer_id_fk')->restrictOnDelete();
            $t->timestamps();
            $t->string('currency', 3)->nullable();
            $t->smallInteger('precision')->nullable();
            $t->index(['branch_id', 'created_at'], 'shifts_branch_id_created_at_idx');
        });
        DB::statement('ALTER TABLE shifts ADD CONSTRAINT shifts_valid CHECK (opening >= 0 AND counted >= 0 AND expected >= 0 AND precision BETWEEN 0 AND 3)');
        DB::statement('CREATE UNIQUE INDEX one_active_shift ON shifts(user_id, branch_id) WHERE closed_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('shifts');
    }
};
