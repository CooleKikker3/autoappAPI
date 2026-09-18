<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiTokenTest extends TestCase
{
    use RefreshDatabase;

    public function test_een_geldige_user_token_levert_een_api_token_op(): void
    {
        $user = User::factory()->create(['user_token' => 'K7M2P']);

        $response = $this->postJson('/api/token', ['user_token' => 'K7M2P']);

        $response->assertOk()
            ->assertJsonStructure(['api_token', 'token_type', 'user' => ['id', 'name']])
            ->assertJsonPath('user.id', $user->id);

        $this->assertCount(1, $user->fresh()->tokens);
    }

    public function test_een_onbekende_user_token_wordt_geweigerd(): void
    {
        $this->postJson('/api/token', ['user_token' => 'XXXXX'])
            ->assertStatus(401)
            ->assertJsonPath('message', 'Onbekende user_token.');
    }

    public function test_een_ingetypte_code_mag_kleine_letters_en_spaties_bevatten(): void
    {
        User::factory()->create(['user_token' => 'K7M2P']);

        $this->postJson('/api/token', ['user_token' => ' k7m2p '])->assertOk();
    }

    public function test_user_token_is_verplicht(): void
    {
        $this->postJson('/api/token', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('user_token');
    }

    public function test_opnieuw_inwisselen_vervangt_het_token_van_hetzelfde_apparaat(): void
    {
        $user = User::factory()->create(['user_token' => 'K7M2P']);

        $eerste = $this->postJson('/api/token', ['user_token' => 'K7M2P'])->json('api_token');
        $tweede = $this->postJson('/api/token', ['user_token' => 'K7M2P'])->json('api_token');

        $this->assertNotSame($eerste, $tweede);
        $this->assertCount(1, $user->fresh()->tokens);

        $this->withHeader('X-API-TOKEN', $eerste)->getJson('/api/me')->assertStatus(401);
        $this->withHeader('X-API-TOKEN', $tweede)->getJson('/api/me')->assertOk();
    }

    public function test_beschermde_route_werkt_met_de_x_api_token_header(): void
    {
        $user = User::factory()->create(['user_token' => 'K7M2P']);
        $token = $this->postJson('/api/token', ['user_token' => 'K7M2P'])->json('api_token');

        $this->withHeader('X-API-TOKEN', $token)
            ->getJson('/api/me')
            ->assertOk()
            ->assertJson(['id' => $user->id, 'name' => $user->name]);
    }

    public function test_beschermde_route_werkt_met_de_authorization_header(): void
    {
        User::factory()->create(['user_token' => 'K7M2P']);
        $token = $this->postJson('/api/token', ['user_token' => 'K7M2P'])->json('api_token');

        $this->withToken($token)->getJson('/api/ping')->assertOk()->assertJson(['pong' => true]);
    }

    public function test_beschermde_route_weigert_een_verzoek_zonder_api_token(): void
    {
        $this->getJson('/api/me')->assertStatus(401);
        $this->withHeader('X-API-TOKEN', 'onzin')->getJson('/api/me')->assertStatus(401);
    }

    public function test_een_api_token_kan_worden_ingetrokken(): void
    {
        User::factory()->create(['user_token' => 'K7M2P']);
        $token = $this->postJson('/api/token', ['user_token' => 'K7M2P'])->json('api_token');

        $this->withHeader('X-API-TOKEN', $token)->deleteJson('/api/token')->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 0);

        // De guard onthoudt de gebruiker binnen dezelfde test; vergeten zodat
        // het volgende verzoek het token echt opnieuw controleert.
        $this->app->make('auth')->forgetGuards();

        $this->withHeader('X-API-TOKEN', $token)->getJson('/api/me')->assertStatus(401);
    }
}
