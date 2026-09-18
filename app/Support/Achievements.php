<?php

namespace App\Support;

use App\Models\FuelUp;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * De prestaties die je met reserveren kunt halen, en de rekensom die bepaalt
 * hoe ver je bent en wanneer je er een haalde.
 *
 * Hier staan alleen de regels en de teksten. Hoe een prestatie eruitziet
 * (welk icoon, welke kleur) bepaalt de app zelf aan de hand van de `id`.
 */
class Achievements
{
    /**
     * Waar een prestatie op rekent:
     *
     * - `count`     het aantal reserveringen dat je nu hebt staan
     * - `longest`   de langste reservering aan één stuk, in uren
     * - `total`     al je reserveringen bij elkaar opgeteld, in uren
     * - `cancelled` het aantal reserveringen dat je hebt geannuleerd
     */
    public const METRIC_COUNT = 'count';

    public const METRIC_LONGEST = 'longest';

    public const METRIC_TOTAL = 'total';

    public const METRIC_CANCELLED = 'cancelled';

    /**
     * De tellers die in seconden rekenen. Hun `target` staat in de lijst in
     * uren, en de app krijgt de stand ook in uren terug.
     *
     * @var list<string>
     */
    public const TIME_METRICS = [self::METRIC_LONGEST, self::METRIC_TOTAL, 'sunday_hours'];

    /**
     * De tellers die in centen rekenen. Hun `target` staat in de lijst in hele
     * euro's, en de app krijgt de stand ook in euro's terug.
     *
     * @var list<string>
     */
    public const MONEY_METRICS = ['biggest_fuel_up', 'fuel_total', 'credit', 'debt'];

