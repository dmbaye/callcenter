<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('messaging_reactions');
    }

    public function down(): void
    {
        Schema::create('messaging_reactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('messaging_message_id')->constrained('messaging_messages')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('emoji', 16);
            $table->string('source', 20)->default('app');
            $table->string('external_actor_id')->nullable();
            $table->timestamps();
        });
    }
};
