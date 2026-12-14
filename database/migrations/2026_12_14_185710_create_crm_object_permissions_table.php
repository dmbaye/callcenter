<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_object_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('crm_object_id')->constrained('crm_objects')->cascadeOnDelete();
            $table->string('role', 32);
            $table->boolean('can_view')->default(false);
            $table->boolean('can_records')->default(false);
            $table->boolean('can_configure')->default(false);
            $table->boolean('can_export')->default(false);
            $table->timestamps();

            $table->unique(['crm_object_id', 'role']);
            $table->index(['team_id', 'role']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_object_permissions');
    }
};
