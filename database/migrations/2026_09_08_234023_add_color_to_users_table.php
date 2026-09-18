<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // De kleur waarmee deze gebruiker in de agenda te herkennen is.
            // Uniek, zodat twee mensen nooit dezelfde kleur hebben. Leeg
            // betekent: nog niet gekozen.
            $table->string('color', 7)->nullable()->unique()->after('user_token');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('color');
        });
    }
};
