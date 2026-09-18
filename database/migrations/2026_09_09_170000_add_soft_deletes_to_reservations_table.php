<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Een geannuleerde reservering wordt niet meer weggegooid maar gemerkt met
     * `deleted_at`. Zo tellen de prestaties voor annuleren mee, en weten we ook
     * wanneer je hebt geannuleerd.
     */
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
