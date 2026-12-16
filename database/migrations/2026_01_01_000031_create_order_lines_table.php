<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained('orders', 'id', 'order_lines_order_id_fk')->restrictOnDelete();
            $t->foreignId('variant_id')->constrained('variants', 'id', 'order_lines_variant_id_fk')->restrictOnDelete();
            foreach (['sku', 'name', 'size', 'image'] as $f) {
                $t->text($f)->nullable();
            }
            $t->integer('quantity');
            $t->bigInteger('price');
            $t->integer('returned')->default(0);
            $t->unique(['order_id', 'variant_id'], 'order_lines_order_id_variant_id_uq');
        });
        DB::statement('ALTER TABLE order_lines ADD CONSTRAINT order_lines_valid CHECK (quantity > 0 AND price >= 0 AND returned BETWEEN 0 AND quantity)');
    }

    public function down(): void
    {
        Schema::dropIfExists('order_lines');
    }
};
