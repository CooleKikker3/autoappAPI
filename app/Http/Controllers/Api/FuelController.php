<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\FuelUpResource;
use App\Http\Resources\UserResource;
use App\Models\FuelUp;
use App\Models\OdometerReading;
use App\Models\User;
use App\Support\FuelLedger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FuelController extends Controller
{
    /** Zoveel tankbeurten komen er standaard mee terug. */
    public const RECENT_FUEL_UPS = 10;

    /**
     * Alles wat de brandstofpagina nodig heeft: wie er sinds de laatste
     * tankbeurt heeft gereden, hoe iedereen ervoor staat, en de laatste
     * tankbeurten.
     */
    public function index(): JsonResponse
    {
        $users = User::orderBy('id')->get();
        $last = FuelUp::mostRecent();

        $kilometers = FuelLedger::kilometersSinceLastFuelUp();
        $balances = FuelLedger::balances();

        $fuelUps = FuelUp::with(['user', 'shares.user'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::RECENT_FUEL_UPS)
            ->get();

        return response()->json([
            'since_last_fuel_up' => [
                // Null als er nog nooit getankt is; dan tellen alle standen mee.
                'at' => $last?->created_at->toIso8601String(),
                'kilometers' => (int) $kilometers->sum(),
                // De laatst doorgegeven stand, zodat de app weet waar de
                // rolletjes moeten beginnen als je gaat tanken.
                'odometer' => OdometerReading::mostRecent()?->kilometers,
                'per_user' => $users->map(fn (User $user) => [
                    'user' => UserResource::make($user),
                    'kilometers' => (int) ($kilometers[$user->id] ?? 0),
                ]),
            ],
            'balances' => $users->map(fn (User $user) => [
                'user' => UserResource::make($user),
                'balance_cents' => (int) ($balances[$user->id] ?? 0),
            ]),
            'fuel_ups' => FuelUpResource::collection($fuelUps),
        ]);
    }

    /**
     * Geef door dat je hebt getankt: het bedrag én de kilometerstand op dat
     * moment.
     *
     * Die stand hoort erbij. Rijd je tweehonderd kilometer en ga je daarna
     * tanken zonder de stand door te geven, dan zouden die kilometers pas bij
     * de vólgende afrekening meetellen — en betaalde jij ze niet. Door de stand
     * hier vast te leggen, komen ze op naam van degene die tankt en gaan ze
     * meteen mee in deze verdeling.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'amount_cents' => ['required', 'integer', 'min:1', 'max:'.FuelUp::MAX_AMOUNT_CENTS],
            'kilometers' => ['required', 'integer', 'min:0', 'max:'.OdometerReading::MAX_KILOMETERS],
        ], [
            'amount_cents.max' => 'Dat lijkt me wat veel voor één tankbeurt.',
            'kilometers.max' => 'Zoveel kilometer past niet op de teller.',
        ]);

        OdometerReading::ensureNotBelowPrevious($data['kilometers']);

        $fuelUp = DB::transaction(function () use ($data, $request) {
            // Eerst de stand vastleggen; die kilometers tellen nog mee.
            $reading = new OdometerReading(['kilometers' => $data['kilometers']]);
            $reading->user()->associate($request->user());
            $reading->save();

            // En dan pas verdelen, zodat de zojuist gereden kilometers meedoen.
            $kilometers = FuelLedger::kilometersSinceLastFuelUp();
            $shares = FuelLedger::split($data['amount_cents'], $kilometers, $request->user()->id);

            $fuelUp = new FuelUp([
                'amount_cents' => $data['amount_cents'],
                'kilometers' => (int) $kilometers->sum(),
                // Vanaf deze stand tellen de kilometers voor de vólgende beurt.
                'last_reading_id' => $reading->id,
            ]);

            $fuelUp->user()->associate($request->user());
            $fuelUp->save();

            foreach ($shares as $userId => $amountCents) {
                $fuelUp->shares()->create([
                    'user_id' => $userId,
                    'kilometers' => (int) ($kilometers[$userId] ?? 0),
                    'amount_cents' => $amountCents,
                ]);
            }

            return $fuelUp;
        });

        return FuelUpResource::make($fuelUp->load(['user', 'shares.user']))
            ->response()
            ->setStatusCode(201);
    }
}
