<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Wie beheerder is mag standen voor een ander invoeren, ook met terugwerkende
     * kracht. Dat is er voor één persoon, maar een vlag op de gebruiker is
     * eerlijker dan ergens een naam of een id in de code vastleggen.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_admin')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_admin');
        });
    }
};
