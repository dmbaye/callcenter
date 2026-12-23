<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messaging_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('messaging_conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('messaging_channel_id')->constrained()->cascadeOnDelete();
            $table->string('direction', 16);
            $table->string('external_message_id')->nullable();
            $table->string('sender_type', 16);
            $table->foreignId('sender_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body')->nullable();
            $table->json('payload')->nullable();
            $table->string('status', 32)->default('received');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index(['messaging_conversation_id', 'created_at']);
            $table->unique(['messaging_channel_id', 'external_message_id'], 'messaging_messages_channel_external_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messaging_messages');
    }
};
