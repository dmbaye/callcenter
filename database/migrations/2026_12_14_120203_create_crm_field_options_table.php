<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_field_options', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('crm_field_id')->constrained('crm_fields')->cascadeOnDelete();
            $table->string('label');
            $table->string('value');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['crm_field_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_field_options');
    }
};
