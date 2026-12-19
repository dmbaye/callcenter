<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qa_evaluations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('call_recording_id')->nullable()->constrained('call_recordings')->nullOnDelete();
            $table->string('call_uniqueid')->nullable();
            $table->string('call_linkedid')->nullable();
            $table->foreignId('agent_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('evaluator_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('scorecard_id')->constrained('qa_scorecards')->restrictOnDelete();
            $table->string('status', 32)->default('draft');
            $table->decimal('total_score', 5, 2)->nullable();
            $table->boolean('passed')->nullable();
            $table->boolean('auto_failed')->default(false);
            $table->text('general_notes')->nullable();
            $table->text('dispute_reason')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('failed_notified_at')->nullable();
            $table->timestamps();

            $table->index(['team_id', 'status']);
            $table->index(['team_id', 'agent_id', 'status']);
            $table->index(['team_id', 'call_recording_id']);
            $table->index(['team_id', 'call_uniqueid']);
            $table->index(['team_id', 'call_recording_id', 'scorecard_id', 'agent_id'], 'qa_evaluations_call_scorecard_agent_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qa_evaluations');
    }
};
