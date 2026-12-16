<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('installations', function (Blueprint $t) {
            $t->smallInteger('id')->primary('installations_pk');
            $t->uuid('installation_id')->unique('installations_uuid_unique');
            $t->boolean('demo');
            $t->foreignId('owner_id')->constrained('users', indexName: 'installations_owner_fk')->restrictOnDelete();
            $t->foreignId('first_branch_id')->constrained('branches', indexName: 'installations_branch_fk')->restrictOnDelete();
            $t->smallInteger('step')->default(1);
            $t->integer('revision')->default(1);
            $t->text('draft')->nullable();
            $t->timestamp('activated_at')->nullable();
            $t->timestamps();
        });
        DB::statement('ALTER TABLE installations ADD CONSTRAINT installations_singleton CHECK (id = 1 AND step BETWEEN 1 AND 9)');
    }

    public function down(): void
    {
        Schema::dropIfExists('installations');
    }
};
