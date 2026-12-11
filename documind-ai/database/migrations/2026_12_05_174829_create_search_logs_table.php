<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('search_logs', function (Blueprint $table) {

            $table->id();

            $table->foreignId('organization_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('user_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();

            $table->text('query');

            $table->string('model')->nullable();

            $table->unsignedInteger('sources_count')
                ->default(0);

            $table->unsignedInteger('retrieval_ms')
                ->default(0);

            $table->unsignedInteger('generation_ms')
                ->default(0);

            $table->unsignedInteger('total_ms')
                ->default(0);

            $table->unsignedInteger('input_tokens')
                ->default(0);

            $table->unsignedInteger('output_tokens')
                ->default(0);

            $table->timestamps();

            $table->index([
                'organization_id',
                'created_at',
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_logs');
    }
};
