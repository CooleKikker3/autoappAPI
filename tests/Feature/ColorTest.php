<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ColorTest extends TestCase
{
    use RefreshDatabase;

    public function test_het_palet_laat_zien_welke_kleuren_bezet_zijn(): void
    {
        $rood = User::COLORS[0]['hex'];
        $blauw = User::COLORS[5]['hex'];

        User::factory()->create(['color' => $rood]);
        $ik = User::factory()->create(['color' => $blauw]);

        Sanctum::actingAs($ik);

        $response = $this->getJson('/api/colors')->assertOk();

        $this->assertCount(count(User::COLORS), $response->json());

        // De kleur van iemand anders is bezet, die van jezelf niet: die mag je houden.
        $palet = collect($response->json())->keyBy('hex');
        $this->assertTrue($palet[$rood]['taken']);
        $this->assertFalse($palet[$blauw]['taken']);
        $this->assertFalse($palet[User::COLORS[3]['hex']]['taken']);
    }

    public function test_een_gebruiker_zonder_kleur_krijgt_null_terug(): void
    {
        Sanctum::actingAs(User::factory()->create(['color' => null]));

        $this->getJson('/api/me')->assertOk()->assertJsonPath('color', null);
    }

    public function test_je_kunt_een_kleur_kiezen(): void
    {
        $user = User::factory()->create(['color' => null]);
        $groen = User::COLORS[3]['hex'];

        Sanctum::actingAs($user);

        $this->putJson('/api/me/color', ['color' => $groen])
            ->assertOk()
            ->assertJsonPath('color', $groen);

        $this->assertSame($groen, $user->fresh()->color);
    }

    public function test_een_kleur_van_iemand_anders_wordt_geweigerd(): void
    {
        $groen = User::COLORS[3]['hex'];
        User::factory()->create(['color' => $groen]);
        $ik = User::factory()->create(['color' => null]);

        Sanctum::actingAs($ik);

        $this->putJson('/api/me/color', ['color' => $groen])
            ->assertStatus(422)
            ->assertJsonValidationErrors('color');

        $this->assertNull($ik->fresh()->color);
    }

    public function test_je_eigen_kleur_opnieuw_kiezen_mag(): void
    {
        $paars = User::COLORS[6]['hex'];
        $user = User::factory()->create(['color' => $paars]);

        Sanctum::actingAs($user);

        $this->putJson('/api/me/color', ['color' => $paars])
            ->assertOk()
            ->assertJsonPath('color', $paars);
    }

    public function test_een_kleur_buiten_het_palet_wordt_geweigerd(): void
    {
        Sanctum::actingAs(User::factory()->create(['color' => null]));

        $this->putJson('/api/me/color', ['color' => '#123456'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('color');

        $this->putJson('/api/me/color', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('color');
    }

    public function test_kleuren_vereisen_een_api_token(): void
    {
        $this->getJson('/api/colors')->assertStatus(401);
        $this->putJson('/api/me/color', ['color' => User::COLORS[0]['hex']])->assertStatus(401);
    }

    public function test_de_kleur_van_de_gebruiker_staat_bij_een_reservering(): void
    {
        $oranje = User::COLORS[1]['hex'];
        $user = User::factory()->create(['color' => $oranje]);

        Sanctum::actingAs($user);

        $this->postJson('/api/reservations', [
            'starts_at' => '2026-09-12T09:00:00+02:00',
            'ends_at' => '2026-09-12T17:00:00+02:00',
            'urgency' => 0,
            'all_day' => false,
        ])
            ->assertCreated()
            ->assertJsonPath('user.color', $oranje);
    }
}
