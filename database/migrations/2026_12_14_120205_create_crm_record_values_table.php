<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_record_values', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('crm_record_id')->constrained('crm_records')->cascadeOnDelete();
            $table->foreignId('crm_field_id')->constrained('crm_fields')->cascadeOnDelete();
            $table->string('value_string')->nullable();
            $table->text('value_text')->nullable();
            $table->bigInteger('value_number')->nullable();
            $table->decimal('value_decimal', 18, 4)->nullable();
            $table->boolean('value_boolean')->nullable();
            $table->date('value_date')->nullable();
            $table->dateTime('value_datetime')->nullable();
            $table->json('value_json')->nullable();
            $table->timestamps();

            $table->unique(['crm_record_id', 'crm_field_id']);
            $table->index(['team_id', 'crm_field_id']);
            $table->index(['crm_field_id', 'value_string']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_record_values');
    }
};
