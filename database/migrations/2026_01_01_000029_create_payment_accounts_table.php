<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_accounts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained('branches', 'id', 'payment_accounts_branch_id_fk')->restrictOnDelete();
            $t->string('currency', 3);
            $t->smallInteger('precision');
            $t->integer('revision')->default(1);
            $t->string('provider');
            $t->string('holder');
            $t->string('account');
            $t->text('instructions')->nullable();
            $t->string('qr')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['branch_id', 'currency', 'provider', 'account'], 'payment_accounts_destination_uq');
            $t->string('method', 20)->default('bank');
            $t->boolean('requires_proof')->default(true);
        });
        DB::statement("ALTER TABLE payment_accounts ADD CONSTRAINT payment_accounts_valid CHECK (currency ~ '^[A-Z]{3}$' AND precision BETWEEN 0 AND 3 AND revision > 0)");
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_accounts');
    }
};
