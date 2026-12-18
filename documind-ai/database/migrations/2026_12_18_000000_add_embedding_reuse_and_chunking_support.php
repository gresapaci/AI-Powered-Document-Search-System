<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            // Why indexing is paused: budget, provider_daily or provider_limit.
            $table->string('embedding_pause_reason', 20)->nullable();
            // Chunk size, overlap and tail length used for this document.
            $table->json('chunking')->nullable();
        });

        // Lets a workspace reuse vectors of identical text.
        Schema::table('document_chunks', function (Blueprint $table) {
            $table->index(['organization_id', 'content_hash'], 'document_chunks_org_hash_index');
        });

        Schema::table('embedding_daily_usage', function (Blueprint $table) {
            $table->unsignedInteger('requests')->default(0);
            $table->unsignedInteger('rejected')->default(0);
            $table->unsignedInteger('cache_hits')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('embedding_daily_usage', function (Blueprint $table) {
            $table->dropColumn(['requests', 'rejected', 'cache_hits']);
        });

        Schema::table('document_chunks', function (Blueprint $table) {
            $table->dropIndex('document_chunks_org_hash_index');
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->dropColumn(['embedding_pause_reason', 'chunking']);
        });
    }
};
