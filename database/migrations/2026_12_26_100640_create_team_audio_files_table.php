<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('team_audio_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20)->default('ivr'); // ivr|moh|general
            $table->string('name');
            $table->string('disk');
            $table->string('path');
            $table->string('asterisk_sound')->nullable(); // sound name (no extension) relative to Asterisk sounds dir
            $table->string('asterisk_path')->nullable();
            $table->unsignedInteger('size')->default(0);
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['team_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('team_audio_files');
    }
};