    /**
     * Alle prestaties, in de volgorde waarin ze in de app komen te staan.
     *
     * `target` is het aantal reserveringen of het aantal uren dat je nodig
     * hebt. Staat `above` op true, dan moet je er echt overheen ("meer dan
     * 24 uur"); staat het op false, dan is precies genoeg ook goed
     * ("7 dagen of langer").
     *
     * @var list<array{id: string, group: string, name: string, description: string, metric: string, target: int|float, above: bool}>
     */
    public const ALL = [
        [
            'id' => 'first_reservation',
            'group' => 'Reserveringen',
            'name' => 'Eerste rit',
            'description' => 'Je hebt de auto voor het eerst gereserveerd.',
            'metric' => self::METRIC_COUNT,
            'target' => 1,
            'above' => false,
        ],
        [
            'id' => 'reservations_10',
            'group' => 'Reserveringen',
            'name' => 'Warmgedraaid',
            'description' => 'Tien reserveringen op je naam.',
            'metric' => self::METRIC_COUNT,
            'target' => 10,
            'above' => false,
        ],
        [
            'id' => 'reservations_50',
            'group' => 'Reserveringen',
            'name' => 'Stamgast',
            'description' => 'Vijftig keer de auto geclaimd.',
            'metric' => self::METRIC_COUNT,
            'target' => 50,
            'above' => false,
        ],
        [
            'id' => 'reservations_100',
            'group' => 'Reserveringen',
            'name' => 'Huischauffeur',
            'description' => 'Honderd reserveringen. Je kent de weg.',
            'metric' => self::METRIC_COUNT,
            'target' => 100,
            'above' => false,
        ],
        [
            'id' => 'reservations_200',
            'group' => 'Reserveringen',
            'name' => 'Vaste waarde',
            'description' => 'Tweehonderd keer. De up! rekent op je.',
            'metric' => self::METRIC_COUNT,
            'target' => 200,
            'above' => false,
        ],
        [
            'id' => 'reservations_500',
            'group' => 'Reserveringen',
            'name' => 'Eén met de up!',
            'description' => 'Vijfhonderd reserveringen. Niemand doet je dat na.',
            'metric' => self::METRIC_COUNT,
            'target' => 500,
            'above' => false,
        ],
        [
            'id' => 'longest_over_1_day',
            'group' => 'Aan één stuk door',
            'name' => 'Blijven slapen',
            'description' => 'Eén reservering van meer dan een dag: de auto bleef een nacht weg.',
            'metric' => self::METRIC_LONGEST,
            'target' => 24,
            'above' => true,
        ],
        [
            'id' => 'longest_over_2_days',
            'group' => 'Aan één stuk door',
            'name' => 'Weekendje weg',
            'description' => 'Meer dan twee dagen aan één stuk.',
            'metric' => self::METRIC_LONGEST,
            'target' => 48,
            'above' => true,
        ],
        [
            'id' => 'longest_over_4_days',
            'group' => 'Aan één stuk door',
            'name' => 'Midweek meegepikt',
            'description' => 'Meer dan vier dagen achter elkaar.',
            'metric' => self::METRIC_LONGEST,
            'target' => 96,
            'above' => true,
        ],
        [
            'id' => 'longest_week',
            'group' => 'Aan één stuk door',
            'name' => 'Op vakantie',
            'description' => 'Een week of langer in één keer.',
            'metric' => self::METRIC_LONGEST,
            'target' => 168,
            'above' => false,
        ],
        [
            'id' => 'total_24_hours',
            'group' => 'Uren bij elkaar',
            'name' => 'Etmaal vol',
            'description' => 'Al je reserveringen samen zijn 24 uur.',
            'metric' => self::METRIC_TOTAL,
            'target' => 24,
            'above' => false,
        ],
        [
            'id' => 'total_week',
            'group' => 'Uren bij elkaar',
            'name' => 'Weekje bij elkaar',
            'description' => 'Al je reserveringen samen zijn zeven keer 24 uur: 168 uur.',
            'metric' => self::METRIC_TOTAL,
            'target' => 168,
            'above' => false,
        ],
        [
            'id' => 'total_month',
            'group' => 'Uren bij elkaar',
            'name' => 'Maandabonnement',
            'description' => 'Al je reserveringen samen zijn 31 dagen: 744 uur.',
            'metric' => self::METRIC_TOTAL,
            'target' => 744,
            'above' => false,
        ],
        [
            'id' => 'early_bird',
            'group' => 'Vroeg en laat',
            'name' => 'Vroege vogel',
            'description' => 'Een reservering die vóór 07:00 begint.',
            'metric' => 'early',
            'target' => 1,
            'above' => false,
        ],
        [
            'id' => 'night_owl',
            'group' => 'Vroeg en laat',
            'name' => 'Nachtbraker',
            'description' => 'Een reservering die tussen 01:00 en 05:00 eindigt.',
            'metric' => 'night',
            'target' => 1,
            'above' => false,
        ],
        [
            'id' => 'ghost_rider',
            'group' => 'Vroeg en laat',
            'name' => 'Spookrijder',
            'description' => 'Een reservering die begint tussen 02:00 en 04:00. Wie doet dat nou.',
            'metric' => 'ghost',
            'target' => 1,
            'above' => false,
        ],
        [
            'id' => 'planned_ahead',
            'group' => 'Hoe je plant',
            'name' => 'Ver vooruit',
            'description' => 'Een reservering die je meer dan 30 dagen van tevoren vastlegt.',
            'metric' => 'planned_ahead',
            'target' => 1,
            'above' => false,
        ],
        [
            'id' => 'on_impulse',
            'group' => 'Hoe je plant',
            'name' => 'Impulsrit',
            'description' => 'Gereserveerd voor binnen het uur. Sleutel pakken en gaan.',
            'metric' => 'impulse',
            'target' => 1,
            'above' => false,
        ],
        [
            'id' => 'ten_weeks',
            'group' => 'Hoe je plant',
            'name' => 'Elke week',
            'description' => 'Tien weken achter elkaar minstens één reservering.',
            'metric' => 'week_streak',
            'target' => 10,
            'above' => false,
        ],
        [
            'id' => 'few_words',
            'group' => 'Wat je erbij schrijft',
            'name' => 'Man van weinig woorden',
            'description' => 'Twintig reserveringen zonder een woord uitleg.',
            'metric' => 'no_words',
            'target' => 20,
            'above' => false,
        ],
        [
            'id' => 'storyteller',
            'group' => 'Wat je erbij schrijft',
            'name' => 'Verhalenverteller',
            'description' => 'Een omschrijving van meer dan honderd tekens.',
            'metric' => 'long_story',
            'target' => 1,
            'above' => false,
        ],
        [
            'id' => 'christmas',
            'group' => 'Bijzondere dagen',
            'name' => 'Kerstrit',
            'description' => 'Een reservering die 25 december raakt.',
            'metric' => 'christmas',
            'target' => 1,
            'above' => false,
        ],
        [
            'id' => 'kings_day',
            'group' => 'Bijzondere dagen',
            'name' => 'Oranjegevoel',
            'description' => 'Een reservering op 27 april, Koningsdag.',
            'metric' => 'kings_day',
            'target' => 1,
            'above' => false,
        ],
        [
            'id' => 'new_year',
            'group' => 'Bijzondere dagen',
            'name' => 'Oud en nieuw',
            'description' => 'Een reservering die over de jaarwisseling heen loopt.',
            'metric' => 'new_year',
            'target' => 1,
            'above' => false,
        ],
        [
            'id' => 'weekender',
            'group' => 'Door het jaar heen',
            'name' => 'Weekendganger',
            'description' => 'Vijfentwintig keer de auto in het weekend.',
            'metric' => 'weekend',
            'target' => 25,
            'above' => false,
        ],
        [
            'id' => 'sunday_driver',
            'group' => 'Door het jaar heen',
            'name' => 'Zondagsrijder',
            'description' => 'Honderd uur aan reserveringen op zondag.',
            'metric' => 'sunday_hours',
            'target' => 100,
            'above' => false,
        ],
        [
            'id' => 'all_months',
            'group' => 'Door het jaar heen',
            'name' => 'Het hele jaar rond',
            'description' => 'In alle twaalf de maanden een keer gereserveerd.',
            'metric' => 'months',
            'target' => 12,
            'above' => false,
        ],
        [
            'id' => 'first_conflict',
            'group' => 'Onderling',
            'name' => 'Botsing',
            'description' => 'Je reservering overlapte met die van iemand anders.',
            'metric' => 'conflict',
            'target' => 1,
            'above' => false,
        ],
        [
            'id' => 'km_100',
            'group' => 'Kilometers',
            'name' => 'Eerste honderd',
            'description' => 'Honderd kilometer op jouw naam.',
            'metric' => 'kilometers',
            'target' => 100,
            'above' => false,
        ],
        [
            'id' => 'km_250',
            'group' => 'Kilometers',
            'name' => 'Rondje Nederland',
            'description' => 'Tweehonderdvijftig kilometer bij elkaar gereden.',
            'metric' => 'kilometers',
            'target' => 250,
            'above' => false,
        ],
        [
            'id' => 'km_500',
            'group' => 'Kilometers',
            'name' => 'Naar Parijs',
            'description' => 'Vijfhonderd kilometer: zo ver is het ongeveer naar Parijs.',
            'metric' => 'kilometers',
            'target' => 500,
            'above' => false,
        ],
        [
            'id' => 'km_1000',
            'group' => 'Kilometers',
            'name' => 'Duizend op de teller',
            'description' => 'Duizend kilometer op jouw naam.',
            'metric' => 'kilometers',
            'target' => 1000,
            'above' => false,
        ],
        [
            'id' => 'km_2500',
            'group' => 'Kilometers',
            'name' => 'Kilometervreter',
            'description' => 'Tweeënhalfduizend kilometer bij elkaar gereden.',
            'metric' => 'kilometers',
            'target' => 2500,
            'above' => false,
        ],
        [
            'id' => 'km_5000',
            'group' => 'Kilometers',
            'name' => 'Grootverbruiker',
            'description' => 'Vijfduizend kilometer op jouw naam.',
            'metric' => 'kilometers',
            'target' => 5000,
            'above' => false,
        ],
        [
            'id' => 'km_10000',
            'group' => 'Kilometers',
            'name' => 'Kwart om de aarde',
            'description' => 'Tienduizend kilometer. Een kwart van de omtrek van de aarde.',
            'metric' => 'kilometers',
            'target' => 10000,
            'above' => false,
        ],
        [
            'id' => 'first_fuel_up',
            'group' => 'Tanken',
            'name' => 'Volle tank',
            'description' => 'Je hebt voor het eerst getankt.',
            'metric' => 'fuel_ups',
            'target' => 1,
            'above' => false,
        ],
        [
            'id' => 'fuel_ups_5',
            'group' => 'Tanken',
            'name' => 'Bekend bij de pomp',
            'description' => 'Vijf keer getankt.',
            'metric' => 'fuel_ups',
            'target' => 5,
            'above' => false,
        ],
        [
            'id' => 'fuel_ups_10',
            'group' => 'Tanken',
            'name' => 'Tankpas',
            'description' => 'Tien keer getankt.',
            'metric' => 'fuel_ups',
            'target' => 10,
            'above' => false,
        ],
        [
            'id' => 'fuel_ups_25',
            'group' => 'Tanken',
            'name' => 'Brandstofbaas',
            'description' => 'Vijfentwintig keer getankt.',
            'metric' => 'fuel_ups',
            'target' => 25,
            'above' => false,
        ],
        [
            'id' => 'fuel_ups_50',
            'group' => 'Tanken',
            'name' => 'Eigen pomp',
            'description' => 'Vijftig tankbeurten. Zet er een slang in de tuin bij.',
            'metric' => 'fuel_ups',
            'target' => 50,
            'above' => false,
        ],
        [
            'id' => 'expensive_fuel_up',
            'group' => 'Tanken',
            'name' => 'Dure grap',
            'description' => 'Eén tankbeurt van meer dan 75 euro.',
            'metric' => 'biggest_fuel_up',
            'target' => 75,
            'above' => true,
        ],
        [
            'id' => 'paid_100',
            'group' => 'Betaald aan brandstof',
            'name' => 'Honderd in de tank',
            'description' => 'Honderd euro aan brandstof betaald.',
            'metric' => 'fuel_total',
            'target' => 100,
            'above' => false,
        ],
        [
            'id' => 'paid_250',
            'group' => 'Betaald aan brandstof',
            'name' => 'Trouwe betaler',
            'description' => 'Tweehonderdvijftig euro aan brandstof betaald.',
            'metric' => 'fuel_total',
            'target' => 250,
            'above' => false,
        ],
        [
            'id' => 'paid_500',
            'group' => 'Betaald aan brandstof',
            'name' => 'Halve mille',
            'description' => 'Vijfhonderd euro aan brandstof betaald.',
            'metric' => 'fuel_total',
            'target' => 500,
            'above' => false,
        ],
        [
            'id' => 'paid_1000',
            'group' => 'Betaald aan brandstof',
            'name' => 'Duizend in de tank',
            'description' => 'Duizend euro aan brandstof betaald.',
            'metric' => 'fuel_total',
            'target' => 1000,
            'above' => false,
        ],
        [
            'id' => 'paid_5000',
            'group' => 'Betaald aan brandstof',
            'name' => 'Grootaandeelhouder',
            'description' => 'Vijfduizend euro aan brandstof. Je bent zo'."'".'n beetje mede-eigenaar.',
            'metric' => 'fuel_total',
            'target' => 5000,
            'above' => false,
        ],
        [
            'id' => 'credit_25',
            'group' => 'Saldo',
            'name' => 'Voorgeschoten',
            'description' => 'Je saldo stond ooit 25 euro of meer in de plus.',
            'metric' => 'credit',
            'target' => 25,
            'above' => false,
        ],
        [
            'id' => 'credit_100',
            'group' => 'Saldo',
            'name' => 'Sponsor van de familie',
            'description' => 'Je saldo stond ooit honderd euro of meer in de plus.',
            'metric' => 'credit',
            'target' => 100,
            'above' => false,
        ],
        [
            'id' => 'debt_25',
            'group' => 'Saldo',
            'name' => 'In het krijt',
            'description' => 'Je saldo stond ooit 25 euro of meer in de min.',
            'metric' => 'debt',
            'target' => 25,
            'above' => false,
        ],
        [
            'id' => 'debt_100',
            'group' => 'Saldo',
            'name' => 'Diep in het rood',
            'description' => 'Je saldo stond ooit honderd euro of meer in de min.',
            'metric' => 'debt',
            'target' => 100,
            'above' => false,
        ],
        [
            'id' => 'first_cancellation',
            'group' => 'Annuleringen',
            'name' => 'Toch maar niet',
            'description' => 'Je hebt voor het eerst een reservering geannuleerd.',
            'metric' => self::METRIC_CANCELLED,
            'target' => 1,
            'above' => false,
        ],
        [
            'id' => 'cancellations_5',
            'group' => 'Annuleringen',
            'name' => 'Van gedachten veranderd',
            'description' => 'Vijf keer een streep door je eigen plannen.',
            'metric' => self::METRIC_CANCELLED,
            'target' => 5,
            'above' => false,
        ],
        [
            'id' => 'cancellations_10',
            'group' => 'Annuleringen',
            'name' => 'Twijfelaar',
            'description' => 'Tien annuleringen. Je houdt je opties graag open.',
            'metric' => self::METRIC_CANCELLED,
            'target' => 10,
            'above' => false,
        ],
        [
            'id' => 'cancellations_50',
            'group' => 'Annuleringen',
            'name' => 'Draaideur',
            'description' => 'Vijftig keer geboekt en weer afgezegd.',
            'metric' => self::METRIC_CANCELLED,
            'target' => 50,
            'above' => false,
        ],
        [
            'id' => 'cancellations_100',
            'group' => 'Annuleringen',
            'name' => 'Meester in afzeggen',
            'description' => 'Honderd annuleringen. Niemand zegt zo goed af als jij.',
            'metric' => self::METRIC_CANCELLED,
            'target' => 100,
            'above' => false,
        ],
    ];

