<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained('users', 'id', 'audit_entries_user_id_fk')->restrictOnDelete();
            $t->foreignId('branch_id')->nullable()->constrained('branches', 'id', 'audit_entries_branch_id_fk')->restrictOnDelete();
            $t->string('action')->index('audit_entries_action_idx');
            $t->string('subject');
            $t->string('reference')->nullable();
            $t->jsonb('details');
            $t->ipAddress('ip')->nullable();
            $t->timestamp('created_at');
            $t->index(['branch_id', 'created_at'], 'audit_entries_branch_id_created_at_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_entries');
    }
};
