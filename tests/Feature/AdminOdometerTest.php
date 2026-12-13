<?php

namespace Tests\Feature;

use App\Models\OdometerReading;
use App\Models\User;
use App\Support\FuelLedger;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminOdometerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Voer een stand in op naam van iemand anders.
     */
    protected function voerIn(User $voor, int $kilometers, ?string $op = null): TestResponse
    {
        return $this->postJson('/api/admin/odometer', array_filter([
            'user_id' => $voor->id,
            'kilometers' => $kilometers,
            'recorded_at' => $op,
        ]));
    }

    public function test_alleen_een_beheerder_mag_standen_voor_een_ander_invoeren(): void
    {
        $thijs = User::factory()->create(['name' => 'Thijs']);
        $anja = User::factory()->create(['name' => 'Anja']);

        Sanctum::actingAs($anja);

        $this->voerIn($thijs, 60233)->assertForbidden();
        $this->assertDatabaseCount('odometer_readings', 0);
    }

    public function test_zonder_token_kan_het_al_helemaal_niet(): void
    {
        $thijs = User::factory()->create();

        $this->postJson('/api/admin/odometer', [
            'user_id' => $thijs->id,
            'kilometers' => 60233,
        ])->assertUnauthorized();
    }

    public function test_de_beheerder_voert_een_stand_in_op_naam_van_een_ander(): void
    {
        $coen = User::factory()->create(['name' => 'Coen', 'is_admin' => true]);
        $thijs = User::factory()->create(['name' => 'Thijs']);

        Sanctum::actingAs($coen);

        $this->voerIn($thijs, 60233)
            ->assertCreated()
            ->assertJsonPath('kilometers', 60233)
            ->assertJsonPath('user.name', 'Thijs');

        // De stand staat op naam van Thijs, niet van Coen.
        $this->assertDatabaseHas('odometer_readings', [
            'user_id' => $thijs->id,
            'kilometers' => 60233,
        ]);
    }

    /**
     * Het scenario waar dit allemaal om begonnen is: Anja en Joost hebben hun
     * stand doorgegeven, en achteraf blijkt dat Thijs er tussendoor heeft
     * gereden.
     */
    public function test_een_stand_van_tussendoor_komt_op_de_goede_plek_in_de_historie(): void
    {
        $coen = User::factory()->create(['is_admin' => true]);
        $anja = User::factory()->create(['name' => 'Anja']);
        $joost = User::factory()->create(['name' => 'Joost']);
        $thijs = User::factory()->create(['name' => 'Thijs']);

        OdometerReading::factory()->for($anja)->create([
            'kilometers' => 60178,
            'created_at' => Carbon::parse('2026-10-01 09:00'),
        ]);

        OdometerReading::factory()->for($joost)->create([
            'kilometers' => 60354,
            'created_at' => Carbon::parse('2026-10-03 18:00'),
        ]);

        Sanctum::actingAs($coen);

        $this->voerIn($thijs, 60233, '2026-10-02 12:00')->assertCreated();

        // Thijs reed van 60178 naar 60233, Joost van 60233 naar 60354. Zonder
        // de juiste plek in de historie zou Joost die 55 kilometer van Thijs
        // op zijn naam hebben gekregen.
        $kilometers = FuelLedger::kilometersBetween();

        $this->assertSame(55, $kilometers[$thijs->id]);
        $this->assertSame(121, $kilometers[$joost->id]);
        $this->assertArrayNotHasKey($anja->id, $kilometers->toArray());
    }

    public function test_een_stand_die_niet_tussen_de_buren_past_wordt_geweigerd(): void
    {
        $coen = User::factory()->create(['is_admin' => true]);
        $anja = User::factory()->create();
        $thijs = User::factory()->create();

        OdometerReading::factory()->for($anja)->create([
            'kilometers' => 60178,
            'created_at' => Carbon::parse('2026-10-01 09:00'),
        ]);

        OdometerReading::factory()->for($anja)->create([
            'kilometers' => 60354,
            'created_at' => Carbon::parse('2026-10-03 18:00'),
        ]);

        Sanctum::actingAs($coen);

        // Hoger dan de stand die erna komt.
        $this->voerIn($thijs, 60999, '2026-10-02 12:00')
            ->assertStatus(422)
            ->assertJsonValidationErrors('kilometers');

        // En lager dan de stand ervoor.
        $this->voerIn($thijs, 60000, '2026-10-02 12:00')
            ->assertStatus(422)
            ->assertJsonValidationErrors('kilometers');

        $this->assertDatabaseCount('odometer_readings', 2);
    }

    public function test_een_stand_uit_de_toekomst_wordt_geweigerd(): void
    {
        $coen = User::factory()->create(['is_admin' => true]);
        $thijs = User::factory()->create();

        Sanctum::actingAs($coen);

        $this->voerIn($thijs, 60233, Carbon::now()->addDay()->toIso8601String())
            ->assertStatus(422)
            ->assertJsonValidationErrors('recorded_at');
    }

    public function test_de_beheerder_mag_de_stand_van_een_ander_weghalen(): void
    {
        $coen = User::factory()->create(['is_admin' => true]);
        $thijs = User::factory()->create();

        $stand = OdometerReading::factory()->for($thijs)->create(['kilometers' => 60233]);

        Sanctum::actingAs($coen);

        $this->deleteJson("/api/admin/odometer/{$stand->id}")->assertOk();
        $this->assertDatabaseCount('odometer_readings', 0);
    }

    public function test_de_gewone_route_blijft_streng(): void
    {
        $anja = User::factory()->create();

        OdometerReading::factory()->for($anja)->create(['kilometers' => 60354]);

        Sanctum::actingAs($anja);

        // Via de gewone weg kan een stand nog steeds niet omlaag.
        $this->postJson('/api/odometer', ['kilometers' => 60233])
            ->assertStatus(422)
            ->assertJsonValidationErrors('kilometers');
    }

    public function test_de_app_ziet_wie_beheerder_is(): void
    {
        $coen = User::factory()->create(['is_admin' => true]);
        $anja = User::factory()->create();

        Sanctum::actingAs($coen);
        $this->getJson('/api/me')->assertOk()->assertJsonPath('is_admin', true);

        Sanctum::actingAs($anja);
        $this->getJson('/api/me')->assertOk()->assertJsonPath('is_admin', false);
    }

    public function test_de_lijst_met_gebruikers_is_op_te_vragen(): void
    {
        $coen = User::factory()->create(['name' => 'Coen']);
        User::factory()->create(['name' => 'Thijs']);

        Sanctum::actingAs($coen);

        // Resources worden zonder `data`-omhulsel teruggegeven, zie
        // AppServiceProvider::boot().
        $this->getJson('/api/users')
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.name', 'Coen')
            // De persoonlijke code mag er niet in staan.
            ->assertJsonMissingPath('0.user_token');
    }
}
