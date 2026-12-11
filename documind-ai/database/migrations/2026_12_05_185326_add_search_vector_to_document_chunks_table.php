<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement("
            ALTER TABLE document_chunks
            ADD COLUMN search_vector tsvector
            GENERATED ALWAYS AS (
                to_tsvector('simple', content)
            ) STORED
        ");

        DB::statement('
            CREATE INDEX document_chunks_search_vector_gin
            ON document_chunks
            USING GIN (search_vector)
        ');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('
            DROP INDEX IF EXISTS
            document_chunks_search_vector_gin
        ');

        DB::statement('
            ALTER TABLE document_chunks
            DROP COLUMN IF EXISTS search_vector
        ');
    }
};
