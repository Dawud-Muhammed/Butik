<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_products', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained('users', 'id', 'saved_products_user_fk')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products', 'id', 'saved_products_product_fk')->cascadeOnDelete();
            $table->primary(['user_id', 'product_id'], 'saved_products_pk');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_products');
    }
};
