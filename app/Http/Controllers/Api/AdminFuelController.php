<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\FuelUpResource;
use App\Models\FuelUp;
use App\Models\OdometerReading;
use App\Models\User;
use App\Support\FuelLedger;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminFuelController extends Controller
{
    /**
     * Een tankbeurt invoeren op naam van iemand anders, eventueel met een
     * moment in het verleden.
     *
     * Net als bij een gewone tankbeurt hoort er een kilometerstand bij. Die
     * komt op naam van wie er tankte, op hetzelfde moment, en moet passen
     * tussen de standen ervoor en erna.
     *
     * Komt de tankbeurt tussen twee bestaande tankbeurten in, dan knipt hij de
     * periode van de tankbeurt daarna in tweeën. Die volgende tankbeurt wordt
     * daarom opnieuw verdeeld over alleen de kilometers die nog bij hem
     * horen; anders zouden de kilometers van vóór deze tankbeurt twee keer
     * betaald worden. Het bedrag en wie er betaalde blijven daar gewoon
     * staan, en de tankbeurten dáárna veranderen niet.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'amount_cents' => ['required', 'integer', 'min:1', 'max:'.FuelUp::MAX_AMOUNT_CENTS],
            'kilometers' => ['required', 'integer', 'min:0', 'max:'.OdometerReading::MAX_KILOMETERS],
            // Het moment van tanken. Laat je het weg, dan is het nu.
            'recorded_at' => ['sometimes', 'date', 'before_or_equal:now'],
        ], [
            'amount_cents.max' => 'Dat lijkt me wat veel voor één tankbeurt.',
            'kilometers.max' => 'Zoveel kilometer past niet op de teller.',
            'recorded_at.before_or_equal' => 'Een tankbeurt uit de toekomst kan niet.',
        ]);

        $at = isset($data['recorded_at']) ? Carbon::parse($data['recorded_at']) : Carbon::now();
        $payer = User::findOrFail($data['user_id']);

        OdometerReading::ensureFitsAt($data['kilometers'], $at);

        $fuelUp = DB::transaction(function () use ($data, $at, $payer) {
            // Opzoeken vóór er iets bijkomt, anders vindt hij zichzelf.
            $previous = FuelUp::where('created_at', '<=', $at)
                ->orderByDesc('created_at')->orderByDesc('id')->first();

            $next = FuelUp::where('created_at', '>', $at)
                ->orderBy('created_at')->orderBy('id')->first();

            $reading = new OdometerReading(['kilometers' => $data['kilometers']]);
            $reading->user()->associate($payer);
            // Het moment bepaalt de plek in de historie, zie AdminOdometerController.
            $reading->created_at = $at;
            $reading->updated_at = $at;
            $reading->save();

            $fuelUp = new FuelUp([
                'amount_cents' => $data['amount_cents'],
                'kilometers' => 0,
                'last_reading_id' => $reading->id,
            ]);
            $fuelUp->user()->associate($payer);
            $fuelUp->created_at = $at;
            $fuelUp->updated_at = $at;
            $fuelUp->save();

            FuelLedger::settle($fuelUp, FuelLedger::kilometersBetween($previous, $fuelUp));

            if ($next) {
                FuelLedger::settle($next, FuelLedger::kilometersBetween($fuelUp, $next));
            }

            return $fuelUp;
        });

        return FuelUpResource::make($fuelUp->load(['user', 'shares.user']))
            ->response()
            ->setStatusCode(201);
    }
}
