<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qa_evaluation_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('evaluation_id')->constrained('qa_evaluations')->cascadeOnDelete();
            $table->foreignUuid('criterion_id')->constrained('qa_criteria')->restrictOnDelete();
            $table->decimal('score_value', 6, 2)->nullable();
            $table->string('selected_option')->nullable();
            $table->text('comment')->nullable();
            $table->unsignedInteger('audio_timestamp_start')->nullable();
            $table->unsignedInteger('audio_timestamp_end')->nullable();
            $table->timestamps();

            $table->unique(['evaluation_id', 'criterion_id']);
            $table->index(['team_id', 'evaluation_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qa_evaluation_items');
    }
};