    /**
     * Alle prestaties met de stand van deze gebruiker erbij.
     *
     * @return list<array{id: string, group: string, name: string, description: string, unit: string, progress: int|float, target: int|float, unlocked: bool, unlocked_at: string|null}>
     */
    public static function forUser(User $user): array
    {
        $timelines = self::timelines($user);

        return array_map(function (array $achievement) use ($timelines) {
            $isTime = in_array($achievement['metric'], self::TIME_METRICS, true);
            $isMoney = in_array($achievement['metric'], self::MONEY_METRICS, true);

            $steps = $timelines[$achievement['metric']];

            // Tijd rekent in seconden en geld in centen; de lijst hierboven
            // staat in uren en euro's, dus die schalen we hier om.
            $target = match (true) {
                $isTime => $achievement['target'] * 3600,
                $isMoney => $achievement['target'] * 100,
                default => $achievement['target'],
            };

            $standing = $steps === [] ? 0 : $steps[count($steps) - 1]['value'];
            $moment = self::momentOfReaching($steps, $target, $achievement['above']);

            return [
                'id' => $achievement['id'],
                'group' => $achievement['group'],
                'name' => $achievement['name'],
                'description' => $achievement['description'],
                'unit' => self::unitFor($achievement['metric']),
                'progress' => match (true) {
                    $isTime => self::hours($standing),
                    $isMoney => self::euros($standing),
                    default => $standing,
                },
                'target' => $achievement['target'],
                'unlocked' => $moment !== null,
                'unlocked_at' => $moment?->toIso8601String(),
            ];
        }, self::ALL);
    }

