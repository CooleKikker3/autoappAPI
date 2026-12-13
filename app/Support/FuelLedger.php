<?php

namespace App\Support;

use App\Models\FuelUp;
use App\Models\FuelUpShare;
use App\Models\OdometerReading;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Het rekenwerk achter de brandstofpagina: wie hoeveel heeft gereden, wat een
 * tankbeurt per persoon kost, en hoe iedereen ervoor staat.
 *
 * ## Wie rijdt welke kilometers
 *
 * Kilometers hangen aan de persoon die de stand doorgeeft. Staat de teller op
 * 69.700 en voer jij daarna 69.850 in, dan staan die 150 kilometer op jouw
 * naam. De allereerste stand is alleen het beginpunt en levert dus niemand
 * kilometers op.
 *
 * ## Hoe een tankbeurt wordt verdeeld
 *
 * Wie tankt, schiet het hele bedrag voor en krijgt dat bij zijn saldo. Het
 * bedrag wordt daarna verdeeld over iedereen die sinds de vorige tankbeurt
 * kilometers heeft gemaakt, naar rato, en van hun saldo afgehaald. Alles bij
 * elkaar opgeteld blijft het saldo van de hele familie dus nul.
 */
class FuelLedger
{
    /**
     * De kilometers per persoon sinds de laatste tankbeurt.
     *
     * @return Collection<int, int> gebruiker-id => kilometers
     */
    public static function kilometersSinceLastFuelUp(): Collection
    {
        return self::kilometersBetween(FuelUp::mostRecent());
    }

    /**
     * De kilometers per persoon tussen twee tankbeurten: ná de stand van
     * `$after` tot en met de stand van `$upTo`. Laat je `$after` weg, dan telt
     * alles vanaf het begin mee; laat je `$upTo` weg, dan alles tot nu.
     *
     * @return Collection<int, int> gebruiker-id => kilometers
     */
    public static function kilometersBetween(?FuelUp $after = null, ?FuelUp $upTo = null): Collection
    {
        $from = $after ? self::positionOf($after) : null;
        $to = $upTo ? self::positionOf($upTo) : null;

        return self::legs()
            ->filter(function (array $leg) use ($from, $to) {
                $position = [$leg['at']->getTimestamp(), $leg['reading_id']];

                return ($from === null || ($position <=> $from) > 0)
                    && ($to === null || ($position <=> $to) <= 0);
            })
            ->groupBy('user_id')
            ->map(fn ($group) => (int) $group->sum('kilometers'));
    }

    /**
     * Waar een tankbeurt in de tijdlijn van standen staat: het moment van zijn
     * stand, en bij een gelijk moment het volgnummer. Precies de volgorde van
     * `legs()`.
     *
     * Vroeger ging dit alleen op volgnummer, maar een stand die een beheerder
     * met terugwerkende kracht invoert krijgt een hoog volgnummer terwijl hij
     * vooraan in de tijd hoort. Op volgnummer viel hij dan aan de verkeerde
     * kant van de tankbeurt.
     *
     * Is de stand van de tankbeurt weggehaald, dan staat het moment van de
     * tankbeurt zelf ervoor in de plaats; die worden samen opgeslagen.
     *
     * @return array{0: int, 1: int}
     */
    public static function positionOf(FuelUp $fuelUp): array
    {
        $at = OdometerReading::find($fuelUp->last_reading_id)?->created_at ?? $fuelUp->created_at;

        return [$at->getTimestamp(), $fuelUp->last_reading_id];
    }

