<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messaging_channels', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 32);
            $table->string('type', 32);
            $table->string('name');
            $table->string('external_id')->nullable();
            $table->text('access_token')->nullable();
            $table->text('refresh_token')->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->text('webhook_secret')->nullable();
            $table->json('settings')->nullable();
            $table->string('status', 32)->default('active');
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->index(['team_id', 'provider', 'type']);
            $table->unique(['team_id', 'provider', 'type', 'external_id'], 'messaging_channels_team_provider_type_external_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messaging_channels');
    }
};
