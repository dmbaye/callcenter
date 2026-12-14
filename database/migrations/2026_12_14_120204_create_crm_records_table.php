<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('crm_object_id')->constrained('crm_objects')->cascadeOnDelete();
            $table->string('display_name')->nullable();
            $table->string('primary_phone', 40)->nullable();
            $table->string('primary_email')->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['team_id', 'crm_object_id']);
            $table->index(['team_id', 'primary_phone']);
            $table->index(['team_id', 'primary_email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_records');
    }
};
