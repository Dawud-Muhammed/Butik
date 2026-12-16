<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_terms', function (Blueprint $t) {
            $t->id();
            $t->text('kind');
            $t->text('name');
            $t->boolean('active')->default(true);
            $t->unique(['kind', 'name'], 'product_terms_kind_name_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_terms');
    }
};
