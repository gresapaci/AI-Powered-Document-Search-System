<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_collections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->text('description')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'name']);
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->foreignId('collection_id')->nullable()
                ->constrained('document_collections')->nullOnDelete();
            $table->json('tags')->nullable();
            $table->index(['organization_id', 'collection_id']);
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropIndex(['organization_id', 'collection_id']);
            $table->dropConstrainedForeignId('collection_id');
            $table->dropColumn('tags');
        });
        Schema::dropIfExists('document_collections');
    }
};
