<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('call_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('linkedid', 64);
            $table->string('uniqueid', 64)->nullable();
            $table->string('direction', 16); // inbound|outbound|internal
            $table->string('status', 24); // answered|missed|abandoned|failed|voicemail|system
            $table->string('disposition', 32)->nullable(); // raw Asterisk disposition
            $table->string('hangup_reason', 64)->nullable();
            $table->string('queue_name')->nullable();
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('agent_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('agent_extension', 20)->nullable();
            $table->string('caller', 64)->nullable();
            $table->string('callee', 64)->nullable();
            $table->string('caller_name')->nullable();
            $table->timestamp('started_at')->nullable()->index();
            $table->timestamp('answered_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->unsignedInteger('ring_seconds')->default(0);
            $table->unsignedInteger('talk_seconds')->default(0);
            $table->unsignedInteger('hold_seconds')->default(0);
            $table->unsignedInteger('acw_seconds')->default(0);
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->boolean('is_answered')->default(false);
            $table->boolean('is_abandoned')->default(false);
            $table->boolean('within_service_level')->nullable();
            $table->foreignId('call_outcome_id')->nullable()->constrained('call_outcomes')->nullOnDelete();
            $table->string('outcome', 32)->nullable(); // business outcome (customizable mapping target)
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->unique(['team_id', 'linkedid']);
            $table->index(['team_id', 'started_at']);
            $table->index(['team_id', 'agent_user_id', 'started_at']);
            $table->index(['team_id', 'queue_name', 'started_at']);
            $table->index(['team_id', 'campaign_id', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('call_sessions');
    }
};
