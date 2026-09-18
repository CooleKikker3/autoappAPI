<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\OdometerController;
use App\Models\OdometerReading;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OdometerTest extends TestCase
{
    use RefreshDatabase;

    public function test_de_kilometerstand_vereist_een_api_token(): void
    {
        $this->getJson('/api/odometer')->assertUnauthorized();
        $this->postJson('/api/odometer', ['kilometers' => 70000])->assertUnauthorized();
    }

    public function test_je_kunt_een_stand_doorgeven(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user);

        $this->postJson('/api/odometer', ['kilometers' => 69700])
            ->assertCreated()
            ->assertJsonPath('kilometers', 69700)
            ->assertJsonPath('user.name', $user->name);

        $this->assertDatabaseHas('odometer_readings', [
            'user_id' => $user->id,
            'kilometers' => 69700,
        ]);
    }

    public function test_de_geschiedenis_komt_terug_met_de_nieuwste_bovenaan(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user);

        foreach ([69700, 69950, 70310] as $stand) {
            $this->postJson('/api/odometer', ['kilometers' => $stand])->assertCreated();
        }

        $response = $this->getJson('/api/odometer')->assertOk();

        $this->assertSame(
            [70310, 69950, 69700],
            collect($response->json())->pluck('kilometers')->all(),
        );
    }

    public function test_iedereen_ziet_de_standen_van_iedereen(): void
    {
        // Het gaat om één auto, dus één teller.
        $anja = User::factory()->create(['name' => 'Anja']);
        OdometerReading::factory()->for($anja)->create(['kilometers' => 71000]);

        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/odometer')
            ->assertOk()
            ->assertJsonPath('0.kilometers', 71000)
            ->assertJsonPath('0.user.name', 'Anja');
    }

    public function test_een_lagere_stand_wordt_geweigerd(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user);

        $this->postJson('/api/odometer', ['kilometers' => 70000])->assertCreated();

        $this->postJson('/api/odometer', ['kilometers' => 69000])
            ->assertStatus(422)
            ->assertJsonValidationErrors('kilometers');

        // De foutmelding noemt de vorige stand, met puntjes tussen de duizendtallen.
        $this->assertStringContainsString(
            '70.000 km',
            $this->postJson('/api/odometer', ['kilometers' => 69000])->json('message'),
        );

        $this->assertSame(1, OdometerReading::count());
    }

    public function test_dezelfde_stand_mag_wel(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user);

        $this->postJson('/api/odometer', ['kilometers' => 70000])->assertCreated();

        // Er is niet gereden; dat is geen vergissing.
        $this->postJson('/api/odometer', ['kilometers' => 70000])->assertCreated();

        $this->assertSame(2, OdometerReading::count());
    }

    public function test_zes_cijfers_passen_en_zeven_niet(): void
    {
        Sanctum::actingAs(User::factory()->create());

        // De teller gaat binnenkort over de 99.999 heen.
        $this->postJson('/api/odometer', ['kilometers' => 100000])->assertCreated();
        $this->postJson('/api/odometer', ['kilometers' => 999999])->assertCreated();

        $this->postJson('/api/odometer', ['kilometers' => 1000000])
            ->assertStatus(422)
            ->assertJsonValidationErrors('kilometers');
    }

    public function test_de_stand_moet_een_getal_zijn(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/odometer', [])->assertStatus(422);
        $this->postJson('/api/odometer', ['kilometers' => 'veel'])->assertStatus(422);
        $this->postJson('/api/odometer', ['kilometers' => -1])->assertStatus(422);
        $this->postJson('/api/odometer', ['kilometers' => 70000.5])->assertStatus(422);
    }

    public function test_je_kunt_je_eigen_vergissing_weghalen(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user);

        $this->postJson('/api/odometer', ['kilometers' => 70000])->assertCreated();
        $fout = $this->postJson('/api/odometer', ['kilometers' => 700000])->assertCreated()->json();

        // Zolang die er staat, komt de kloppende stand er niet meer in.
        $this->postJson('/api/odometer', ['kilometers' => 70100])->assertStatus(422);

        $this->deleteJson("/api/odometer/{$fout['id']}")->assertOk();

        $this->postJson('/api/odometer', ['kilometers' => 70100])->assertCreated();
    }

    public function test_je_blijft_van_de_stand_van_iemand_anders_af(): void
    {
        $reading = OdometerReading::factory()->for(User::factory())->create();

        Sanctum::actingAs(User::factory()->create());

        $this->deleteJson("/api/odometer/{$reading->id}")->assertStatus(403);

        $this->assertDatabaseHas('odometer_readings', ['id' => $reading->id]);
    }

    public function test_de_lijst_is_standaard_niet_eindeloos(): void
    {
        $user = User::factory()->create();
        OdometerReading::factory()->for($user)->count(25)->create();

        Sanctum::actingAs($user);

        $this->getJson('/api/odometer')
            ->assertOk()
            ->assertJsonCount(OdometerController::DEFAULT_LIMIT);

        $this->getJson('/api/odometer?limit=25')->assertOk()->assertJsonCount(25);
    }
}
