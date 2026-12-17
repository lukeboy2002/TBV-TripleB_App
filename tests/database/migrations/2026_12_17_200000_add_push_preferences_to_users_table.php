<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Welke meldingen op de telefoon iemand wil (app): chat, genoemd worden, verjaardagen. Leeg = alles aan.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('push_preferences')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('push_preferences');
        });
    }
};
