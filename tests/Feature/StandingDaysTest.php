<?php

namespace Tests\Feature;

use App\Console\Commands\ReserveStandingDays;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StandingDaysTest extends TestCase
{
    use RefreshDatabase;

    protected function anja(): User
    {
        return User::factory()->create(['name' => 'Anja', 'color' => null]);
    }

    public function test_de_vaste_dagen_van_een_maand_worden_gezet(): void
    {
        $anja = $this->anja();

        // Oktober 2026 heeft 4 maandagen, 4 dinsdagen, 4 woensdagen en 5 donderdagen.
        $this->artisan('reservations:standing', ['--month' => '2026-10'])->assertSuccessful();

        $reservations = $anja->reservations()->orderBy('starts_at')->get();

        $this->assertCount(17, $reservations);

        foreach ($reservations as $reservation) {
            $this->assertContains($reservation->starts_at->dayOfWeekIso, [1, 2, 3, 4]);
            $this->assertSame('08:00', $reservation->starts_at->format('H:i'));
            $this->assertSame('17:30', $reservation->ends_at->format('H:i'));
            $this->assertSame('Werken', $reservation->description);
            $this->assertFalse($reservation->all_day);
            $this->assertSame(Reservation::URGENCY_NORMAL, $reservation->urgency);
        }

        // Er valt niets in het weekend of op vrijdag.
        $this->assertSame('2026-10-01', $reservations->first()->starts_at->toDateString());
        $this->assertSame('2026-10-29', $reservations->last()->starts_at->toDateString());
    }

    public function test_zonder_maand_pakt_hij_de_maand_over_een_maand(): void
    {
        $anja = $this->anja();

        $this->travelTo('2026-01-15 03:00:00');
        $this->artisan('reservations:standing')->assertSuccessful();
        $this->travelBack();

        $months = $anja->reservations()->get()
            ->map(fn (Reservation $reservation) => $reservation->starts_at->format('Y-m'))
            ->unique()
            ->values();

        // In januari regel je februari.
        $this->assertSame(['2026-02'], $months->all());
    }

    public function test_twee_keer_draaien_maakt_niets_dubbel(): void
    {
        $anja = $this->anja();

        $this->artisan('reservations:standing', ['--month' => '2026-10'])->assertSuccessful();
        $this->artisan('reservations:standing', ['--month' => '2026-10'])
            ->expectsOutputToContain('0 gezet, 17 overgeslagen.')
            ->assertSuccessful();

        $this->assertSame(17, $anja->reservations()->count());
    }

    public function test_een_afgezegde_vaste_dag_komt_niet_terug(): void
    {
        $anja = $this->anja();

        $this->artisan('reservations:standing', ['--month' => '2026-10'])->assertSuccessful();

        $eerste = $anja->reservations()->orderBy('starts_at')->first();

        Sanctum::actingAs($anja);
        $this->deleteJson("/api/reservations/{$eerste->id}")->assertOk();

        // De nacht erna draait het commando weer.
        $this->artisan('reservations:standing', ['--month' => '2026-10'])->assertSuccessful();

        $this->assertSame(16, $anja->reservations()->count());
        $this->assertSoftDeleted('reservations', ['id' => $eerste->id]);
        $this->assertSame(
            1,
            Reservation::withTrashed()->where('starts_at', $eerste->starts_at)->count(),
        );
    }

    public function test_de_vaste_dagen_zijn_gewoon_te_annuleren(): void
    {
        $anja = $this->anja();

        $this->artisan('reservations:standing', ['--month' => '2026-10'])->assertSuccessful();

        $reservation = $anja->reservations()->first();

        Sanctum::actingAs($anja);

        $this->deleteJson("/api/reservations/{$reservation->id}")->assertOk();

        $this->assertSoftDeleted('reservations', ['id' => $reservation->id]);
    }

    public function test_het_werkt_ook_zonder_gekozen_kleur(): void
    {
        $anja = $this->anja();

        $this->assertNull($anja->color);

        $this->artisan('reservations:standing', ['--month' => '2026-10'])
            ->expectsOutputToContain('nog geen kleur gekozen')
            ->assertSuccessful();

        Sanctum::actingAs($anja);

        // De API geeft haar kleur netjes als null terug, en dat mag.
        $this->getJson('/api/reservations?from=2026-10-01&to=2026-10-31')
            ->assertOk()
            ->assertJsonPath('0.user.name', 'Anja')
            ->assertJsonPath('0.user.color', null);
    }

    public function test_een_onbekende_gebruiker_geeft_een_nette_melding(): void
    {
        $this->artisan('reservations:standing', ['--user' => 'Pietje', '--month' => '2026-10'])
            ->expectsOutputToContain('Er is geen gebruiker met de naam Pietje.')
            ->assertFailed();
    }

    public function test_een_maand_in_het_verkeerde_formaat_wordt_geweigerd(): void
    {
        $this->anja();

        $this->artisan('reservations:standing', ['--month' => 'oktober'])
            ->expectsOutputToContain('bijvoorbeeld --month=2026-10')
            ->assertFailed();

        $this->assertSame(0, Reservation::count());
    }

    public function test_de_vaste_dagen_staan_los_van_een_eigen_reservering(): void
    {
        $anja = $this->anja();

        // Anja reserveert zelf een avond in dezelfde maand.
        Reservation::factory()->for($anja)->create([
            'starts_at' => '2026-10-05 19:00:00',
            'ends_at' => '2026-10-05 21:00:00',
            'all_day' => false,
        ]);

        $this->artisan('reservations:standing', ['--month' => '2026-10'])->assertSuccessful();

        // Die avond blijft staan, en de vaste dag van die maandag komt erbij.
        $this->assertSame(18, $anja->reservations()->count());
        $this->assertSame(
            2,
            $anja->reservations()->whereDate('starts_at', '2026-10-05')->count(),
        );
    }

    public function test_de_afspraak_staat_op_een_plek(): void
    {
        // Verandert de afspraak, dan hoeft er maar op één plek iets aan.
        $this->assertSame('Anja', ReserveStandingDays::USER);
        $this->assertSame([1, 2, 3, 4], ReserveStandingDays::DAYS);
        $this->assertSame('08:00', ReserveStandingDays::STARTS_AT);
        $this->assertSame('17:30', ReserveStandingDays::ENDS_AT);
        $this->assertSame('Werken', ReserveStandingDays::DESCRIPTION);
    }
}
