<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_fields', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('crm_object_id')->constrained('crm_objects')->cascadeOnDelete();
            $table->string('name');
            $table->string('slug', 100);
            $table->string('type', 30);
            $table->string('label')->nullable();
            $table->string('description')->nullable();
            $table->boolean('is_required')->default(false);
            $table->boolean('is_unique')->default(false);
            $table->boolean('is_searchable')->default(false);
            $table->boolean('is_active')->default(true);
            $table->boolean('show_in_list')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->json('config')->nullable();
            $table->json('validation')->nullable();
            $table->timestamps();

            $table->unique(['team_id', 'crm_object_id', 'slug']);
            $table->index(['crm_object_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_fields');
    }
};
