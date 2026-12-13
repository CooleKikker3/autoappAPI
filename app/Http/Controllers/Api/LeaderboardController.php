<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\FuelUp;
use App\Models\Reservation;
use App\Models\User;
use App\Support\FuelLedger;
use Illuminate\Http\JsonResponse;

class LeaderboardController extends Controller
{
    /**
     * Het klassement: van iedereen de kilometers, het getankte bedrag en het
     * aantal reserveringen.
     *
     * Anders dan bij de prestaties zie je hier dus wél wat de anderen hebben
     * gedaan. Dat is het idee: het gaat om één auto die je samen deelt.
     *
     * De volgorde is die van de gebruikers zelf en niet van hoog naar laag.
     * Er zijn drie ranglijsten met elk een eigen winnaar, dus één sortering
     * zou toch niet kloppen; de app zet ze per lijst op volgorde.
     */
    public function index(): JsonResponse
    {
        $users = User::orderBy('id')->get();

        // Kilometers hangen aan wie de stand doorgeeft, precies zoals op de
        // brandstofpagina. Zonder grenzen tellen alle standen mee in plaats van
        // alleen die sinds de laatste tankbeurt.
        $kilometers = FuelLedger::kilometersBetween();

        $fuelled = FuelUp::query()
            ->selectRaw('user_id, SUM(amount_cents) as total')
            ->groupBy('user_id')
            ->pluck('total', 'user_id');

        // Geannuleerde reserveringen tellen niet mee: die zijn weggegooid en
        // staan alleen nog als teller bij de prestaties.
        $reservations = Reservation::query()
            ->selectRaw('user_id, COUNT(*) as total')
            ->groupBy('user_id')
            ->pluck('total', 'user_id');

        return response()->json([
            'entries' => $users->map(fn (User $user) => [
                'user' => UserResource::make($user),
                'kilometers' => (int) ($kilometers[$user->id] ?? 0),
                'fuelled_cents' => (int) ($fuelled[$user->id] ?? 0),
                'reservations' => (int) ($reservations[$user->id] ?? 0),
            ]),
        ]);
    }
}
