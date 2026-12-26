<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messaging_conversations', function (Blueprint $table) {
            $table->string('outcome', 60)->nullable()->after('status');
            $table->text('outcome_note')->nullable()->after('outcome');
            $table->timestamp('closed_at')->nullable()->after('outcome_note');
        });
    }

    public function down(): void
    {
        Schema::table('messaging_conversations', function (Blueprint $table) {
            $table->dropColumn(['outcome', 'outcome_note', 'closed_at']);
        });
    }
};
