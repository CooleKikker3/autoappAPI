<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\OdometerReadingResource;
use App\Models\OdometerReading;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminOdometerController extends Controller
{
    /**
     * Een kilometerstand invoeren op naam van iemand anders, eventueel met een
     * moment in het verleden.
     *
     * Dit is er omdat niet iedereen zijn stand doorgeeft. Rijdt Thijs en meldt
     * hij niets, dan komen zijn kilometers bij de volgende die wél een stand
     * invoert — en betaalt die ook zijn brandstof. Met dit endpoint zet je dat
     * achteraf recht.
     *
     * De gewone route `POST /api/odometer` blijft wat hij was: die zet een
     * stand op jouw eigen naam, van nu, en weigert alles wat lager is dan de
     * laatste. Hier mag het ertussen, en daarom wordt er aan twee kanten
     * gecontroleerd in plaats van aan één.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'kilometers' => ['required', 'integer', 'min:0', 'max:'.OdometerReading::MAX_KILOMETERS],
            // Het moment waarop de stand is afgelezen. Laat je hem weg, dan is
            // het nu en gedraagt dit zich als een gewone stand achteraan.
            'recorded_at' => ['sometimes', 'date', 'before_or_equal:now'],
        ], [
            'kilometers.max' => 'Zoveel kilometer past niet op de teller.',
            'recorded_at.before_or_equal' => 'Een stand uit de toekomst kan niet.',
        ]);

        $at = isset($data['recorded_at']) ? Carbon::parse($data['recorded_at']) : Carbon::now();

        OdometerReading::ensureFitsAt($data['kilometers'], $at);

        $reading = new OdometerReading(['kilometers' => $data['kilometers']]);
        $reading->user()->associate(User::findOrFail($data['user_id']));

        // Het moment van aflezen is hier ook de volgorde in de historie: zowel
        // de lijst als `FuelLedger::legs()` sorteren op `created_at`. Zonder
        // dit zou een stand van vorige week achteraan belanden.
        $reading->created_at = $at;
        $reading->updated_at = $at;

        $reading->save();
        $reading->load('user');

        return OdometerReadingResource::make($reading)->response()->setStatusCode(201);
    }

    /**
     * Een stand weghalen, van wie dan ook. De gewone route mag alleen je eigen
     * standen verwijderen; een beheerder repareert ook de vergissing van een
     * ander.
     */
    public function destroy(OdometerReading $odometer): JsonResponse
    {
        $odometer->delete();

        return response()->json(['message' => 'Kilometerstand verwijderd.']);
    }
}