    /**
     * Per soort prestatie de stand door de tijd heen: elke stap is een moment
     * met het totaal zoals het op dat moment was.
     *
     * Daar rolt allebei uit: de stand van nu is de laatste stap, en het moment
     * waarop je een prestatie haalde is de eerste stap die over de drempel
     * komt. Er hoeft dus niets over prestaties in de database te staan.
     *
     * @return array<string, list<array{at: CarbonInterface, value: int|float}>>
     */
    protected static function timelines(User $user): array
    {
        $reservations = $user->reservations()
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $cancelled = $user->reservations()
            ->onlyTrashed()
            ->orderBy('deleted_at')
            ->orderBy('id')
            ->get(['id', 'deleted_at']);

        $made = $reservations->map(fn ($reservation) => [
            'at' => $reservation->created_at,
            'value' => $reservation->durationInSeconds(),
        ]);

        $sum = fn ($standing, $value) => $standing + $value;

        $timelines = [
            self::METRIC_COUNT => self::running($made->map(fn ($step) => [...$step, 'value' => 1]), $sum),
            self::METRIC_TOTAL => self::running($made, $sum),
            self::METRIC_LONGEST => self::running($made, fn ($standing, $value) => max($standing, $value)),
            self::METRIC_CANCELLED => self::running(
                $cancelled->map(fn ($reservation) => ['at' => $reservation->deleted_at, 'value' => 1]),
                $sum,
            ),
            'sunday_hours' => self::running(
                $reservations->map(fn ($reservation) => [
                    'at' => $reservation->created_at,
                    'value' => self::secondsOnSundays($reservation),
                ]),
                $sum,
            ),
            'week_streak' => self::weekStreak($reservations),
            'months' => self::monthsOfTheYear($reservations),
            'conflict' => self::conflicts($user, $reservations),
            ...self::fuelAndKilometers($user, $sum),
        ];

        // En dan de prestaties die je haalt met een bepaald sóórt reservering.
        // Die tellen simpelweg hoeveel er tot dan toe voldeden.
        foreach (self::kinds() as $metric => $matches) {
            $timelines[$metric] = self::running(
                $reservations->map(fn ($reservation) => [
                    'at' => $reservation->created_at,
                    'value' => $matches($reservation) ? 1 : 0,
                ]),
                $sum,
            );
        }

        return $timelines;
    }

