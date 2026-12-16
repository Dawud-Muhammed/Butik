<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jobs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained('branches', 'id', 'jobs_branch_id_fk')->restrictOnDelete();
            $t->string('number')->unique('jobs_number_uq');
            $t->uuid('intake_key')->unique('jobs_intake_key_uq');
            $t->foreignId('user_id')->nullable()->constrained('users', 'id', 'jobs_user_id_fk')->restrictOnDelete();
            $t->foreignId('staff_id')->nullable()->constrained('users', 'id', 'jobs_staff_id_fk')->restrictOnDelete();
            $t->foreignId('measurer_id')->nullable()->constrained('users', 'id', 'jobs_measurer_id_fk')->restrictOnDelete();
            $t->foreignId('inspector_id')->nullable()->constrained('users', 'id', 'jobs_inspector_id_fk')->restrictOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users', 'id', 'jobs_created_by_fk')->restrictOnDelete();
            $t->foreignId('order_id')->nullable()->unique('jobs_order_id_uq')->constrained('orders', 'id', 'jobs_order_id_fk')->restrictOnDelete();
            $t->string('name');
            $t->string('payer')->nullable();
            $t->foreignId('stock_order_id')->nullable()->constrained('orders', 'id', 'jobs_stock_order_fk')->restrictOnDelete();
            $t->index('stock_order_id', 'jobs_stock_order_idx');
            $t->string('phone');
            $t->string('wearer');
            $t->string('party')->nullable();
            $t->string('contact');
            $t->date('event_date')->nullable();
            $t->string('status')->default('draft');
            $t->integer('revision')->default(1);
            $t->date('original_due_date')->nullable();
            $t->date('due_date')->nullable();
            $t->date('start_date')->nullable();
            $t->timestamp('ready_at')->nullable();
            $t->timestamp('released_at')->nullable();
            $t->timestamp('hold_until')->nullable();
            $t->timestamp('deposit_received_at')->nullable();
            $t->timestamp('reconciled_at')->nullable();
            $t->integer('hours')->nullable();
            $t->text('blocker')->nullable();
            $t->text('summary')->nullable();
            $t->bigInteger('measurement_id')->nullable();
            $t->bigInteger('quote_id')->nullable();
            $t->timestamps();
            $t->index(['branch_id', 'status', 'due_date'], 'jobs_branch_id_status_due_date_idx');
            $t->index(['user_id', 'created_at'], 'jobs_user_id_created_at_idx');
            $t->index(['branch_id', 'original_due_date'], 'jobs_branch_id_original_due_date_idx');
            $t->index(['staff_id', 'status'], 'jobs_staff_id_status_idx');
            $t->jsonb('context')->default('{}');
        });
        DB::statement('CREATE INDEX jobs_pending_hold ON jobs(hold_until) WHERE hold_until IS NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('jobs');
    }
};
