<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->json('advanced_preferences')->nullable();
        });
        Schema::create('ai_conversations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('title', 150);
            $t->timestamps();
            $t->index(['organization_id', 'user_id', 'updated_at']);
        });
        Schema::create('ai_turns', function (Blueprint $t) {
            $t->id();
            $t->foreignId('conversation_id')->constrained('ai_conversations')
                ->cascadeOnDelete();
            $t->uuid('request_id');
            $t->text('question');
            $t->text('answer');
            $t->string('mode', 20);
            $t->json('scope');
            $t->json('sources');
            $t->json('metrics');
            $t->string('model')->nullable();
            $t->unsignedInteger('duration_ms')->default(0);
            $t->unsignedInteger('input_tokens')->default(0);
            $t->unsignedInteger('output_tokens')->default(0);
            $t->string('feedback', 8)->nullable();
            $t->timestamps();
            $t->unique(['conversation_id', 'request_id']);
        });
        Schema::create('ai_turn_documents', function (Blueprint $t) {
            $t->foreignId('turn_id')->constrained('ai_turns')->cascadeOnDelete();
            $t->foreignId('document_id')->constrained()->cascadeOnDelete();
            $t->primary(['turn_id', 'document_id']);
            $t->index('document_id');
        });
        Schema::create('ai_summary_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('document_id')->constrained()->cascadeOnDelete();
            $t->string('style', 30);
            $t->string('model');
            $t->string('language', 2)->default('en');
            $t->string('status', 20)->default('pending');
            $t->json('chunk_ids');
            $t->json('sections');
            $t->unsignedInteger('cursor')->default(0);
            $t->string('error')->nullable();
            $t->timestamps();
            $t->index(['organization_id', 'user_id', 'created_at']);
        });
        Schema::create('workspace_invitations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->foreignId('invited_by')->nullable()->constrained('users')
                ->nullOnDelete();
            $t->string('email');
            $t->string('role', 20);
            $t->string('token_hash', 64)->unique();
            $t->timestamp('expires_at');
            $t->timestamp('accepted_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->timestamps();
            $t->index(['organization_id', 'email']);
        });
        Schema::create('workspace_activity', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->foreignId('actor_id')->nullable()->constrained('users')
                ->nullOnDelete();
            $t->string('event', 100);
            $t->string('subject_type', 40)->nullable();
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->timestamp('created_at');
            $t->index(['organization_id', 'created_at']);
        });
        Schema::create('workspace_notifications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('message', 255);
            $t->timestamp('read_at')->nullable();
            $t->timestamp('created_at');
            $t->index(['organization_id', 'user_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_notifications');
        Schema::dropIfExists('workspace_activity');
        Schema::dropIfExists('workspace_invitations');
        Schema::dropIfExists('ai_summary_runs');
        Schema::dropIfExists('ai_turn_documents');
        Schema::dropIfExists('ai_turns');
        Schema::dropIfExists('ai_conversations');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('advanced_preferences'));
    }
};
