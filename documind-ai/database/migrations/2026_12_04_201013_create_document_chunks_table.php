
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_chunks', function (Blueprint $table) {

            $table->id();

            $table->foreignId('organization_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('document_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->unsignedInteger('chunk_index');

            $table->unsignedInteger('page_number');

            $table->longText('content');

            $table->unsignedInteger('word_count');

            $table->string('content_hash', 64);

            $table->string('embedding_model');

            $table->timestamps();

            $table->unique([
                'document_id',
                'chunk_index',
            ]);

            $table->index([
                'organization_id',
                'document_id',
            ]);
        });

        if (DB::getDriverName() === 'pgsql') {

            DB::statement(
                'CREATE EXTENSION IF NOT EXISTS vector'
            );

            DB::statement(
                'ALTER TABLE document_chunks
                 ADD COLUMN embedding vector(1024) NOT NULL'
            );

            DB::statement(
                'CREATE INDEX document_chunks_embedding_hnsw
                 ON document_chunks
                 USING hnsw (embedding vector_cosine_ops)'
            );

        } else {

            Schema::table(
                'document_chunks',
                function (Blueprint $table) {
                    $table->text('embedding');
                }
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('document_chunks');
    }
};
