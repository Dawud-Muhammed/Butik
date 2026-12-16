<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branches', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('code', 32)->unique('branches_code_uq');
            $t->string('address');
            $t->string('phone', 32);
            $t->boolean('active')->default(true);
            $t->boolean('pickup')->default(true);
            $t->boolean('delivery')->default(false);
            $t->bigInteger('delivery_fee')->default(0);
            $t->time('opens_at')->default('09:00');
            $t->time('closes_at')->default('18:00');
            $t->json('closed_days')->default('[7]');
            $t->foreignId('manager_id')->nullable()->constrained('users', 'id', 'branches_manager_id_fk')->restrictOnDelete();
            $t->timestamps();
        });
        DB::statement('ALTER TABLE branches ADD CONSTRAINT branches_valid CHECK (closes_at > opens_at AND delivery_fee >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('branches');
    }
};
