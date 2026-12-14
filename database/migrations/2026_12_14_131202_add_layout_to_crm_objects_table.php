<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crm_objects', function (Blueprint $table): void {
            $table->json('layout')->nullable()->after('primary_field_id');
        });
    }

    public function down(): void
    {
        Schema::table('crm_objects', function (Blueprint $table): void {
            $table->dropColumn('layout');
        });
    }
};
