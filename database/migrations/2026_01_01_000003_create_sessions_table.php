<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sessions', function (Blueprint $t) {
            $t->string('id')->primary('sessions_pkey');
            $t->foreignId('user_id')->nullable()->index('sessions_user_id_idx')->constrained('users', 'id', 'sessions_user_id_fk')->restrictOnDelete();
            $t->string('ip_address', 45)->nullable();
            $t->text('user_agent')->nullable();
            $t->longText('payload');
            $t->integer('last_activity')->index('sessions_last_activity_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
    }
};
