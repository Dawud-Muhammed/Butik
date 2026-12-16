<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('appointment_id')->nullable()->constrained('appointments', 'id', 'notices_appointment_fk')->restrictOnDelete();
            $t->integer('appointment_revision')->nullable();
            $t->foreignId('user_id')->constrained('users', 'id', 'notices_user_id_fk')->restrictOnDelete();
            $t->foreignId('branch_id')->nullable()->constrained('branches', 'id', 'notices_branch_id_fk')->restrictOnDelete();
            $t->string('permission')->nullable();
            $t->string('title');
            $t->text('body');
            $t->text('url');
            $t->timestamp('read_at')->nullable();
            $t->timestamp('created_at');
            $t->timestamp('sent_at')->nullable();
            $t->index(['user_id', 'read_at'], 'notices_user_id_read_at_idx');
            $t->foreign('permission', 'notices_permission_fk')->references('key')->on('permissions')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notices');
    }
};
