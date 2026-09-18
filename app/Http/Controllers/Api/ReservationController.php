<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ReservationResource;
use App\Models\Reservation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class ReservationController extends Controller
{
    /**
     * Alle reserveringen, oplopend op startdatum. Iedereen ziet elkaars
     * reserveringen: het gaat om dezelfde auto.
     *
     * Optioneel te beperken met ?from= en ?to= (bijvoorbeeld één maand).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date'],
        ]);

        $reservations = Reservation::with('user')
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->where('ends_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->where('starts_at', '<=', $to))
            ->orderBy('starts_at')
            ->get();

        return ReservationResource::collection($reservations);
    }

    /**
     * Reserveer de auto op naam van de ingelogde gebruiker.
     *
     * Overlappende reserveringen zijn toegestaan: de app laat zelf zien dat
     * twee mensen dezelfde periode willen, en `urgency` zegt wie het harder
     * nodig heeft.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date'],
            'description' => ['nullable', 'string', 'max:1000'],
            'urgency' => ['required', 'integer', 'in:0,1'],
            'all_day' => ['required', 'boolean'],
        ]);

        $reservation = new Reservation($data);
        $reservation->user()->associate($request->user());

        $this->prepareAndCheckPeriod($reservation);

        $reservation->save();
        $reservation->setRelation('user', $request->user());

        return ReservationResource::make($reservation)->response()->setStatusCode(201);
    }

    /**
     * Eén reservering.
     */
    public function show(Reservation $reservation): ReservationResource
    {
        return ReservationResource::make($reservation->load('user'));
    }

    /**
     * Aanpassen kan alleen door degene die de reservering heeft gemaakt.
     * Velden die je niet meestuurt blijven staan.
     */
    public function update(Request $request, Reservation $reservation): ReservationResource
    {
        $this->ensureOwnedBy($request, $reservation);

        $data = $request->validate([
            'starts_at' => ['sometimes', 'required', 'date'],
            'ends_at' => ['sometimes', 'required', 'date'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'urgency' => ['sometimes', 'required', 'integer', 'in:0,1'],
            'all_day' => ['sometimes', 'required', 'boolean'],
        ]);

        $reservation->fill($data);

        $this->prepareAndCheckPeriod($reservation);

        $reservation->save();

        return ReservationResource::make($reservation->load('user'));
    }

    /**
     * Annuleren kan alleen door degene die de reservering heeft gemaakt.
     */
    public function destroy(Request $request, Reservation $reservation): JsonResponse
    {
        $this->ensureOwnedBy($request, $reservation);

        $reservation->delete();

        return response()->json(['message' => 'Reservering verwijderd.']);
    }

    /**
     * Zet een hele-dagreservering op de volledige dag en controleer daarna pas
     * of de periode klopt. Voor "hele dag" mogen start- en einddatum dus
     * dezelfde dag zijn.
     */
    protected function prepareAndCheckPeriod(Reservation $reservation): void
    {
        $reservation->normalizePeriod();

        if (! $reservation->hasValidPeriod()) {
            throw ValidationException::withMessages([
                'ends_at' => 'De einddatum moet na de startdatum liggen.',
            ]);
        }
    }

    /**
     * Blokkeer wijzigingen aan de reservering van iemand anders.
     */
    protected function ensureOwnedBy(Request $request, Reservation $reservation): void
    {
        if ($reservation->user_id !== $request->user()->id) {
            throw new AccessDeniedHttpException('Dit is de reservering van iemand anders.');
        }
    }
}
