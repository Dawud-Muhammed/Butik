<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_transfers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('from_branch_id')->constrained('branches', 'id', 'stock_transfers_from_branch_id_fk')->restrictOnDelete();
            $t->foreignId('to_branch_id')->constrained('branches', 'id', 'stock_transfers_to_branch_id_fk')->restrictOnDelete();
            $t->foreignId('variant_id')->constrained('variants', 'id', 'stock_transfers_variant_id_fk')->restrictOnDelete();
            $t->foreignId('requested_by')->constrained('users', 'id', 'stock_transfers_requested_by_fk')->restrictOnDelete();
            $t->integer('quantity');
            $t->integer('received')->default(0);
            $t->text('reason');
            $t->text('resolution')->nullable();
            $t->text('status')->default('requested');
            $t->timestamp('created_at')->useCurrent();
            $t->timestamp('updated_at')->useCurrent();
            $t->index(['from_branch_id', 'status'], 'stock_transfers_from_branch_id_status_idx');
            $t->index(['to_branch_id', 'status'], 'stock_transfers_to_branch_id_status_idx');
        });
        DB::statement('ALTER TABLE stock_transfers ADD CONSTRAINT stock_transfers_valid CHECK (quantity > 0 AND received BETWEEN 0 AND quantity AND from_branch_id <> to_branch_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_transfers');
    }
};
