<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('failed_jobs', function (Blueprint $t) {
            $t->id();
            $t->string('uuid')->unique('failed_jobs_uuid_uq');
            $t->string('connection');
            $t->string('queue');
            $t->longText('payload');
            $t->longText('exception');
            $t->timestamp('failed_at')->useCurrent();

            $t->index(['connection', 'queue', 'failed_at'], 'failed_jobs_connection_queue_failed_at_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('failed_jobs');
    }
};
