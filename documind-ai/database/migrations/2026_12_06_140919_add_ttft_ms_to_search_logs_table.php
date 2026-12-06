<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table(
            'search_logs',
            function (Blueprint $table) {

                $table->unsignedInteger('ttft_ms')
                    ->nullable();
            }
        );
    }

    public function down(): void
    {
        Schema::table(
            'search_logs',
            function (Blueprint $table) {

                $table->dropColumn('ttft_ms');
            }
        );
    }
};
