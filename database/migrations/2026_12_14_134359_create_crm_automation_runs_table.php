<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_automation_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('crm_automation_id')->constrained('crm_automations')->cascadeOnDelete();
            $table->foreignId('crm_record_id')->nullable()->constrained('crm_records')->nullOnDelete();
            $table->string('trigger');
            $table->string('status', 20)->default('success');
            $table->json('meta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_automation_runs');
    }
};
