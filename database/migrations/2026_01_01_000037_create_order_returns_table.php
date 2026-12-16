<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_returns', function (Blueprint $t) {
            $t->id();
            $t->foreignId('exchange_id')->nullable()->constrained('variants', 'id', 'order_returns_exchange_fk')->restrictOnDelete();
            $t->foreignId('order_id')->constrained('orders', 'id', 'order_returns_order_id_fk')->restrictOnDelete();
            $t->foreignId('line_id')->constrained('order_lines', 'id', 'order_returns_line_id_fk')->restrictOnDelete();
            $t->integer('quantity');
            $t->string('condition');
            $t->text('reason');
            $t->foreignId('staff_id')->constrained('users', 'id', 'order_returns_staff_id_fk')->restrictOnDelete();
            $t->timestamp('created_at');
            $t->index(['order_id'], 'order_returns_order_id_idx');
        });
        DB::statement('ALTER TABLE order_returns ADD CONSTRAINT order_returns_valid CHECK (quantity > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('order_returns');
    }
};
