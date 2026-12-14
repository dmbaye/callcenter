<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_relationships', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_object_id')->constrained('crm_objects')->cascadeOnDelete();
            $table->foreignId('to_object_id')->constrained('crm_objects')->cascadeOnDelete();
            $table->string('name');
            $table->string('from_label')->nullable();
            $table->string('to_label')->nullable();
            $table->timestamps();

            $table->index(['team_id', 'from_object_id']);
            $table->index(['team_id', 'to_object_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_relationships');
    }
};
