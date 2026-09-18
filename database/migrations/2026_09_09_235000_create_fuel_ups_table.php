<?php

use App\Models\FuelUp;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Een tankbeurt en de verdeling die daarbij hoort.
     *
     * De verdeling wordt bij het tanken vastgelegd en daarna niet meer
     * herrekend. Wordt er later een kilometerstand weggehaald, dan verandert de
     * afrekening van toen dus niet meer — anders zou het saldo van iedereen
     * met terugwerkende kracht kunnen schuiven.
     */
    public function up(): void
    {
        Schema::create('fuel_ups', function (Blueprint $table) {
            $table->id();
            // Wie er heeft getankt en dus heeft voorgeschoten.
            $table->foreignIdFor(User::class)->constrained()->cascadeOnDelete();
            // Bedragen in hele centen, zodat er niets wegvalt in afrondingen.
            $table->unsignedInteger('amount_cents');
            // De kilometers die over de anderen verdeeld zijn.
            $table->unsignedInteger('kilometers');
            // De hoogste id van een kilometerstand op het moment van tanken.
            // Daarmee weten we welke standen daarná zijn doorgegeven.
            //
            // Dit gaat op volgnummer en niet op tijdstip, omdat tijdstempels
            // maar tot op de seconde nauwkeurig zijn: een stand die in dezelfde
            // seconde wordt ingevoerd zou anders aan de verkeerde kant vallen.
            // Bewust zonder foreign key: wordt die stand later weggehaald, dan
            // klopt het volgnummer nog steeds.
            $table->unsignedBigInteger('last_reading_id')->default(0);
            $table->timestamps();

            $table->index('created_at');
        });

        Schema::create('fuel_up_shares', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(FuelUp::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(User::class)->constrained()->cascadeOnDelete();
            $table->unsignedInteger('kilometers');
            $table->unsignedInteger('amount_cents');
            $table->timestamps();

            $table->unique(['fuel_up_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fuel_up_shares');
        Schema::dropIfExists('fuel_ups');
    }
};
