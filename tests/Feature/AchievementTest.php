<?php

namespace Tests\Feature;

use App\Models\OdometerReading;
use App\Models\Reservation;
use App\Models\User;
use App\Support\Achievements;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AchievementTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Zet een reservering van een aantal uur klaar voor deze gebruiker.
     *
     * `$madeAt` is het moment waarop de reservering is gemaakt; daar hangen de
     * datums van de prestaties aan.
     */
    protected function reserve(
        User $user,
        float $hours,
        string $startsAt = '2026-01-01 09:00:00',
        ?string $madeAt = null,
    ): Reservation {
        return Reservation::factory()->for($user)->create([
            'starts_at' => $startsAt,
            'ends_at' => now()->parse($startsAt)->addMinutes((int) round($hours * 60)),
            'all_day' => false,
            ...($madeAt !== null ? ['created_at' => $madeAt] : []),
        ]);
    }

    /**
     * De prestatie met deze id uit het antwoord van de API.
     *
     * @param  array<int, array<string, mixed>>  $achievements
     * @return array<string, mixed>
     */
    protected function find(array $achievements, string $id): array
    {
        return collect($achievements)->firstWhere('id', $id);
    }

    public function test_je_moet_ingelogd_zijn_voor_je_prestaties(): void
    {
        $this->getJson('/api/achievements')->assertUnauthorized();
    }

    public function test_zonder_reserveringen_staat_alles_nog_op_nul(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $response = $this->getJson('/api/achievements')->assertOk();

        $this->assertCount(count(Achievements::ALL), $response->json());

        foreach ($response->json() as $achievement) {
            $this->assertFalse($achievement['unlocked'], "{$achievement['id']} zou nog niet gehaald moeten zijn.");
            $this->assertSame(0, (int) $achievement['progress']);
        }
    }

    public function test_de_eerste_reservering_levert_de_eerste_prestatie_op(): void
    {
        $user = User::factory()->create();
        $this->reserve($user, 2);

        Sanctum::actingAs($user);

        $achievements = $this->getJson('/api/achievements')->assertOk()->json();

        $this->assertTrue($this->find($achievements, 'first_reservation')['unlocked']);
        $this->assertFalse($this->find($achievements, 'reservations_10')['unlocked']);
    }

    public function test_het_aantal_reserveringen_telt_op(): void
    {
        $user = User::factory()->create();
        Reservation::factory()->for($user)->count(10)->create();

        Sanctum::actingAs($user);

        $achievements = $this->getJson('/api/achievements')->assertOk()->json();
        $tien = $this->find($achievements, 'reservations_10');

        $this->assertTrue($tien['unlocked']);
        $this->assertSame(10, $tien['progress']);
        $this->assertSame('reserveringen', $tien['unit']);
        $this->assertFalse($this->find($achievements, 'reservations_50')['unlocked']);
    }

    public function test_meer_dan_een_dag_moet_er_echt_overheen(): void
    {
        $user = User::factory()->create();

        // Precies 24 uur is nog niet "meer dan een dag".
        $reservation = $this->reserve($user, 24);

        Sanctum::actingAs($user);

        $achievements = $this->getJson('/api/achievements')->assertOk()->json();
        $this->assertFalse($this->find($achievements, 'longest_over_1_day')['unlocked']);

        $reservation->update(['ends_at' => $reservation->starts_at->copy()->addHours(25)]);

        $achievements = $this->getJson('/api/achievements')->assertOk()->json();
        $this->assertTrue($this->find($achievements, 'longest_over_1_day')['unlocked']);
    }

    public function test_een_week_of_langer_mag_precies_een_week_zijn(): void
    {
        $user = User::factory()->create();
        $this->reserve($user, 168);

        Sanctum::actingAs($user);

        $achievements = $this->getJson('/api/achievements')->assertOk()->json();

        $this->assertTrue($this->find($achievements, 'longest_week')['unlocked']);
        $this->assertTrue($this->find($achievements, 'longest_over_4_days')['unlocked']);
    }

    public function test_zeven_hele_dagen_tellen_als_een_hele_week(): void
    {
        $user = User::factory()->create();

        // Hele dagen lopen tot 23:59:59; die laatste seconde telt mee.
        Reservation::factory()->for($user)->create([
            'starts_at' => '2026-03-02 00:00:00',
            'ends_at' => '2026-03-08 23:59:59',
            'all_day' => true,
        ]);

        Sanctum::actingAs($user);

        $achievements = $this->getJson('/api/achievements')->assertOk()->json();

        $this->assertTrue($this->find($achievements, 'longest_week')['unlocked']);
        $this->assertEqualsWithDelta(168, $this->find($achievements, 'longest_week')['progress'], 0.01);
    }

    public function test_de_langste_prestatie_kijkt_naar_een_reservering_en_niet_naar_de_optelsom(): void
    {
        $user = User::factory()->create();

        // Samen ruim een week, maar geen enkele reservering duurt langer dan een dag.
        for ($day = 1; $day <= 10; $day++) {
            $this->reserve($user, 20, sprintf('2026-04-%02d 06:00:00', $day));
        }

        Sanctum::actingAs($user);

        $achievements = $this->getJson('/api/achievements')->assertOk()->json();

        $this->assertFalse($this->find($achievements, 'longest_over_1_day')['unlocked']);
        $this->assertTrue($this->find($achievements, 'total_week')['unlocked']);
        $this->assertEqualsWithDelta(200, $this->find($achievements, 'total_week')['progress'], 0.01);
    }

    public function test_de_uren_bij_elkaar_tellen_op_tot_een_etmaal(): void
    {
        $user = User::factory()->create();

        $this->reserve($user, 12, '2026-05-01 08:00:00');
        $this->reserve($user, 11.5, '2026-05-02 08:00:00');

        Sanctum::actingAs($user);

        $etmaal = $this->find($this->getJson('/api/achievements')->assertOk()->json(), 'total_24_hours');

        // 23,5 uur: bijna, maar de prestatie staat nog open.
        $this->assertFalse($etmaal['unlocked']);
        $this->assertSame(23.5, $etmaal['progress']);

        $this->reserve($user, 1, '2026-05-03 08:00:00');

        $etmaal = $this->find($this->getJson('/api/achievements')->assertOk()->json(), 'total_24_hours');

        $this->assertTrue($etmaal['unlocked']);
        $this->assertSame(24.5, $etmaal['progress']);
    }

    public function test_je_ziet_alleen_je_eigen_voortgang(): void
    {
        $ik = User::factory()->create();
        $iemandAnders = User::factory()->create();

        Reservation::factory()->for($iemandAnders)->count(12)->create();

        Sanctum::actingAs($ik);

        $achievements = $this->getJson('/api/achievements')->assertOk()->json();

        $this->assertFalse($this->find($achievements, 'first_reservation')['unlocked']);
        $this->assertSame(0, $this->find($achievements, 'reservations_10')['progress']);
    }

    public function test_de_uren_worden_naar_beneden_afgerond(): void
    {
        $user = User::factory()->create();

        // 23 uur, 59 minuten en 30 seconden mag geen "24 van de 24 uur" worden.
        Reservation::factory()->for($user)->create([
            'starts_at' => '2026-06-01 00:00:00',
            'ends_at' => '2026-06-01 23:59:30',
            'all_day' => false,
        ]);

        Sanctum::actingAs($user);

        $etmaal = $this->find($this->getJson('/api/achievements')->assertOk()->json(), 'total_24_hours');

        $this->assertFalse($etmaal['unlocked']);
        $this->assertSame(23.9, $etmaal['progress']);
    }

    public function test_annuleren_levert_een_prestatie_op(): void
    {
        $user = User::factory()->create();
        $reservation = Reservation::factory()->for($user)->create();

        Sanctum::actingAs($user);

        $this->assertFalse(
            $this->find($this->getJson('/api/achievements')->json(), 'first_cancellation')['unlocked'],
        );

        $this->deleteJson("/api/reservations/{$reservation->id}")->assertOk();

        $achievements = $this->getJson('/api/achievements')->assertOk()->json();
        $eerste = $this->find($achievements, 'first_cancellation');

        $this->assertTrue($eerste['unlocked']);
        $this->assertSame(1, $eerste['progress']);
        $this->assertSame('annuleringen', $eerste['unit']);
        $this->assertFalse($this->find($achievements, 'cancellations_5')['unlocked']);
    }

    public function test_een_geannuleerde_reservering_telt_niet_meer_mee_als_reservering(): void
    {
        $user = User::factory()->create();
        $reservation = $this->reserve($user, 30);

        Sanctum::actingAs($user);

        $this->deleteJson("/api/reservations/{$reservation->id}")->assertOk();

        $achievements = $this->getJson('/api/achievements')->assertOk()->json();

        // Wat je hebt afgezegd, staat er niet meer: de teller en de uren gaan terug.
        $this->assertFalse($this->find($achievements, 'first_reservation')['unlocked']);
        $this->assertSame(0, $this->find($achievements, 'reservations_10')['progress']);
        $this->assertFalse($this->find($achievements, 'longest_over_1_day')['unlocked']);
    }

    public function test_annuleringen_tellen_op(): void
    {
        $user = User::factory()->create();

        Reservation::factory()->for($user)->count(5)->create()
            ->each(fn (Reservation $reservation) => $reservation->delete());

        Sanctum::actingAs($user);

        $achievements = $this->getJson('/api/achievements')->assertOk()->json();

        $this->assertTrue($this->find($achievements, 'cancellations_5')['unlocked']);
        $this->assertSame(5, $this->find($achievements, 'cancellations_10')['progress']);
        $this->assertFalse($this->find($achievements, 'cancellations_10')['unlocked']);
    }

    public function test_je_ziet_wanneer_je_een_prestatie_haalde(): void
    {
        $user = User::factory()->create();

        // Negen reserveringen in januari, de tiende pas in maart.
        for ($nummer = 1; $nummer <= 9; $nummer++) {
            Reservation::factory()->for($user)->create(['created_at' => '2026-01-05 10:00:00']);
        }

        $tiende = Reservation::factory()->for($user)->create(['created_at' => '2026-03-20 14:30:00']);

        Sanctum::actingAs($user);

        $achievements = $this->getJson('/api/achievements')->assertOk()->json();

        // De eerste prestatie hoort bij januari, de tiende bij maart.
        $this->assertSame(
            '2026-01-05T10:00:00+01:00',
            $this->find($achievements, 'first_reservation')['unlocked_at'],
        );
        $this->assertSame(
            $tiende->created_at->toIso8601String(),
            $this->find($achievements, 'reservations_10')['unlocked_at'],
        );
    }

    public function test_een_prestatie_die_je_nog_niet_hebt_heeft_geen_datum(): void
    {
        $user = User::factory()->create();
        Reservation::factory()->for($user)->create();

        Sanctum::actingAs($user);

        $achievements = $this->getJson('/api/achievements')->assertOk()->json();

        $this->assertNotNull($this->find($achievements, 'first_reservation')['unlocked_at']);
        $this->assertNull($this->find($achievements, 'reservations_10')['unlocked_at']);
    }

    public function test_de_datum_van_een_urenprestatie_is_het_moment_dat_de_teller_overging(): void
    {
        $user = User::factory()->create();

        // Samen 25 uur: pas bij de derde reservering ben je over de 24 heen.
        $this->reserve($user, 10, '2026-02-01 08:00:00', '2026-01-01 09:00:00');
        $this->reserve($user, 10, '2026-02-02 08:00:00', '2026-01-02 09:00:00');
        $this->reserve($user, 5, '2026-02-03 08:00:00', '2026-01-03 09:00:00');

        Sanctum::actingAs($user);

        $etmaal = $this->find($this->getJson('/api/achievements')->assertOk()->json(), 'total_24_hours');

        $this->assertTrue($etmaal['unlocked']);
        $this->assertSame('2026-01-03T09:00:00+01:00', $etmaal['unlocked_at']);
    }

    /**
     * Maak één reservering met precies de velden die ertoe doen, en kijk of de
     * prestatie daardoor aanspringt.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function assertUnlockedBy(string $id, array $attributes, bool $expected = true): void
    {
        $user = User::factory()->create();

        Reservation::factory()->for($user)->create([
            'all_day' => false,
            ...$attributes,
        ]);

        Sanctum::actingAs($user);

        $achievement = $this->find($this->getJson('/api/achievements')->assertOk()->json(), $id);

        $this->assertSame(
            $expected,
            $achievement['unlocked'],
            "{$id} had ".($expected ? 'wél' : 'niet').' aan moeten springen.',
        );
    }

    public function test_vroege_vogel_kijkt_naar_de_begintijd(): void
    {
        $this->assertUnlockedBy('early_bird', [
            'starts_at' => '2026-05-04 06:30:00',
            'ends_at' => '2026-05-04 09:00:00',
        ]);

        $this->assertUnlockedBy('early_bird', [
            'starts_at' => '2026-05-04 07:00:00',
            'ends_at' => '2026-05-04 09:00:00',
        ], expected: false);
    }

    public function test_een_hele_dag_is_geen_vroege_vogel(): void
    {
        // Een hele dag begint om 00:00; dat zou anders gratis raak zijn.
        $this->assertUnlockedBy('early_bird', [
            'starts_at' => '2026-05-04 00:00:00',
            'ends_at' => '2026-05-04 23:59:59',
            'all_day' => true,
        ], expected: false);
    }

    public function test_nachtbraker_kijkt_naar_de_eindtijd(): void
    {
        $this->assertUnlockedBy('night_owl', [
            'starts_at' => '2026-05-04 21:00:00',
            'ends_at' => '2026-05-05 02:15:00',
        ]);

        $this->assertUnlockedBy('night_owl', [
            'starts_at' => '2026-05-04 21:00:00',
            'ends_at' => '2026-05-04 23:30:00',
        ], expected: false);
    }

    public function test_spookrijder_is_midden_in_de_nacht_beginnen(): void
    {
        $this->assertUnlockedBy('ghost_rider', [
            'starts_at' => '2026-05-04 03:00:00',
            'ends_at' => '2026-05-04 05:00:00',
        ]);

        $this->assertUnlockedBy('ghost_rider', [
            'starts_at' => '2026-05-04 05:00:00',
            'ends_at' => '2026-05-04 07:00:00',
        ], expected: false);
    }

    public function test_ver_vooruit_en_impulsrit_kijken_naar_het_moment_van_boeken(): void
    {
        $this->assertUnlockedBy('planned_ahead', [
            'created_at' => '2026-01-01 12:00:00',
            'starts_at' => '2026-03-01 12:00:00',
            'ends_at' => '2026-03-01 14:00:00',
        ]);

        // Twee weken vooruit is netjes, maar nog geen prestatie.
        $this->assertUnlockedBy('planned_ahead', [
            'created_at' => '2026-01-01 12:00:00',
            'starts_at' => '2026-01-15 12:00:00',
            'ends_at' => '2026-01-15 14:00:00',
        ], expected: false);

        $this->assertUnlockedBy('on_impulse', [
            'created_at' => '2026-01-01 12:00:00',
            'starts_at' => '2026-01-01 12:30:00',
            'ends_at' => '2026-01-01 14:00:00',
        ]);

        $this->assertUnlockedBy('on_impulse', [
            'created_at' => '2026-01-01 12:00:00',
            'starts_at' => '2026-01-02 12:30:00',
            'ends_at' => '2026-01-02 14:00:00',
        ], expected: false);
    }

    public function test_omschrijvingen_leveren_twee_prestaties_op(): void
    {
        $this->assertUnlockedBy('storyteller', [
            'description' => str_repeat('a', 101),
        ]);

        $this->assertUnlockedBy('storyteller', [
            'description' => str_repeat('a', 100),
        ], expected: false);

        $user = User::factory()->create();
        Reservation::factory()->for($user)->count(20)->create(['description' => null]);

        Sanctum::actingAs($user);

        $achievements = $this->getJson('/api/achievements')->assertOk()->json();

        $this->assertTrue($this->find($achievements, 'few_words')['unlocked']);
        $this->assertSame(20, $this->find($achievements, 'few_words')['progress']);
    }

    public function test_bijzondere_dagen(): void
    {
        $this->assertUnlockedBy('christmas', [
            'starts_at' => '2026-12-25 10:00:00',
            'ends_at' => '2026-12-25 18:00:00',
        ]);

        // Een reservering die eroverheen loopt telt ook mee.
        $this->assertUnlockedBy('christmas', [
            'starts_at' => '2026-12-23 10:00:00',
            'ends_at' => '2026-12-27 18:00:00',
        ]);

        $this->assertUnlockedBy('christmas', [
            'starts_at' => '2026-12-26 10:00:00',
            'ends_at' => '2026-12-26 18:00:00',
        ], expected: false);

        $this->assertUnlockedBy('kings_day', [
            'starts_at' => '2026-04-27 10:00:00',
            'ends_at' => '2026-04-27 18:00:00',
        ]);

        $this->assertUnlockedBy('new_year', [
            'starts_at' => '2026-12-31 22:00:00',
            'ends_at' => '2027-01-01 02:00:00',
        ]);

        // Precies om middernacht ophouden is er nét niet overheen.
        $this->assertUnlockedBy('new_year', [
            'starts_at' => '2026-12-31 22:00:00',
            'ends_at' => '2027-01-01 00:00:00',
        ], expected: false);
    }

    public function test_elke_week_telt_aaneengesloten_weken(): void
    {
        $user = User::factory()->create();

        // Tien maandagen achter elkaar.
        for ($week = 0; $week < 10; $week++) {
            $day = now()->parse('2026-01-05')->addWeeks($week);

            Reservation::factory()->for($user)->create([
                'starts_at' => $day->copy()->setTime(9, 0),
                'ends_at' => $day->copy()->setTime(11, 0),
                'all_day' => false,
            ]);
        }

        Sanctum::actingAs($user);

        $reeks = $this->find($this->getJson('/api/achievements')->assertOk()->json(), 'ten_weeks');

        $this->assertTrue($reeks['unlocked']);
        $this->assertSame(10, $reeks['progress']);
        $this->assertSame('weken', $reeks['unit']);
    }

    public function test_een_gat_breekt_de_reeks(): void
    {
        $user = User::factory()->create();

        // Tien weken, maar week 6 slaan we over.
        for ($week = 0; $week < 10; $week++) {
            if ($week === 5) {
                continue;
            }

            $day = now()->parse('2026-01-05')->addWeeks($week);

            Reservation::factory()->for($user)->create([
                'starts_at' => $day->copy()->setTime(9, 0),
                'ends_at' => $day->copy()->setTime(11, 0),
                'all_day' => false,
            ]);
        }

        Sanctum::actingAs($user);

        $reeks = $this->find($this->getJson('/api/achievements')->assertOk()->json(), 'ten_weeks');

        $this->assertFalse($reeks['unlocked']);
        // De langste reeks is nu vijf weken, niet negen.
        $this->assertSame(5, $reeks['progress']);
    }

    public function test_het_hele_jaar_rond_telt_maanden_en_geen_jaren(): void
    {
        $user = User::factory()->create();

        foreach (range(1, 12) as $month) {
            // Om en om in 2026 en 2027: het gaat om de maand, niet om het jaar.
            $year = $month % 2 === 0 ? 2026 : 2027;

            Reservation::factory()->for($user)->create([
                'starts_at' => sprintf('%d-%02d-10 09:00:00', $year, $month),
                'ends_at' => sprintf('%d-%02d-10 11:00:00', $year, $month),
                'all_day' => false,
            ]);
        }

        Sanctum::actingAs($user);

        $rond = $this->find($this->getJson('/api/achievements')->assertOk()->json(), 'all_months');

        $this->assertTrue($rond['unlocked']);
        $this->assertSame(12, $rond['progress']);
        $this->assertSame('maanden', $rond['unit']);
    }

    public function test_zondagsrijder_telt_alleen_de_uren_die_op_zondag_vallen(): void
    {
        $user = User::factory()->create();

        // 4 januari 2026 is een zondag: tien keer tien uur is honderd uur.
        for ($week = 0; $week < 10; $week++) {
            $sunday = now()->parse('2026-01-04')->addWeeks($week);

            Reservation::factory()->for($user)->create([
                'starts_at' => $sunday->copy()->setTime(9, 0),
                'ends_at' => $sunday->copy()->setTime(19, 0),
                'all_day' => false,
            ]);
        }

        Sanctum::actingAs($user);

        $zondag = $this->find($this->getJson('/api/achievements')->assertOk()->json(), 'sunday_driver');

        $this->assertTrue($zondag['unlocked']);
        $this->assertEqualsWithDelta(100, $zondag['progress'], 0.01);
        $this->assertSame('uur', $zondag['unit']);
    }

    public function test_zondagsrijder_knipt_een_reservering_bij(): void
    {
        $user = User::factory()->create();

        // Zondagavond 20:00 tot maandagavond 20:00: alleen de vier uur op
        // zondag tellen mee.
        Reservation::factory()->for($user)->create([
            'starts_at' => '2026-01-04 20:00:00',
            'ends_at' => '2026-01-05 20:00:00',
            'all_day' => false,
        ]);

        Sanctum::actingAs($user);

        $achievements = $this->getJson('/api/achievements')->assertOk()->json();

        $this->assertEqualsWithDelta(4, $this->find($achievements, 'sunday_driver')['progress'], 0.01);
        // Terwijl de reservering zelf gewoon 24 uur lang is.
        $this->assertEqualsWithDelta(24, $this->find($achievements, 'total_24_hours')['progress'], 0.01);
    }

    public function test_een_zaterdag_telt_niet_voor_zondagsrijder(): void
    {
        $user = User::factory()->create();

        // 3 januari 2026 is een zaterdag.
        Reservation::factory()->for($user)->create([
            'starts_at' => '2026-01-03 09:00:00',
            'ends_at' => '2026-01-03 19:00:00',
            'all_day' => false,
        ]);

        Sanctum::actingAs($user);

        $achievements = $this->getJson('/api/achievements')->assertOk()->json();

        $this->assertSame(0, (int) $this->find($achievements, 'sunday_driver')['progress']);
        // Maar voor het weekend telt hij wel.
        $this->assertSame(1, $this->find($achievements, 'weekender')['progress']);
    }

    public function test_botsing_kijkt_naar_de_reservering_van_iemand_anders(): void
    {
        $ik = User::factory()->create();
        $iemandAnders = User::factory()->create();

        Reservation::factory()->for($ik)->create([
            'starts_at' => '2026-06-01 09:00:00',
            'ends_at' => '2026-06-01 11:00:00',
            'all_day' => false,
        ]);

        Sanctum::actingAs($ik);

        $this->assertFalse(
            $this->find($this->getJson('/api/achievements')->json(), 'first_conflict')['unlocked'],
        );

        // Aansluiten is geen botsing.
        Reservation::factory()->for($iemandAnders)->create([
            'starts_at' => '2026-06-01 11:00:00',
            'ends_at' => '2026-06-01 13:00:00',
            'all_day' => false,
        ]);

        $this->assertFalse(
            $this->find($this->getJson('/api/achievements')->json(), 'first_conflict')['unlocked'],
        );

        // Overlappen wel.
        Reservation::factory()->for($iemandAnders)->create([
            'starts_at' => '2026-06-01 10:00:00',
            'ends_at' => '2026-06-01 12:00:00',
            'all_day' => false,
        ]);

        $botsing = $this->find($this->getJson('/api/achievements')->json(), 'first_conflict');

        $this->assertTrue($botsing['unlocked']);
        $this->assertSame('keer', $botsing['unit']);
    }

    public function test_een_botsing_met_jezelf_telt_niet(): void
    {
        $ik = User::factory()->create();

        Reservation::factory()->for($ik)->count(2)->create([
            'starts_at' => '2026-06-01 09:00:00',
            'ends_at' => '2026-06-01 11:00:00',
            'all_day' => false,
        ]);

        Sanctum::actingAs($ik);

        $this->assertFalse(
            $this->find($this->getJson('/api/achievements')->json(), 'first_conflict')['unlocked'],
        );
    }

    public function test_de_botsing_dateert_van_de_laatste_van_de_twee(): void
    {
        $ik = User::factory()->create();
        $iemandAnders = User::factory()->create();

        Reservation::factory()->for($ik)->create([
            'created_at' => '2026-05-01 08:00:00',
            'starts_at' => '2026-06-01 09:00:00',
            'ends_at' => '2026-06-01 11:00:00',
            'all_day' => false,
        ]);

        // Iemand anders boekt er later overheen; dán pas is er een botsing.
        Reservation::factory()->for($iemandAnders)->create([
            'created_at' => '2026-05-20 16:45:00',
            'starts_at' => '2026-06-01 10:00:00',
            'ends_at' => '2026-06-01 12:00:00',
            'all_day' => false,
        ]);

        Sanctum::actingAs($ik);

        $botsing = $this->find($this->getJson('/api/achievements')->json(), 'first_conflict');

        $this->assertSame('2026-05-20T16:45:00+02:00', $botsing['unlocked_at']);
    }

    /**
     * Laat iemand tanken bij een bepaalde stand. Geeft de tankbeurt terug.
     *
     * @return array<string, mixed>
     */
    protected function tank(User $user, int $cents, int $kilometers): array
    {
        Sanctum::actingAs($user);

        return $this->postJson('/api/fuel', [
            'amount_cents' => $cents,
            'kilometers' => $kilometers,
        ])->assertCreated()->json();
    }

    public function test_gereden_kilometers_tellen_op(): void
    {
        $coen = User::factory()->create();
        $anja = User::factory()->create();

        OdometerReading::factory()->for($coen)->create(['kilometers' => 69700]);
        OdometerReading::factory()->for($anja)->create(['kilometers' => 69800]);
        OdometerReading::factory()->for($coen)->create(['kilometers' => 70000]);

        Sanctum::actingAs($coen);

        $achievements = $this->getJson('/api/achievements')->assertOk()->json();
        $honderd = $this->find($achievements, 'km_100');

        // Coen reed 200 km; de beginstand levert niemand kilometers op.
        $this->assertTrue($honderd['unlocked']);
        $this->assertSame(200, $honderd['progress']);
        $this->assertSame('km', $honderd['unit']);
        $this->assertFalse($this->find($achievements, 'km_250')['unlocked']);
    }

    public function test_de_kilometers_van_iemand_anders_tellen_niet_mee(): void
    {
        $coen = User::factory()->create();
        $anja = User::factory()->create();

        OdometerReading::factory()->for($coen)->create(['kilometers' => 69700]);
        OdometerReading::factory()->for($anja)->create(['kilometers' => 70700]);

        Sanctum::actingAs($coen);

        $this->assertSame(0, $this->find($this->getJson('/api/achievements')->json(), 'km_100')['progress']);
    }

    public function test_tankbeurten_tellen_op(): void
    {
        $coen = User::factory()->create();

        $stand = 69700;

        foreach (range(1, 5) as $keer) {
            $this->tank($coen, 4000, $stand += 100);
        }

        $achievements = $this->getJson('/api/achievements')->assertOk()->json();

        $this->assertTrue($this->find($achievements, 'first_fuel_up')['unlocked']);
        $this->assertTrue($this->find($achievements, 'fuel_ups_5')['unlocked']);
        $this->assertSame(5, $this->find($achievements, 'fuel_ups_10')['progress']);
        $this->assertSame('tankbeurten', $this->find($achievements, 'fuel_ups_10')['unit']);
    }

    public function test_een_dure_tankbeurt_moet_er_echt_overheen(): void
    {
        $coen = User::factory()->create();

        // Precies 75 euro is nog geen dure grap.
        $this->tank($coen, 7500, 69700);

        $this->assertFalse(
            $this->find($this->getJson('/api/achievements')->json(), 'expensive_fuel_up')['unlocked'],
        );

        $this->tank($coen, 7501, 69800);

        $duur = $this->find($this->getJson('/api/achievements')->json(), 'expensive_fuel_up');

        $this->assertTrue($duur['unlocked']);
        // De hoogste losse tankbeurt, niet het totaal.
        $this->assertEqualsWithDelta(75.01, $duur['progress'], 0.001);
        $this->assertSame('euro', $duur['unit']);
    }

    public function test_het_totaal_aan_brandstof_telt_op(): void
    {
        $coen = User::factory()->create();

        $this->tank($coen, 6000, 69700);
        $this->tank($coen, 4550, 69900);

        $totaal = $this->find($this->getJson('/api/achievements')->json(), 'paid_100');

        $this->assertTrue($totaal['unlocked']);
        $this->assertEqualsWithDelta(105.5, $totaal['progress'], 0.001);
    }

    public function test_saldo_prestaties_kijken_naar_de_verste_uitslag(): void
    {
        $coen = User::factory()->create(['name' => 'Coen']);
        $anja = User::factory()->create(['name' => 'Anja']);

        // Anja rijdt alles; Coen tankt en schiet dus voor.
        OdometerReading::factory()->for($coen)->create(['kilometers' => 69700]);
        OdometerReading::factory()->for($anja)->create(['kilometers' => 70700]);

        $this->tank($coen, 12000, 70700);

        Sanctum::actingAs($coen);
        $vanCoen = $this->getJson('/api/achievements')->assertOk()->json();

        // Coen legde 120 euro neer en reed zelf niets: 120 euro tegoed.
        $this->assertTrue($this->find($vanCoen, 'credit_100')['unlocked']);
        $this->assertEqualsWithDelta(120, $this->find($vanCoen, 'credit_100')['progress'], 0.001);
        $this->assertFalse($this->find($vanCoen, 'debt_25')['unlocked']);

        Sanctum::actingAs($anja);
        $vanAnja = $this->getJson('/api/achievements')->assertOk()->json();

        $this->assertTrue($this->find($vanAnja, 'debt_100')['unlocked']);
        $this->assertEqualsWithDelta(120, $this->find($vanAnja, 'debt_100')['progress'], 0.001);
        $this->assertFalse($this->find($vanAnja, 'credit_25')['unlocked']);
    }

    public function test_een_tegoed_dat_weer_is_ingelopen_blijft_behaald(): void
    {
        $coen = User::factory()->create(['name' => 'Coen']);
        $anja = User::factory()->create(['name' => 'Anja']);

        OdometerReading::factory()->for($coen)->create(['kilometers' => 69700]);
        OdometerReading::factory()->for($anja)->create(['kilometers' => 70700]);

        // Coen tankt: 120 euro tegoed.
        $this->tank($coen, 12000, 70700);

        // Daarna rijdt Coen alles en tankt Anja, waardoor het weer gelijk trekt.
        OdometerReading::factory()->for($coen)->create(['kilometers' => 71700]);
        $this->tank($anja, 12000, 71700);

        Sanctum::actingAs($coen);
        $achievements = $this->getJson('/api/achievements')->assertOk()->json();

        // Zijn saldo staat nu op nul, maar hij heeft ooit 120 euro tegoed
        // gehad; die prestatie raakt hij niet meer kwijt.
        $this->assertTrue($this->find($achievements, 'credit_100')['unlocked']);
        $this->assertEqualsWithDelta(120, $this->find($achievements, 'credit_100')['progress'], 0.001);
    }

    public function test_elke_prestatie_heeft_een_teller_die_bestaat(): void
    {
        // Vangt een typefout in `metric` af voordat de app een 500 krijgt.
        Sanctum::actingAs(User::factory()->create());

        $achievements = $this->getJson('/api/achievements')->assertOk()->json();

        $this->assertCount(count(Achievements::ALL), $achievements);
        $this->assertSame(
            collect(Achievements::ALL)->pluck('id')->all(),
            collect($achievements)->pluck('id')->all(),
        );

        foreach ($achievements as $achievement) {
            $this->assertIsNumeric($achievement['progress'], "{$achievement['id']} heeft geen stand.");
            $this->assertNotSame('', $achievement['unit']);
        }
    }

    public function test_de_datum_van_een_annulering_is_het_moment_van_annuleren(): void
    {
        $user = User::factory()->create();
        $reservation = Reservation::factory()->for($user)->create();

        $this->travelTo('2026-07-04 16:20:00');
        $reservation->delete();
        $this->travelBack();

        Sanctum::actingAs($user);

        $eerste = $this->find($this->getJson('/api/achievements')->assertOk()->json(), 'first_cancellation');

        $this->assertSame('2026-07-04T16:20:00+02:00', $eerste['unlocked_at']);
    }
}
