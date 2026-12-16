<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointment_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('appointment_id')->constrained('appointments', 'id', 'appointment_events_appointment_id_fk')->restrictOnDelete();
            $t->foreignId('actor_id')->constrained('users', 'id', 'appointment_events_actor_id_fk')->restrictOnDelete();
            $t->string('event', 28);
            $t->string('status', 20);
            $t->timestamp('starts_at');
            $t->timestamp('ends_at');
            $t->foreignId('staff_id')->nullable()->constrained('users', 'id', 'appointment_events_staff_id_fk')->restrictOnDelete();
            $t->string('reason', 280)->nullable();
            $t->timestamp('created_at');
            $t->index('appointment_id', 'appointment_events_appointment_id_idx');
            $t->jsonb('context')->default('{}');
        });
        DB::statement('ALTER TABLE appointment_events ADD CONSTRAINT appointment_events_valid CHECK (ends_at > starts_at)');
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_events');
    }
};
