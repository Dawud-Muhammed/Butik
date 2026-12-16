<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained('branches', 'id', 'stock_movements_branch_id_fk')->restrictOnDelete();
            $t->foreignId('variant_id')->constrained('variants', 'id', 'stock_movements_variant_id_fk')->restrictOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users', 'id', 'stock_movements_user_id_fk')->restrictOnDelete();
            $t->foreignId('supplier_id')->nullable()->constrained('suppliers', 'id', 'stock_movements_supplier_id_fk')->restrictOnDelete();
            $t->string('type', 30);
            $t->integer('quantity');
            $t->text('reference');
            $t->text('reason');
            $t->integer('physical');
            $t->integer('reserved');
            $t->integer('unavailable');
            $t->bigInteger('unit_cost')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->unique(['branch_id', 'variant_id', 'type', 'reference'], 'stock_movements_branch_id_variant_id_type_reference_uq');
            $t->index(['branch_id', 'created_at'], 'stock_movements_branch_id_created_at_idx');
            $t->string('currency', 3)->nullable();
            $t->smallInteger('precision')->nullable();
        });
        DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_valid CHECK (unit_cost >= 0 AND reserved >= 0 AND unavailable >= 0 AND physical >= reserved + unavailable)');
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
