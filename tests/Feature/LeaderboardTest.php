<?php

namespace Tests\Feature;

use App\Models\FuelUp;
use App\Models\OdometerReading;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LeaderboardTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    protected function board(): array
    {
        return $this->getJson('/api/leaderboard')->assertOk()->json();
    }

    /**
     * De regel van één persoon uit het klassement.
     *
     * @return array<string, mixed>
     */
    protected function entryFor(User $user): array
    {
        $entry = collect($this->board()['entries'])
            ->firstWhere('user.id', $user->id);

        $this->assertNotNull($entry, "Geen klassementsregel voor {$user->name}.");

        return $entry;
    }

    public function test_het_klassement_vereist_een_api_token(): void
    {
        $this->getJson('/api/leaderboard')->assertUnauthorized();
    }

    public function test_iedereen_staat_in_het_klassement_ook_zonder_iets_gedaan_te_hebben(): void
    {
        $coen = User::factory()->create(['name' => 'Coen']);
        User::factory()->create(['name' => 'Anja']);

        Sanctum::actingAs($coen);

        $board = $this->board();

        $this->assertCount(2, $board['entries']);
        $this->assertSame(0, $board['entries'][0]['kilometers']);
        $this->assertSame(0, $board['entries'][0]['fuelled_cents']);
        $this->assertSame(0, $board['entries'][0]['reservations']);
    }

    public function test_kilometers_komen_op_naam_van_wie_de_stand_doorgaf(): void
    {
        $coen = User::factory()->create();
        $anja = User::factory()->create();

        // De eerste stand is alleen het beginpunt en levert niemand kilometers op.
        OdometerReading::factory()->for($coen)->create(['kilometers' => 69700]);
        OdometerReading::factory()->for($anja)->create(['kilometers' => 69850]);
        OdometerReading::factory()->for($coen)->create(['kilometers' => 69900]);

        Sanctum::actingAs($coen);

        $this->assertSame(150, $this->entryFor($anja)['kilometers']);
        $this->assertSame(50, $this->entryFor($coen)['kilometers']);
    }

    public function test_het_getankte_bedrag_telt_op_over_alle_tankbeurten(): void
    {
        $coen = User::factory()->create();

        FuelUp::factory()->for($coen)->create(['amount_cents' => 4500]);
        FuelUp::factory()->for($coen)->create(['amount_cents' => 5500]);

        Sanctum::actingAs($coen);

        $this->assertSame(10000, $this->entryFor($coen)['fuelled_cents']);
    }

    public function test_geannuleerde_reserveringen_tellen_niet_mee(): void
    {
        $coen = User::factory()->create();

        Reservation::factory()->for($coen)->count(3)->create();
        Reservation::factory()->for($coen)->create()->delete();

        Sanctum::actingAs($coen);

        $this->assertSame(3, $this->entryFor($coen)['reservations']);
    }

    public function test_je_ziet_ook_de_cijfers_van_de_anderen(): void
    {
        $coen = User::factory()->create();
        $anja = User::factory()->create();

        Reservation::factory()->for($anja)->count(2)->create();

        Sanctum::actingAs($coen);

        $this->assertSame(2, $this->entryFor($anja)['reservations']);
    }
}
