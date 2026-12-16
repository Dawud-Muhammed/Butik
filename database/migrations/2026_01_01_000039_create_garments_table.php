<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('garments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('job_id')->constrained('jobs', 'id', 'garments_job_id_fk')->restrictOnDelete();
            $t->string('kind');
            $t->string('stage')->default('planned');
            $t->smallInteger('fittings_approved')->default(0);
            $t->foreignId('staff_id')->nullable()->constrained('users', 'id', 'garments_staff_id_fk')->restrictOnDelete();
            $t->date('due_date')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamps();
            $t->unique(['job_id', 'kind'], 'garments_job_id_kind_uq');
        });
        DB::statement('ALTER TABLE garments ADD CONSTRAINT garments_fittings_range CHECK (fittings_approved BETWEEN 0 AND 5)');
    }

    public function down(): void
    {
        Schema::dropIfExists('garments');
    }
};
