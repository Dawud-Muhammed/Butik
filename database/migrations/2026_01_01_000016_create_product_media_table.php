<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_media', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained('products', 'id', 'product_media_product_id_fk')->restrictOnDelete();
            $t->text('url');
            $t->text('alt');
            $t->integer('position')->default(0);
            $t->index(['product_id', 'position'], 'product_media_product_id_position_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_media');
    }
};