    /**
     * De soorten reservering waar een prestatie aan hangt: de sleutel is de
     * `metric` uit de lijst hierboven, de functie zegt of een reservering
     * meetelt.
     *
     * Hele-dagreserveringen doen niet mee aan de tijdstipprestaties: die
     * beginnen altijd om 00:00, en dan zou "vóór 07:00 beginnen" niets
     * voorstellen.
     *
     * @return array<string, callable(Reservation): bool>
     */
    protected static function kinds(): array
    {
        return [
            'early' => fn (Reservation $r) => ! $r->all_day && $r->starts_at->hour < 7,
            'night' => fn (Reservation $r) => ! $r->all_day && $r->ends_at->hour >= 1 && $r->ends_at->hour < 5,
            'ghost' => fn (Reservation $r) => ! $r->all_day && $r->starts_at->hour >= 2 && $r->starts_at->hour < 4,

            'planned_ahead' => fn (Reservation $r) => $r->starts_at->gt($r->created_at->copy()->addDays(30)),
            'impulse' => fn (Reservation $r) => $r->starts_at->lt($r->created_at->copy()->addHour()),

            'no_words' => fn (Reservation $r) => trim((string) $r->description) === '',
            'long_story' => fn (Reservation $r) => mb_strlen(trim((string) $r->description)) > 100,

            'christmas' => fn (Reservation $r) => self::covers($r, '12-25'),
            'kings_day' => fn (Reservation $r) => self::covers($r, '04-27'),
            // Loopt de reservering over twee jaren, dan zat de jaarwisseling
            // ertussen. Eindigt hij precies om 00:00, dan telt dat niet mee.
            'new_year' => fn (Reservation $r) => $r->starts_at->year !== $r->ends_at->year
                && $r->ends_at->gt($r->ends_at->copy()->startOfYear()),

            'weekend' => fn (Reservation $r) => $r->starts_at->isWeekend(),
        ];
    }

