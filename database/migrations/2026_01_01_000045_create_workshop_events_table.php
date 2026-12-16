<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workshop_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('job_id')->constrained('jobs', 'id', 'workshop_events_job_id_fk')->restrictOnDelete();
            $t->string('action');
            $t->text('note')->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users', 'id', 'workshop_events_user_id_fk')->restrictOnDelete();
            $t->timestamp('created_at');
            $t->index(['job_id', 'created_at'], 'workshop_events_job_id_created_at_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workshop_events');
    }
};
