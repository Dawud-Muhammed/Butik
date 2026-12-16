<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_invitations', function (Blueprint $t) {
            $t->id();
            $t->string('email');
            $t->string('name');
            $t->string('phone', 32);
            $t->foreignId('issuer_id')->constrained('users', 'id', 'staff_invitations_issuer_id_fk')->restrictOnDelete();
            $t->foreignId('branch_id')->constrained('branches', 'id', 'staff_invitations_branch_id_fk')->restrictOnDelete();
            $t->jsonb('grants');
            $t->string('fingerprint', 64);
            $t->string('digest', 64)->unique('staff_invitations_digest_uq');
            $t->timestamp('expires_at');
            $t->timestamp('accepted_at')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->timestamps();
        });
        DB::statement('ALTER TABLE staff_invitations ADD CONSTRAINT staff_invitations_valid CHECK (accepted_at IS NULL OR cancelled_at IS NULL)');
        DB::statement('CREATE UNIQUE INDEX active_staff_invitation ON staff_invitations(email) WHERE accepted_at IS NULL AND cancelled_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_invitations');
    }
};
