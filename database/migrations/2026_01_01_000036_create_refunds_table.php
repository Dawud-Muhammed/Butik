<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refunds', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id');
            $t->foreignId('branch_id')->constrained('branches', 'id', 'refunds_branch_id_fk')->restrictOnDelete();
            $t->foreignId('requested_by')->nullable()->constrained('users', 'id', 'refunds_requested_by_fk')->restrictOnDelete();
            $t->foreignId('approved_by')->nullable()->constrained('users', 'id', 'refunds_approved_by_fk')->restrictOnDelete();
            $t->foreignId('paid_by')->nullable()->constrained('users', 'id', 'refunds_paid_by_fk')->restrictOnDelete();
            $t->string('status')->default('requested');
            $t->bigInteger('amount');
            $t->text('reason');
            $t->text('decision')->nullable();
            $t->string('reference')->unique('refunds_reference_uq')->nullable();
            $t->string('evidence')->nullable();
            $t->string('mime')->nullable();
            $t->timestamp('refunded_at')->nullable();
            $t->timestamps();
            $t->index('order_id', 'refunds_order_id_idx');
            $t->index(['branch_id', 'refunded_at'], 'refunds_branch_id_refunded_at_idx');
            $t->index(['branch_id', 'created_at'], 'refunds_branch_id_created_at_idx');
            $t->foreign(['branch_id', 'order_id'], 'refunds_branch_order_fk')
                ->references(['branch_id', 'id'])->on('orders')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE refunds ADD CONSTRAINT refunds_valid CHECK (amount > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
    }
};
