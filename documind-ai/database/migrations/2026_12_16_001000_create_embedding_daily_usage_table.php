<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per Pacific-time day, shared by every workspace and worker
        // because the Gemini quota belongs to the whole project.
        Schema::create('embedding_daily_usage', function (Blueprint $table) {
            $table->date('day')->primary();
            $table->unsignedInteger('items')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('embedding_daily_usage');
    }
};
