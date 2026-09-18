<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\OdometerReadingResource;
use App\Models\OdometerReading;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class OdometerController extends Controller
{
    /**
     * Hoeveel standen de app standaard terugkrijgt. Genoeg voor het lijstje op
     * het homescherm; met ?limit= vraag je er meer op.
     */
    public const DEFAULT_LIMIT = 10;

    /**
     * De doorgegeven kilometerstanden, de nieuwste eerst. Het gaat om één auto,
     * dus iedereen ziet ze allemaal.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'limit' => ['sometimes', 'integer', 'min:1', 'max:200'],
        ]);

        $readings = OdometerReading::with('user')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($filters['limit'] ?? self::DEFAULT_LIMIT)
            ->get();

        return OdometerReadingResource::collection($readings);
    }

    /**
     * Geef een nieuwe kilometerstand door.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'kilometers' => ['required', 'integer', 'min:0', 'max:'.OdometerReading::MAX_KILOMETERS],
        ], [
            'kilometers.max' => 'Zoveel kilometer past niet op de teller.',
        ]);

        OdometerReading::ensureNotBelowPrevious($data['kilometers']);

        $reading = new OdometerReading($data);
        $reading->user()->associate($request->user());
        $reading->save();

        $reading->setRelation('user', $request->user());

        return OdometerReadingResource::make($reading)->response()->setStatusCode(201);
    }

    /**
     * Haal een stand weg die je zelf hebt doorgegeven.
     *
     * Dit is er zodat een vergissing te herstellen is. Zonder deze mogelijkheid
     * zou één keer te hoog invoeren betekenen dat elke volgende, kloppende
     * stand geweigerd wordt omdat hij lager is.
     */
    public function destroy(Request $request, OdometerReading $odometer): JsonResponse
    {
        if ($odometer->user_id !== $request->user()->id) {
            throw new AccessDeniedHttpException('Deze stand heeft iemand anders doorgegeven.');
        }

        $odometer->delete();

        return response()->json(['message' => 'Kilometerstand verwijderd.']);
    }
}
