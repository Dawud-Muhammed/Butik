<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('search_referrals', function (Blueprint $t) {
            $t->date('day');
            $t->string('source', 32);
            $t->bigInteger('visits')->default(0);
            $t->primary(['day', 'source'], 'search_referrals_pk');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_referrals');
    }
};
