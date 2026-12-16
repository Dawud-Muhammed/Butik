<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->string('name', 150);
            $t->string('slug', 150)->unique('products_slug_uq');
            $t->string('category', 30);
            $t->text('description');
            $t->bigInteger('price');
            foreach (['color', 'material', 'fit', 'included', 'care', 'size_system', 'brand', 'collection'] as $field) {
                $t->text($field)->nullable();
            }
            $t->jsonb('attributes')->default('{}');
            $t->text('image')->nullable();
            $t->string('status', 20)->default('draft');
            $t->string('showroom', 18)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->timestamp('updated_at')->useCurrent();
            $t->unique(['category', 'showroom'], 'products_category_showroom_uq');
            $t->index(['status', 'category'], 'products_status_category_idx');
        });
        DB::statement("ALTER TABLE products ADD CONSTRAINT products_valid CHECK (category IN ('suit','shoe','tailoring') AND status IN ('draft','published','archived') AND price >= 0)");
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
