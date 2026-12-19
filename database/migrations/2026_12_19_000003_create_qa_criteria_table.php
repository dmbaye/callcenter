<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qa_criteria', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('topic_id')->constrained('qa_topics')->cascadeOnDelete();
            $table->string('label');
            $table->text('help_text')->nullable();
            $table->string('type', 32);
            $table->jsonb('options_json')->nullable();
            $table->decimal('max_points', 6, 2);
            $table->boolean('is_auto_fail')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['team_id', 'topic_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qa_criteria');
    }
};