    /**
     * Raakt deze reservering een bepaalde dag van het jaar, opgegeven als
     * `12-25`? Ook een reservering van een week telt dus mee als die dag erin
     * valt.
     */
    protected static function covers(Reservation $reservation, string $monthAndDay): bool
    {
        // Een reservering van een jaar of langer raakt elke datum sowieso.
        if ($reservation->starts_at->diffInDays($reservation->ends_at, absolute: true) >= 366) {
            return true;
        }

        $day = $reservation->starts_at->copy()->startOfDay();

        while ($day <= $reservation->ends_at) {
            if ($day->format('m-d') === $monthAndDay) {
                return true;
            }

            $day->addDay();
        }

        return false;
    }

    /**
     * De tellers die met de auto zelf te maken hebben: de kilometers die jij
     * hebt geregistreerd, wat je hebt getankt, en hoe je saldo heeft gestaan.
     *
     * @return array<string, list<array{at: CarbonInterface, value: int|float}>>
     */
    protected static function fuelAndKilometers(User $user, callable $sum): array
    {
        // Kilometers hangen aan wie de stand doorgaf; dat rekent FuelLedger al
        // uit voor de brandstofpagina.
        $mine = FuelLedger::legs()
            ->filter(fn (array $leg) => $leg['user_id'] === $user->id)
            ->map(fn (array $leg) => ['at' => $leg['at'], 'value' => $leg['kilometers']]);

        $paid = FuelUp::where('user_id', $user->id)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['id', 'amount_cents', 'created_at'])
            ->map(fn (FuelUp $fuelUp) => [
                'at' => $fuelUp->created_at,
                'value' => $fuelUp->amount_cents,
            ]);

        $balance = self::balanceOverTime($user);

