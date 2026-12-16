<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $t) {
            $t->foreign('job_id', 'appointments_job_id_fk')->references('id')->on('jobs')->restrictOnDelete();
        });
        Schema::table('jobs', function (Blueprint $t) {
            $t->foreign(['id', 'measurement_id'], 'jobs_measurement_fk')
                ->references(['job_id', 'id'])->on('measurement_sets')->restrictOnDelete();
            $t->foreign(['id', 'quote_id'], 'jobs_quote_fk')
                ->references(['job_id', 'id'])->on('tailor_quotes')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('jobs', function (Blueprint $t) {
            $t->dropForeign('jobs_quote_fk');
            $t->dropForeign('jobs_measurement_fk');
        });
        Schema::table('appointments', fn (Blueprint $t) => $t->dropForeign('appointments_job_id_fk'));
    }
};
