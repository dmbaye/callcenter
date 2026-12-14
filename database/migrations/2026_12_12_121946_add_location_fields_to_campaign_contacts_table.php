<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaign_contacts', function (Blueprint $table) {
            $table->string('country')->nullable()->after('email');
            $table->string('region')->nullable()->after('country');
            $table->string('cercle')->nullable()->after('region');
            $table->string('commune')->nullable()->after('cercle');
            $table->string('address')->nullable()->after('commune');
        });
    }

    public function down(): void
    {
        Schema::table('campaign_contacts', function (Blueprint $table) {
            $table->dropColumn(['country', 'region', 'cercle', 'commune', 'address']);
        });
    }
};
