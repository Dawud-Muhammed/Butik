<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained('branches', 'id', 'suppliers_branch_id_fk')->restrictOnDelete();
            $t->text('name');
            $t->text('contact')->nullable();
            $t->boolean('active')->default(true);
            $t->unique(['branch_id', 'name'], 'suppliers_branch_id_name_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suppliers');
    }
};
