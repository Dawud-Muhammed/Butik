<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_adjustments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained('branches', 'id', 'stock_adjustments_branch_id_fk')->restrictOnDelete();
            $t->foreignId('variant_id')->constrained('variants', 'id', 'stock_adjustments_variant_id_fk')->restrictOnDelete();
            $t->foreignId('user_id')->constrained('users', 'id', 'stock_adjustments_user_id_fk')->restrictOnDelete();
            $t->foreignId('reviewer_id')->nullable()->constrained('users', 'id', 'stock_adjustments_reviewer_id_fk')->restrictOnDelete();
            $t->integer('expected');
            $t->integer('counted');
            $t->text('reason');
            $t->text('status')->default('pending');
            $t->timestamp('created_at')->useCurrent();
            $t->timestamp('reviewed_at')->nullable();
        });
        DB::statement('ALTER TABLE stock_adjustments ADD CONSTRAINT stock_adjustments_valid CHECK (counted >= 0 AND expected >= 0)');
        DB::statement("CREATE UNIQUE INDEX pending_count ON stock_adjustments(branch_id, variant_id) WHERE status = 'pending'");
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_adjustments');
    }
};
