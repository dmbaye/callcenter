<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messaging_conversations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('messaging_channel_id')->constrained()->cascadeOnDelete();
            $table->foreignId('crm_record_id')->nullable()->constrained('crm_records')->nullOnDelete();
            $table->string('external_conversation_id')->nullable();
            $table->string('contact_external_id');
            $table->string('contact_name')->nullable();
            $table->string('contact_handle')->nullable();
            $table->foreignId('assigned_to_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 32)->default('open');
            $table->timestamp('last_message_at')->nullable();
            $table->text('last_message_preview')->nullable();
            $table->unsignedInteger('unread_count')->default(0);
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['team_id', 'status', 'last_message_at']);
            $table->index(['messaging_channel_id', 'contact_external_id'], 'messaging_conversations_channel_contact_index');
            $table->unique(['messaging_channel_id', 'external_conversation_id'], 'messaging_conversations_channel_external_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messaging_conversations');
    }
};
