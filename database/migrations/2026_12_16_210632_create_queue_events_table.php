<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('queue_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->timestamp('occurred_at')->nullable()->index();
            $table->string('call_id', 64)->nullable()->index(); // Asterisk queue_log callid/linkedid
            $table->string('queue_name')->nullable()->index();
            $table->string('agent')->nullable(); // raw agent/device
            $table->foreignId('agent_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 64)->index();
            $table->string('data1')->nullable();
            $table->string('data2')->nullable();
            $table->string('data3')->nullable();
            $table->string('data4')->nullable();
            $table->string('data5')->nullable();
            $table->unsignedInteger('hold_seconds')->nullable();
            $table->unsignedInteger('talk_seconds')->nullable();
            $table->unsignedInteger('position')->nullable();
            $table->string('source_hash', 64);
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->unique(['team_id', 'source_hash']);
            $table->index(['team_id', 'occurred_at']);
            $table->index(['team_id', 'queue_name', 'occurred_at']);
            $table->index(['team_id', 'agent_user_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('queue_events');
    }
};