    /**
     * Leg de verdeling van een tankbeurt (opnieuw) vast: wie hoeveel moet
     * betalen voor deze kilometers. Een bestaande verdeling wordt vervangen.
     *
     * @param  Collection<int, int>  $kilometers  gebruiker-id => kilometers
     */
    public static function settle(FuelUp $fuelUp, Collection $kilometers): void
    {
        $shares = self::split($fuelUp->amount_cents, $kilometers, $fuelUp->user_id);

        $fuelUp->shares()->delete();
        $fuelUp->update(['kilometers' => (int) $kilometers->sum()]);

        foreach ($shares as $userId => $amountCents) {
            $fuelUp->shares()->create([
                'user_id' => $userId,
                'kilometers' => (int) ($kilometers[$userId] ?? 0),
                'amount_cents' => $amountCents,
            ]);
        }
    }

    /**
     * Elke doorgegeven stand levert de kilometers op die sinds de vorige stand
     * zijn gereden, op naam van wie die stand invoerde.
     *
     * @return Collection<int, array{reading_id: int, at: CarbonInterface, user_id: int, kilometers: int}>
     */
    public static function legs(): Collection
    {
        $readings = OdometerReading::orderBy('created_at')
            ->orderBy('id')
            ->get(['id', 'user_id', 'kilometers', 'created_at']);

        $legs = collect();
        $previous = null;

        foreach ($readings as $reading) {
            if ($previous !== null) {
                $legs->push([
                    'reading_id' => $reading->id,
                    'at' => $reading->created_at,
                    'user_id' => $reading->user_id,
                    // Standen kunnen niet omlaag, maar mocht er ooit eentje
                    // weggehaald zijn, dan blijft dit netjes op nul staan.
                    'kilometers' => max(0, $reading->kilometers - $previous->kilometers),
                ]);
            }

            $previous = $reading;
        }

        return $legs;
    }

    /**
     * Het saldo per persoon in centen: wat je hebt voorgeschoten min wat je
     * aan tankbeurten verschuldigd bent. Positief betekent dat je nog geld
     * tegoed hebt.
     *
     * @return Collection<int, int> gebruiker-id => saldo in centen
     */
    public static function balances(): Collection
    {
        $paid = FuelUp::query()
            ->selectRaw('user_id, SUM(amount_cents) as total')
            ->groupBy('user_id')
            ->pluck('total', 'user_id');

        $owed = FuelUpShare::query()
            ->selectRaw('user_id, SUM(amount_cents) as total')
            ->groupBy('user_id')
            ->pluck('total', 'user_id');

        return User::orderBy('id')
            ->pluck('id')
            ->mapWithKeys(fn (int $id) => [
                $id => (int) ($paid[$id] ?? 0) - (int) ($owed[$id] ?? 0),
            ]);
    }

    /**
     * Verdeel een bedrag over de gereden kilometers.
     *
     * Heeft niemand gereden, dan valt er niets te verdelen en komt het hele
     * bedrag op naam van degene die getankt heeft. Die krijgt het ook weer
     * terug, dus per saldo verandert er niets — de brandstof wordt dan
     * meegenomen in de volgende afrekening.
     *
     * @param  Collection<int, int>  $kilometers  gebruiker-id => kilometers
     * @return Collection<int, int> gebruiker-id => centen
     */
    public static function split(int $amountCents, Collection $kilometers, int $paidByUserId): Collection
    {
        $driven = $kilometers->filter(fn (int $km) => $km > 0);
        $total = (int) $driven->sum();

        if ($total === 0) {
            return collect([$paidByUserId => $amountCents]);
        }

        $shares = [];
        $remainders = [];

        foreach ($driven as $userId => $km) {
            $exact = $amountCents * $km / $total;

            $shares[$userId] = (int) floor($exact);
            $remainders[$userId] = $exact - floor($exact);
        }

        // Door het naar beneden afronden blijven er een paar centen liggen.
        // Die gaan naar wie er het dichtst bij een hele cent zat, zodat de som
        // precies op het getankte bedrag uitkomt.
        $left = $amountCents - array_sum($shares);

        arsort($remainders);

        foreach (array_keys($remainders) as $userId) {
            if ($left <= 0) {
                break;
            }

            $shares[$userId]++;
            $left--;
        }

        return collect($shares);
    }
}
