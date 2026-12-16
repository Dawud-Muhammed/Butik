<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained('branches', 'id', 'appointments_branch_id_fk')->restrictOnDelete();
            $t->foreignId('staff_id')->nullable()->constrained('users', 'id', 'appointments_staff_id_fk')->restrictOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users', 'id', 'appointments_user_id_fk')->restrictOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users', 'id', 'appointments_created_by_fk')->restrictOnDelete();
            $t->unsignedBigInteger('job_id')->nullable()->index('appointments_job_id_idx');
            $t->string('kind', 20)->default('measurement');
            $t->string('name', 120);
            $t->string('phone', 32);
            $t->string('status', 20)->default('requested');
            $t->timestamp('starts_at');
            $t->timestamp('ends_at');
            $t->date('event_date')->nullable();
            $t->timestamp('checked_in_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamp('reminded_at')->nullable();
            $t->string('follow_up', 280)->nullable();
            $t->uuid('request_key')->nullable()->unique('appointments_request_key_uq');
            $t->integer('revision')->default(1);
            $t->timestamps();
            $t->index(['branch_id', 'status', 'starts_at'], 'appointments_branch_id_status_starts_at_idx');
            $t->index(['staff_id', 'starts_at'], 'appointments_staff_id_starts_at_idx');
            $t->index(['user_id', 'starts_at'], 'appointments_user_id_starts_at_idx');
            $t->index(['branch_id', 'starts_at'], 'appointments_branch_id_starts_at_idx');
            $t->jsonb('context')->default('{}');
        });
        DB::statement("ALTER TABLE appointments ADD CONSTRAINT appointments_valid CHECK (ends_at > starts_at AND revision > 0 AND status IN ('requested','confirmed','checked_in','cancelled','completed','no_show') AND kind IN ('measurement','fitting'))");
        DB::statement("CREATE UNIQUE INDEX appointment_staff_slot ON appointments(staff_id, starts_at) WHERE status IN ('requested','confirmed','checked_in')");
        DB::statement("CREATE UNIQUE INDEX appointment_active_fitting ON appointments(job_id) WHERE kind = 'fitting' AND status IN ('requested','confirmed','checked_in')");
        DB::statement("CREATE INDEX appointments_due_reminder ON appointments(starts_at) WHERE status = 'confirmed' AND reminded_at IS NULL");
    }

    public function down(): void
    {
        Schema::dropIfExists('appointments');
    }
};