        return [
            'kilometers' => self::running($mine, $sum),
            'fuel_ups' => self::running($paid->map(fn ($step) => [...$step, 'value' => 1]), $sum),
            'fuel_total' => self::running($paid, $sum),
            'biggest_fuel_up' => self::running($paid, fn ($standing, $value) => max($standing, $value)),
            // Het saldo gaat op en neer; voor deze prestaties telt hoe ver het
            // ooit is uitgeslagen, dus houden we het hoogste punt bij.
            'credit' => self::highWaterMark($balance, fn (int $cents) => $cents),
            'debt' => self::highWaterMark($balance, fn (int $cents) => -$cents),
        ];
    }

    /**
     * Hoe het saldo van deze gebruiker zich heeft ontwikkeld, in centen. Bij
     * elke tankbeurt komt erbij wat je voorschoot en gaat eraf wat je moest
     * betalen.
     *
     * @return list<array{at: CarbonInterface, value: int}>
     */
    protected static function balanceOverTime(User $user): array
    {
        $fuelUps = FuelUp::with('shares')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $steps = [];
        $balance = 0;

        foreach ($fuelUps as $fuelUp) {
            if ($fuelUp->user_id === $user->id) {
                $balance += $fuelUp->amount_cents;
            }

            $balance -= (int) ($fuelUp->shares->firstWhere('user_id', $user->id)?->amount_cents ?? 0);

            $steps[] = ['at' => $fuelUp->created_at, 'value' => $balance];
        }

        return $steps;
    }

    /**
     * Het verste punt dat een waarde die op en neer gaat ooit heeft bereikt.
     * `$read` bepaalt welke kant op je kijkt: het saldo zelf voor een tegoed,
     * of het omgekeerde voor een schuld.
     *
     * @param  list<array{at: CarbonInterface, value: int}>  $steps
     * @return list<array{at: CarbonInterface, value: int}>
     */
    protected static function highWaterMark(array $steps, callable $read): array
    {
        $furthest = 0;

        return array_map(function (array $step) use (&$furthest, $read) {
            $furthest = max($furthest, $read($step['value']));

            return ['at' => $step['at'], 'value' => $furthest];
        }, $steps);
    }

    /**
     * Hoeveel van deze reservering op een zondag valt, in seconden.
     *
     * Alleen het stuk dat écht op zondag ligt telt mee: een reservering van
     * zondagavond tot maandagavond levert dus alleen de zondagavond op.
     *
     * We rekenen met de grens van de dag (middernacht erna) en niet met
     * 23:59:59, anders is een avond van 20:00 tot middernacht 3,9 uur in plaats
     * van 4. Om dezelfde reden krijgt een hele dag die ene seconde erbij, net
     * als in `Reservation::durationInSeconds()`.
     */
    protected static function secondsOnSundays(Reservation $reservation): int
    {
        $end = $reservation->all_day
            ? $reservation->ends_at->copy()->addSecond()
            : $reservation->ends_at;

        $seconds = 0;
        $day = $reservation->starts_at->copy()->startOfDay();

        while ($day < $end) {
            if ($day->isSunday()) {
                $from = $day->copy()->max($reservation->starts_at);
                $until = $day->copy()->addDay()->min($end);

                if ($until > $from) {
                    $seconds += (int) $from->diffInSeconds($until, absolute: true);
                }
            }

            $day->addDay();
        }

        return $seconds;
    }

    /**
     * De langste reeks weken achter elkaar waarin je iets had staan.
     *
     * Na elke reservering kijken we hoe lang de reeks is waar die week in zit,
     * door vanaf die week naar voren en naar achteren te lopen. De stand kan
     * dus omhoog springen als je een gat opvult.
     *
     * @param  Collection<int, Reservation>  $reservations
     * @return list<array{at: CarbonInterface, value: int}>
     */
    protected static function weekStreak(Collection $reservations): array
    {
        $weeks = [];
        $longest = 0;
        $steps = [];

        foreach ($reservations as $reservation) {
            $monday = $reservation->starts_at->copy()->startOfWeek();
            $weeks[$monday->toDateString()] = true;

            $length = 1;

            $back = $monday->copy()->subWeek();

            while (isset($weeks[$back->toDateString()])) {
                $length++;
                $back->subWeek();
            }

            $forward = $monday->copy()->addWeek();

            while (isset($weeks[$forward->toDateString()])) {
                $length++;
                $forward->addWeek();
            }

            $longest = max($longest, $length);
            $steps[] = ['at' => $reservation->created_at, 'value' => $longest];
        }

        return $steps;
    }

    /**
     * In hoeveel verschillende maanden van het jaar je iets hebt gereserveerd.
     * Januari 2026 en januari 2027 tellen samen als één maand: het gaat om alle
     * twaalf rondkrijgen.
     *
     * @param  Collection<int, Reservation>  $reservations
     * @return list<array{at: CarbonInterface, value: int}>
     */
    protected static function monthsOfTheYear(Collection $reservations): array
    {
        $seen = [];
        $steps = [];

        foreach ($reservations as $reservation) {
            $seen[$reservation->starts_at->month] = true;
            $steps[] = ['at' => $reservation->created_at, 'value' => count($seen)];
        }

        return $steps;
    }

    /**
     * De momenten waarop een reservering van jou ging overlappen met die van
     * iemand anders.
     *
     * Een botsing bestaat pas als allebei de reserveringen er zijn, dus het
     * moment is de laatste van de twee. Boekt iemand anders over die van jou
     * heen, dan is dat dus hún moment.
     *
     * Aansluiten is geen botsing: eindigt de een precies waar de ander begint,
     * dan is er niets aan de hand. Dat is dezelfde regel als in de agenda.
     *
     * @param  Collection<int, Reservation>  $mine
     * @return list<array{at: CarbonInterface, value: int}>
     */
    protected static function conflicts(User $user, Collection $mine): array
    {
        if ($mine->isEmpty()) {
            return [];
        }

        $others = Reservation::where('user_id', '!=', $user->id)
            ->get(['id', 'starts_at', 'ends_at', 'created_at']);

        $moments = [];

        foreach ($mine as $reservation) {
            foreach ($others as $other) {
                if ($reservation->starts_at < $other->ends_at && $other->starts_at < $reservation->ends_at) {
                    $moments[] = $reservation->created_at->max($other->created_at);
                }
            }
        }

        usort($moments, fn ($a, $b) => $a <=> $b);

        $steps = [];
        $standing = 0;

        foreach ($moments as $moment) {
            $steps[] = ['at' => $moment, 'value' => ++$standing];
        }

        return $steps;
    }

    /**
     * Tel de losse momenten op tot een oplopende stand. `$combine` bepaalt hoe:
     * optellen bij een aantal of uren, het hoogste houden bij "aan één stuk".
     *
     * @param  Collection<int, array{at: CarbonInterface, value: int|float}>  $steps
     * @return list<array{at: CarbonInterface, value: int|float}>
     */
    protected static function running(Collection $steps, callable $combine): array
    {
        $standing = 0;

        return $steps->map(function (array $step) use (&$standing, $combine) {
            $standing = $combine($standing, $step['value']);

            return ['at' => $step['at'], 'value' => $standing];
        })->values()->all();
    }

    /**
     * Het moment waarop de stand voor het eerst over de drempel kwam, of null
     * als dat nog niet is gebeurd. De stand loopt alleen maar op, dus de eerste
     * stap die het haalt is meteen de goede.
     *
     * @param  list<array{at: CarbonInterface, value: int|float}>  $steps
     */
    protected static function momentOfReaching(array $steps, int|float $target, bool $above): ?CarbonInterface
    {
        foreach ($steps as $step) {
            if ($above ? $step['value'] > $target : $step['value'] >= $target) {
                return $step['at'];
            }
        }

        return null;
    }

    /**
     * Waarin `progress` en `target` bij deze prestatie staan.
     */
    protected static function unitFor(string $metric): string
    {
        return match ($metric) {
            self::METRIC_CANCELLED => 'annuleringen',
            self::METRIC_LONGEST, self::METRIC_TOTAL, 'sunday_hours' => 'uur',
            'week_streak' => 'weken',
            'months' => 'maanden',
            'conflict' => 'keer',
            'kilometers' => 'km',
            'fuel_ups' => 'tankbeurten',
            'biggest_fuel_up', 'fuel_total', 'credit', 'debt' => 'euro',
            // De rest telt reserveringen: het totaal, of een bepaald soort.
            default => 'reserveringen',
        };
    }

    /**
     * Seconden als uren met één decimaal, naar beneden afgerond. Naar beneden,
     * zodat de app nooit "24 van de 24 uur" laat zien bij een prestatie die je
     * net nog niet hebt.
     */
    protected static function hours(int|float $seconds): float
    {
        return floor($seconds / 360) / 10;
    }

    /**
     * Centen als euro's. Centen zijn hele getallen, dus dit komt altijd precies
     * uit op twee decimalen.
     */
    protected static function euros(int|float $cents): float
    {
        return $cents / 100;
    }
}
