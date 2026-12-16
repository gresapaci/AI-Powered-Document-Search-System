<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->unsignedInteger('embedding_total')->default(0);
            $table->unsignedInteger('embedding_processed')->default(0);
            // Identifies the job chain that currently owns this document.
            $table->uuid('embedding_run')->nullable();
            $table->timestamp('embedding_resume_at')->nullable();
            $table->unsignedSmallInteger('embedding_retries')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropColumn([
                'embedding_total',
                'embedding_processed',
                'embedding_run',
                'embedding_resume_at',
                'embedding_retries',
            ]);
        });
    }
};
