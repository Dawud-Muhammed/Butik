<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id');
            $t->foreignId('branch_id')->constrained('branches', 'id', 'payments_branch_id_fk')->restrictOnDelete();
            $t->foreignId('submitted_by')->constrained('users', 'id', 'payments_submitted_by_fk')->restrictOnDelete();
            $t->foreignId('verified_by')->nullable()->constrained('users', 'id', 'payments_verified_by_fk')->restrictOnDelete();
            $t->foreignId('shift_id')->nullable()->constrained('shifts', 'id', 'payments_shift_id_fk')->restrictOnDelete();
            $t->string('status')->default('submitted');
            $t->string('provider');
            $t->string('account')->nullable();
            $t->bigInteger('amount');
            $t->bigInteger('verified_amount')->default(0);
            $t->bigInteger('excess')->default(0);
            $t->string('reference');
            $t->string('verified_key')->nullable()->unique('payments_verified_key_uq');
            $t->date('paid_on');
            $t->string('evidence')->nullable();
            $t->string('mime')->nullable();
            $t->string('fingerprint')->nullable()->index('payments_fingerprint_idx');
            $t->timestamp('verified_at')->nullable();
            $t->text('note')->nullable();
            $t->text('review')->nullable();
            $t->string('receipt')->nullable()->unique('payments_receipt_uq');
            $t->timestamps();
            $t->index(['branch_id', 'status'], 'payments_branch_id_status_idx');
            $t->index(['order_id'], 'payments_order_id_idx');
            $t->index(['branch_id', 'verified_at'], 'payments_branch_id_verified_at_idx');
            $t->index(['shift_id'], 'payments_shift_id_idx');
            $t->foreign(['branch_id', 'order_id'], 'payments_branch_order_fk')
                ->references(['branch_id', 'id'])->on('orders')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_valid CHECK (amount > 0 AND verified_amount >= 0 AND excess >= 0)');
        DB::statement("CREATE UNIQUE INDEX one_pending_transfer ON payments(order_id) WHERE status IN ('submitted','review')");
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
