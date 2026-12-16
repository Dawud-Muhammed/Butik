<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tailor_quotes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('job_id')->constrained('jobs', 'id', 'tailor_quotes_job_id_fk')->restrictOnDelete();
            $t->integer('version');
            $t->foreignId('user_id')->constrained('users', 'id', 'tailor_quotes_user_id_fk')->restrictOnDelete();
            $t->bigInteger('total');
            $t->bigInteger('deposit');
            $t->jsonb('details');
            $t->foreignId('measurement_id');
            $t->foreign(['job_id', 'measurement_id'], 'tailor_quotes_job_measurement_fk')
                ->references(['job_id', 'id'])->on('measurement_sets')->restrictOnDelete();
            $t->timestamps();
            $t->unique(['job_id', 'version'], 'tailor_quotes_job_id_version_uq');
            $t->unique(['job_id', 'id'], 'tailor_quotes_job_id_id_uq');
        });
        DB::statement('ALTER TABLE tailor_quotes ADD CONSTRAINT tailor_quotes_valid CHECK (version > 0 AND total > 0 AND deposit BETWEEN 0 AND total)');
    }

    public function down(): void
    {
        Schema::dropIfExists('tailor_quotes');
    }
};
