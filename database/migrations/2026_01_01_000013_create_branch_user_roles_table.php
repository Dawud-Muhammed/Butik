<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branch_user_roles', function (Blueprint $t) {
            $t->foreignId('branch_id')->constrained('branches', 'id', 'branch_user_roles_branch_id_fk')->restrictOnDelete();
            $t->foreignId('user_id')->constrained('users', 'id', 'branch_user_roles_user_id_fk')->restrictOnDelete();
            $t->foreignId('role_id')->constrained('roles', 'id', 'branch_user_roles_role_id_fk')->restrictOnDelete();
            $t->boolean('active')->default(true);
            $t->primary(['branch_id', 'user_id', 'role_id'], 'branch_user_roles_pkey');
            $t->index(['user_id', 'active'], 'branch_user_roles_user_id_active_idx');
            $t->index(['role_id', 'active'], 'branch_user_roles_role_id_active_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_user_roles');
    }
};
