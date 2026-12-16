<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discovery_revisions', function (Blueprint $t) {
            $t->id();
            $t->string('scope', 150);
            $t->foreignId('author_id')->constrained('users', indexName: 'discovery_author_fk')->restrictOnDelete();
            $t->foreignId('publisher_id')->nullable()->constrained('users', indexName: 'discovery_publisher_fk')->restrictOnDelete();
            $t->foreignId('base_id')->nullable()->constrained('discovery_revisions', indexName: 'discovery_base_fk')->restrictOnDelete();
            $t->string('reason');
            $t->jsonb('data');
            $t->timestampTz('created_at')->useCurrent();
            $t->timestampTz('published_at')->nullable();
            $t->index(['scope', 'published_at', 'id'], 'discovery_scope_versions');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discovery_revisions');
    }
};
