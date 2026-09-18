<?php

namespace Tests\Feature;

use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReservationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Een compleet verzoek; losse velden overschrijf je per test.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function payload(array $overrides = []): array
    {
        return array_merge([
            'starts_at' => '2026-09-12T09:00:00+02:00',
            'ends_at' => '2026-09-12T17:00:00+02:00',
            'urgency' => 0,
            'all_day' => false,
        ], $overrides);
    }

    public function test_een_reservering_kan_worden_aangemaakt(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/reservations', $this->payload([
            'description' => 'Naar de meubelboulevard',
            'urgency' => 1,
        ]));

        $response->assertCreated()
            ->assertJsonPath('description', 'Naar de meubelboulevard')
            ->assertJsonPath('urgency', 1)
            ->assertJsonPath('all_day', false)
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.name', $user->name);

        $this->assertDatabaseHas('reservations', [
            'user_id' => $user->id,
            'description' => 'Naar de meubelboulevard',
            'urgency' => 1,
            'all_day' => false,
        ]);
    }

    public function test_alleen_de_omschrijving_is_optioneel(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/reservations', $this->payload())
            ->assertCreated()
            ->assertJsonPath('description', null);

        $this->postJson('/api/reservations', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['starts_at', 'ends_at', 'urgency', 'all_day'])
            ->assertJsonMissingValidationErrors('description');
    }

    public function test_een_hele_dag_reserveren_loopt_van_begin_tot_eind_van_de_dag(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/reservations', [
            'starts_at' => '2026-09-12',
            'ends_at' => '2026-09-12',
            'urgency' => 1,
            'all_day' => true,
        ])
            ->assertCreated()
            ->assertJsonPath('all_day', true)
            ->assertJsonPath('starts_at', '2026-09-12T00:00:00+02:00')
            ->assertJsonPath('ends_at', '2026-09-12T23:59:59+02:00');
    }

    public function test_een_hele_dag_reservering_kan_meerdere_dagen_beslaan(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/reservations', [
            'starts_at' => '2026-09-12',
            'ends_at' => '2026-09-14',
            'urgency' => 0,
            'all_day' => true,
        ])
            ->assertCreated()
            ->assertJsonPath('starts_at', '2026-09-12T00:00:00+02:00')
            ->assertJsonPath('ends_at', '2026-09-14T23:59:59+02:00');
    }

    public function test_meegestuurde_tijden_worden_bij_hele_dag_genegeerd(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/reservations', $this->payload(['all_day' => true]))
            ->assertCreated()
            ->assertJsonPath('starts_at', '2026-09-12T00:00:00+02:00')
            ->assertJsonPath('ends_at', '2026-09-12T23:59:59+02:00');
    }

    public function test_omschakelen_naar_hele_dag_rekt_een_bestaande_reservering_op(): void
    {
        $user = User::factory()->create();
        $reservation = Reservation::factory()->for($user)->create([
            'starts_at' => '2026-09-20 09:00',
            'ends_at' => '2026-09-20 12:00',
        ]);

        Sanctum::actingAs($user);

        $this->patchJson("/api/reservations/{$reservation->id}", ['all_day' => true])
            ->assertOk()
            ->assertJsonPath('starts_at', '2026-09-20T00:00:00+02:00')
            ->assertJsonPath('ends_at', '2026-09-20T23:59:59+02:00');
    }

    public function test_de_einddatum_moet_na_de_startdatum_liggen(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/reservations', $this->payload([
            'starts_at' => '2026-09-12T17:00:00+02:00',
            'ends_at' => '2026-09-12T09:00:00+02:00',
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('ends_at');
    }

    public function test_urgentie_is_alleen_0_of_1(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/reservations', $this->payload(['urgency' => 2]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('urgency');
    }

    public function test_twee_reserveringen_mogen_op_hetzelfde_tijdstip(): void
    {
        $coen = User::factory()->create();
        $anja = User::factory()->create();

        Sanctum::actingAs($coen);
        $this->postJson('/api/reservations', $this->payload(['urgency' => 0]))->assertCreated();

        Sanctum::actingAs($anja);
        $this->postJson('/api/reservations', $this->payload(['urgency' => 1]))->assertCreated();

        $this->assertDatabaseCount('reservations', 2);
        $this->getJson('/api/reservations')->assertOk()->assertJsonCount(2);
    }

    public function test_iedereen_ziet_alle_reserveringen_op_volgorde_van_startdatum(): void
    {
        $anja = User::factory()->create(['name' => 'Anja Vink']);
        $fred = User::factory()->create(['name' => 'Fred Vink']);

        Reservation::factory()->for($fred)->create(['starts_at' => '2026-09-12 09:00', 'ends_at' => '2026-09-12 12:00']);
        Reservation::factory()->for($anja)->create(['starts_at' => '2026-09-11 09:00', 'ends_at' => '2026-09-11 12:00']);

        Sanctum::actingAs($anja);

        $this->getJson('/api/reservations')
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.user.name', 'Anja Vink')
            ->assertJsonPath('1.user.name', 'Fred Vink');
    }

    public function test_de_lijst_kan_op_periode_worden_gefilterd(): void
    {
        $user = User::factory()->create();
        Reservation::factory()->for($user)->create(['starts_at' => '2026-09-05 09:00', 'ends_at' => '2026-09-05 12:00']);
        $inPeriode = Reservation::factory()->for($user)->create(['starts_at' => '2026-09-20 09:00', 'ends_at' => '2026-09-20 12:00']);

        Sanctum::actingAs($user);

        $this->getJson('/api/reservations?from=2026-09-15&to=2026-09-30')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $inPeriode->id);
    }

    public function test_een_losse_reservering_kan_worden_opgehaald(): void
    {
        $user = User::factory()->create(['name' => 'Joost Vink']);
        $reservation = Reservation::factory()->for($user)->allDay()->create();

        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/reservations/{$reservation->id}")
            ->assertOk()
            ->assertJsonPath('id', $reservation->id)
            ->assertJsonPath('all_day', true)
            ->assertJsonPath('user.name', 'Joost Vink');
    }

    public function test_een_reservering_kan_deels_worden_bijgewerkt(): void
    {
        $user = User::factory()->create();
        $reservation = Reservation::factory()->for($user)->create([
            'starts_at' => '2026-09-20 09:00',
            'ends_at' => '2026-09-20 12:00',
            'urgency' => 0,
        ]);

        Sanctum::actingAs($user);

        $this->patchJson("/api/reservations/{$reservation->id}", ['urgency' => 1])
            ->assertOk()
            ->assertJsonPath('urgency', 1);

        $this->assertSame('2026-09-20 09:00:00', $reservation->fresh()->starts_at->format('Y-m-d H:i:s'));
    }

    public function test_bijwerken_mag_de_einddatum_niet_voor_de_startdatum_zetten(): void
    {
        $user = User::factory()->create();
        $reservation = Reservation::factory()->for($user)->create([
            'starts_at' => '2026-09-20 09:00',
            'ends_at' => '2026-09-20 12:00',
        ]);

        Sanctum::actingAs($user);

        $this->patchJson("/api/reservations/{$reservation->id}", ['ends_at' => '2026-09-20 08:00'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('ends_at');
    }

    public function test_je_kunt_de_reservering_van_iemand_anders_niet_wijzigen_of_verwijderen(): void
    {
        $reservation = Reservation::factory()->for(User::factory())->create();

        Sanctum::actingAs(User::factory()->create());

        $this->patchJson("/api/reservations/{$reservation->id}", ['urgency' => 1])->assertStatus(403);
        $this->deleteJson("/api/reservations/{$reservation->id}")->assertStatus(403);

        $this->assertDatabaseHas('reservations', ['id' => $reservation->id]);
    }

    public function test_je_kunt_je_eigen_reservering_verwijderen(): void
    {
        $user = User::factory()->create();
        $reservation = Reservation::factory()->for($user)->create();

        Sanctum::actingAs($user);

        $this->deleteJson("/api/reservations/{$reservation->id}")->assertOk();

        // De regel blijft staan met een `deleted_at`, zodat annuleringen mee
        // kunnen tellen voor de prestaties. Uit de lijst is hij wel weg.
        $this->assertSoftDeleted('reservations', ['id' => $reservation->id]);

        $this->getJson('/api/reservations')->assertOk()->assertJsonCount(0);
    }

    public function test_reserveringen_vereisen_een_api_token(): void
    {
        $reservation = Reservation::factory()->for(User::factory())->create();

        $this->getJson('/api/reservations')->assertStatus(401);
        $this->postJson('/api/reservations', [])->assertStatus(401);
        $this->getJson("/api/reservations/{$reservation->id}")->assertStatus(401);
        $this->patchJson("/api/reservations/{$reservation->id}", [])->assertStatus(401);
        $this->deleteJson("/api/reservations/{$reservation->id}")->assertStatus(401);
    }
}
