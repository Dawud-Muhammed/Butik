<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained('branches', 'id', 'inventory_branch_id_fk')->restrictOnDelete();
            $t->foreignId('variant_id')->constrained('variants', 'id', 'inventory_variant_id_fk')->restrictOnDelete();
            $t->integer('physical')->default(0);
            $t->integer('reserved')->default(0);
            $t->integer('unavailable')->default(0);
            $t->integer('threshold')->default(2);
            $t->boolean('enabled')->default(true);
            $t->unique(['branch_id', 'variant_id'], 'inventory_branch_id_variant_id_uq');
        });
        DB::statement('ALTER TABLE inventory ADD CONSTRAINT inventory_valid CHECK (threshold >= 0 AND reserved >= 0 AND unavailable >= 0 AND physical >= reserved + unavailable)');
        DB::statement('CREATE INDEX inventory_available_variant ON inventory(variant_id, branch_id) WHERE enabled');
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory');
    }
};
