<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workshop_reminders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('job_id')->constrained('jobs', 'id', 'workshop_reminders_job_id_fk')->restrictOnDelete();
            $t->date('day');
            $t->unique(['job_id', 'day'], 'workshop_reminders_job_id_day_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workshop_reminders');
    }
};
