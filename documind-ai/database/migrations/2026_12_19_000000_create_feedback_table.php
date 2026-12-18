<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive: creates a new table only. No existing table or record is touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()
                ->constrained()->nullOnDelete();
            $table->string('name', 100)->nullable();
            $table->string('email', 190)->nullable();
            $table->unsignedTinyInteger('rating');
            $table->string('category', 30);
            $table->text('message');
            $table->string('status', 20)->default('new');
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index('category');
            $table->index('rating');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feedback');
    }
};
