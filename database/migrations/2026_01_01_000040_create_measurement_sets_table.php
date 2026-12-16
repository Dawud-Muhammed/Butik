<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('measurement_sets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('job_id')->constrained('jobs', 'id', 'measurement_sets_job_id_fk')->restrictOnDelete();
            $t->integer('version');
            $t->foreignId('user_id')->constrained('users', 'id', 'measurement_sets_user_id_fk')->restrictOnDelete();
            $t->foreignId('verified_by')->nullable()->constrained('users', 'id', 'measurement_sets_verified_by_fk')->restrictOnDelete();
            $t->timestamp('verified_at')->nullable();
            $t->text('payload');
            $t->timestamps();
            $t->unique(['job_id', 'version'], 'measurement_sets_job_id_version_uq');
            $t->unique(['job_id', 'id'], 'measurement_sets_job_id_id_uq');
        });
        DB::statement('ALTER TABLE measurement_sets ADD CONSTRAINT measurement_sets_valid CHECK (version > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('measurement_sets');
    }
};
