<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {

            $table->string('embedding_status')
                ->default('pending');

            $table->unsignedInteger('chunk_count')
                ->default(0);

            $table->unsignedBigInteger('embedding_tokens')
                ->default(0);

            $table->string('embedding_model')
                ->nullable();

            $table->timestamp('embedded_at')
                ->nullable();

            $table->text('embedding_error')
                ->nullable();

            $table->index([
                'organization_id',
                'embedding_status',
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {

            $table->dropIndex([
                'organization_id',
                'embedding_status',
            ]);

            $table->dropColumn([
                'embedding_status',
                'chunk_count',
                'embedding_tokens',
                'embedding_model',
                'embedded_at',
                'embedding_error',
            ]);
        });
    }
};
