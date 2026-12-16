<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('showroom_looks', function (Blueprint $t) {
            $t->id();
            $t->text('suit');
            $t->text('shoe');
            $t->text('image')->nullable();
            $t->boolean('enabled')->default(true);
            $t->unique(['suit', 'shoe'], 'showroom_looks_suit_shoe_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('showroom_looks');
    }
};
