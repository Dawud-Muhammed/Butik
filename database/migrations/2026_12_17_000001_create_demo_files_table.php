<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demo_files', function (Blueprint $table) {
            $table->string('disk', 10);
            $table->string('path', 512);
            $table->binary('content');
            $table->integer('size');
            $table->string('mime');
            $table->bigInteger('modified');
            $table->primary(['disk', 'path']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demo_files');
    }
};
