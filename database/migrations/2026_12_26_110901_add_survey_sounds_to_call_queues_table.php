<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('call_queues', function (Blueprint $table) {
            $table->string('survey_prompt_sound')->nullable()->after('survey_enabled');
            $table->string('survey_thanks_sound')->nullable()->after('survey_prompt_sound');
        });
    }

    public function down(): void
    {
        Schema::table('call_queues', function (Blueprint $table) {
            $table->dropColumn(['survey_prompt_sound', 'survey_thanks_sound']);
        });
    }
};
