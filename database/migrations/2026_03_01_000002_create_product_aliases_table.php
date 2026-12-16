<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_aliases', function (Blueprint $t) {
            $t->string('slug', 150);
            $t->primary('slug', 'product_aliases_pk');
            $t->foreignId('product_id')->constrained('products', indexName: 'product_alias_product_fk')->restrictOnDelete();
            $t->index('product_id', 'aliases_by_product');
            $t->timestampTz('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_aliases');
    }
};
