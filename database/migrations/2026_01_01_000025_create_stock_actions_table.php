<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_actions', function (Blueprint $t) {
            $t->uuid('token')->primary('stock_actions_pkey');
            $t->foreignId('actor')->constrained('users', 'id', 'stock_actions_actor_fk')->restrictOnDelete();
            $t->foreignId('branch_id')->constrained('branches', 'id', 'stock_actions_branch_id_fk')->restrictOnDelete();
            $t->text('action');
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_actions');
    }
};
