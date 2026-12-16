<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('actor_id')->constrained('users', 'id', 'sale_requests_actor_id_fk')->restrictOnDelete();
            $t->uuid('token');
            $t->string('operation');
            $t->foreignId('order_id')->nullable()->constrained('orders', 'id', 'sale_requests_order_id_fk')->restrictOnDelete();
            $t->unique(['actor_id', 'token'], 'sale_requests_actor_id_token_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_requests');
    }
};
