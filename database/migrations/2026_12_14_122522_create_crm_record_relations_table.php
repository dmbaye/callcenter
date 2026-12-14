<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_record_relations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('crm_relationship_id')->constrained('crm_relationships')->cascadeOnDelete();
            $table->foreignId('from_record_id')->constrained('crm_records')->cascadeOnDelete();
            $table->foreignId('to_record_id')->constrained('crm_records')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['crm_relationship_id', 'from_record_id', 'to_record_id'], 'crm_record_relations_unique');
            $table->index(['team_id', 'from_record_id']);
            $table->index(['team_id', 'to_record_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_record_relations');
    }
};
