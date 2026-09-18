<?php

namespace Tests\Feature;

use App\Models\FuelUp;
use App\Models\OdometerReading;
use App\Models\User;
use App\Support\FuelLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FuelTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Laat iemand een kilometerstand doorgeven. De kilometers sinds de vorige
     * stand komen daarmee op zijn naam.
     */
    protected function register(User $user, int $kilometers): OdometerReading
    {
        return OdometerReading::factory()->for($user)->create(['kilometers' => $kilometers]);
    }

    /**
     * Tank voor een bedrag. Geef je geen stand mee, dan gebruiken we de stand
     * van nu; er komt dan geen kilometer bij.
     */
    protected function tank(int $cents, ?int $kilometers = null): TestResponse
    {
        return $this->postJson('/api/fuel', [
            'amount_cents' => $cents,
            'kilometers' => $kilometers ?? (OdometerReading::mostRecent()?->kilometers ?? 0),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function overview(): array
    {
        return $this->getJson('/api/fuel')->assertOk()->json();
    }

    public function test_brandstof_vereist_een_api_token(): void
    {
        $this->getJson('/api/fuel')->assertUnauthorized();
        $this->postJson('/api/fuel', ['amount_cents' => 5000, 'kilometers' => 70000])
            ->assertUnauthorized();
    }

    public function test_kilometers_komen_op_naam_van_wie_de_stand_doorgeeft(): void
    {
        $coen = User::factory()->create(['name' => 'Coen']);
        $anja = User::factory()->create(['name' => 'Anja']);

        // De eerste stand is alleen het beginpunt.
        $this->register($coen, 69700);
        $this->register($anja, 69850);
        $this->register($coen, 69900);

        $kilometers = FuelLedger::kilometersSinceLastFuelUp();

        $this->assertSame(150, $kilometers[$anja->id]);
        $this->assertSame(50, $kilometers[$coen->id]);
    }

    public function test_de_eerste_stand_levert_niemand_kilometers_op(): void
    {
        $coen = User::factory()->create();
        $this->register($coen, 69700);

        Sanctum::actingAs($coen);

        $this->assertSame(0, $this->overview()['since_last_fuel_up']['kilometers']);
    }

    public function test_tanken_legt_de_kilometerstand_vast(): void
    {
        $coen = User::factory()->create();
        $this->register($coen, 69700);

        Sanctum::actingAs($coen);
        $this->tank(6000, 70000)->assertCreated();

        // De stand van het tankstation staat gewoon in de historie.
        $this->assertDatabaseHas('odometer_readings', [
            'user_id' => $coen->id,
            'kilometers' => 70000,
        ]);

        $this->assertSame(70000, OdometerReading::mostRecent()->kilometers);
    }

    public function test_de_stand_bij_het_tanken_telt_mee_voor_wie_tankt(): void
    {
        $coen = User::factory()->create(['name' => 'Coen']);
        $anja = User::factory()->create(['name' => 'Anja']);

        $this->register($coen, 69700);   // beginstand
        $this->register($anja, 69800);   // Anja: 100 km

        // Coen rijdt 200 km en gaat tanken zónder eerst zijn stand door te
        // geven. Die kilometers moeten toch meetellen, anders betaalt Anja mee
        // aan brandstof die Coen heeft opgereden.
        Sanctum::actingAs($coen);
        $this->tank(6000, 70000)->assertCreated();

        $delen = collect($this->overview()['fuel_ups'][0]['shares'])->keyBy('user.name');

        $this->assertSame(200, $delen['Coen']['kilometers']);
        $this->assertSame(100, $delen['Anja']['kilometers']);
        $this->assertSame(4000, $delen['Coen']['amount_cents']);
        $this->assertSame(2000, $delen['Anja']['amount_cents']);
    }

    public function test_een_tankbeurt_wordt_over_de_kilometers_verdeeld(): void
    {
        $coen = User::factory()->create(['name' => 'Coen']);
        $anja = User::factory()->create(['name' => 'Anja']);

        $this->register($coen, 69700);
        $this->register($coen, 69900);   // Coen: 200 km
        $this->register($anja, 70000);   // Anja: 100 km

        Sanctum::actingAs($coen);

        // 60 euro over 300 km: Coen twee derde, Anja een derde.
        $this->tank(6000)
            ->assertCreated()
            ->assertJsonPath('amount_cents', 6000)
            ->assertJsonPath('kilometers', 300);

        $delen = collect($this->overview()['fuel_ups'][0]['shares'])->keyBy('user.name');

        $this->assertSame(4000, $delen['Coen']['amount_cents']);
        $this->assertSame(2000, $delen['Anja']['amount_cents']);
    }

    public function test_wie_tankt_krijgt_het_bedrag_bij_zijn_saldo(): void
    {
        $coen = User::factory()->create(['name' => 'Coen']);
        $anja = User::factory()->create(['name' => 'Anja']);

        $this->register($coen, 69700);
        $this->register($coen, 69900);   // Coen: 200 km
        $this->register($anja, 70000);   // Anja: 100 km

        Sanctum::actingAs($coen);
        $this->tank(6000)->assertCreated();

        $saldo = collect($this->overview()['balances'])->keyBy('user.name');

        // Coen legde 60 euro neer en gebruikte er zelf 40 van.
        $this->assertSame(2000, $saldo['Coen']['balance_cents']);
        $this->assertSame(-2000, $saldo['Anja']['balance_cents']);
    }

    public function test_alle_saldos_bij_elkaar_zijn_altijd_nul(): void
    {
        $mensen = User::factory()->count(4)->create();

        $stand = 69700;
        $this->register($mensen[0], $stand);

        // Een rommelig aantal kilometers en bedragen die niet mooi delen.
        foreach ([137, 421, 89, 613, 45, 298] as $index => $erbij) {
            $stand += $erbij;
            $this->register($mensen[$index % 4], $stand);
        }

        foreach ([5137, 6299, 4783] as $bedrag) {
            Sanctum::actingAs($mensen[$bedrag % 4]);

            // Bij het tanken staat de teller weer wat verder.
            $stand += 173;
            $this->tank($bedrag, $stand)->assertCreated();

            $stand += 200;
            $this->register($mensen[$bedrag % 3], $stand);
        }

        $this->assertSame(0, (int) FuelLedger::balances()->sum());
    }

    public function test_er_valt_geen_cent_weg_bij_het_verdelen(): void
    {
        $mensen = User::factory()->count(3)->create();

        // 100 euro over drie mensen met evenveel kilometers: 33,34 en 2 x 33,33.
        $kilometers = collect([
            $mensen[0]->id => 100,
            $mensen[1]->id => 100,
            $mensen[2]->id => 100,
        ]);

        $delen = FuelLedger::split(10000, $kilometers, $mensen[0]->id);

        $this->assertSame(10000, (int) $delen->sum());
        $this->assertEqualsCanonicalizing([3334, 3333, 3333], $delen->values()->all());
    }

    public function test_zonder_gereden_kilometers_betaalt_de_tanker_het_zelf(): void
    {
        $coen = User::factory()->create(['name' => 'Coen']);
        User::factory()->create(['name' => 'Anja']);

        Sanctum::actingAs($coen);

        // De allereerste stand is het beginpunt; er valt nog niets te verdelen.
        $this->tank(5000, 69700)->assertCreated();

        $saldo = collect($this->overview()['balances'])->keyBy('user.name');

        $this->assertSame(0, $saldo['Coen']['balance_cents']);
        $this->assertSame(0, $saldo['Anja']['balance_cents']);
    }

    public function test_alleen_de_kilometers_sinds_de_laatste_tankbeurt_tellen_mee(): void
    {
        $coen = User::factory()->create(['name' => 'Coen']);
        $anja = User::factory()->create(['name' => 'Anja']);

        $this->register($coen, 69700);

        Sanctum::actingAs($coen);
        $this->tank(6000, 70000)->assertCreated();   // Coen: 300 km, betaald

        // Daarna rijdt alleen Anja nog.
        $this->register($anja, 70200);   // Anja: 200 km

        $overzicht = $this->overview();
        $perPersoon = collect($overzicht['since_last_fuel_up']['per_user'])->keyBy('user.name');

        $this->assertSame(200, $overzicht['since_last_fuel_up']['kilometers']);
        $this->assertSame(200, $perPersoon['Anja']['kilometers']);
        $this->assertSame(0, $perPersoon['Coen']['kilometers']);
    }

    public function test_het_overzicht_noemt_de_laatste_stand(): void
    {
        $coen = User::factory()->create();

        Sanctum::actingAs($coen);

        $this->assertNull($this->overview()['since_last_fuel_up']['odometer']);

        $this->register($coen, 69700);

        $this->assertSame(69700, $this->overview()['since_last_fuel_up']['odometer']);
    }

    public function test_een_oude_verdeling_verandert_niet_meer(): void
    {
        $coen = User::factory()->create(['name' => 'Coen']);
        $anja = User::factory()->create(['name' => 'Anja']);

        $this->register($coen, 69700);
        $this->register($coen, 69900);
        $stand = $this->register($anja, 70000);

        Sanctum::actingAs($coen);
        $this->tank(6000)->assertCreated();

        // Anja haalt haar stand achteraf weg.
        Sanctum::actingAs($anja);
        $this->deleteJson("/api/odometer/{$stand->id}")->assertOk();

        // De afrekening van toen blijft staan zoals hij was.
        $delen = collect($this->overview()['fuel_ups'][0]['shares'])->keyBy('user.name');

        $this->assertSame(2000, $delen['Anja']['amount_cents']);
        $this->assertSame(0, (int) FuelLedger::balances()->sum());
    }

    public function test_het_overzicht_noemt_iedereen_ook_zonder_kilometers(): void
    {
        User::factory()->count(5)->create();

        Sanctum::actingAs(User::first());

        $overzicht = $this->overview();

        $this->assertCount(5, $overzicht['since_last_fuel_up']['per_user']);
        $this->assertCount(5, $overzicht['balances']);
    }

    public function test_het_bedrag_moet_kloppen(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/fuel', ['kilometers' => 70000])->assertStatus(422);
        $this->tank(0, 70000)->assertStatus(422);
        $this->tank(-100, 70000)->assertStatus(422);
        $this->postJson('/api/fuel', ['amount_cents' => 12.5, 'kilometers' => 70000])
            ->assertStatus(422);
        $this->tank(FuelUp::MAX_AMOUNT_CENTS + 1, 70000)->assertStatus(422);

        $this->tank(FuelUp::MAX_AMOUNT_CENTS, 70000)->assertCreated();
    }

    public function test_de_kilometerstand_is_verplicht_bij_het_tanken(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/fuel', ['amount_cents' => 5000])
            ->assertStatus(422)
            ->assertJsonValidationErrors('kilometers');

        $this->assertSame(0, FuelUp::count());
    }

    public function test_een_lagere_stand_bij_het_tanken_wordt_geweigerd(): void
    {
        $coen = User::factory()->create();
        $this->register($coen, 70000);

        Sanctum::actingAs($coen);

        $this->tank(6000, 69000)
            ->assertStatus(422)
            ->assertJsonValidationErrors('kilometers');

        // Er is niets aangemaakt: geen tankbeurt en geen stand.
        $this->assertSame(0, FuelUp::count());
        $this->assertSame(1, OdometerReading::count());
    }

    public function test_de_tankbeurten_komen_met_de_nieuwste_bovenaan(): void
    {
        $coen = User::factory()->create();

        Sanctum::actingAs($coen);

        $stand = 69700;

        foreach ([4000, 5000, 6000] as $bedrag) {
            $this->tank($bedrag, $stand += 100)->assertCreated();
        }

        $this->assertSame(
            [6000, 5000, 4000],
            collect($this->overview()['fuel_ups'])->pluck('amount_cents')->all(),
        );
    }
}
