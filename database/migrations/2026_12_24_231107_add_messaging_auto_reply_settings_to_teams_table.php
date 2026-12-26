<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->foreignId('messaging_hours_queue_id')->nullable()->after('wrap_up_outcomes')->constrained('call_queues')->nullOnDelete();
            $table->boolean('messaging_auto_reply_enabled')->default(false)->after('messaging_hours_queue_id');
            $table->text('messaging_closed_message')->nullable()->after('messaging_auto_reply_enabled');
            $table->text('messaging_holiday_message')->nullable()->after('messaging_closed_message');
            $table->text('messaging_emergency_message')->nullable()->after('messaging_holiday_message');
        });
    }

    public function down(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->dropConstrainedForeignId('messaging_hours_queue_id');
            $table->dropColumn([
                'messaging_auto_reply_enabled',
                'messaging_closed_message',
                'messaging_holiday_message',
                'messaging_emergency_message',
            ]);
        });
    }
};
