<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brand_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users', 'id', 'brand_versions_user_id_fk')->restrictOnDelete();
            $t->jsonb('data');
            $t->timestamp('created_at');
            $t->timestamp('published_at')->nullable();
            $t->index(['branch_id', 'published_at', 'id'], 'brand_versions_branch_id_published_at_id_idx');

            $t->foreignId('branch_id')->nullable()->constrained('branches', 'id', 'brand_versions_branch_id_fk')->restrictOnDelete();
            $t->string('reason', 240)->default('Settings update');
            $t->string('base_version', 50)->default('0');
            $t->jsonb('changes')->default('{}');
            $t->jsonb('cutover')->nullable();
            $t->foreignId('publisher_id')->nullable()->constrained('users', 'id', 'brand_versions_publisher_id_fk')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brand_versions');
    }
};
