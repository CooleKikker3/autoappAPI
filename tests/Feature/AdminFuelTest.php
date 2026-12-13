<?php

namespace Tests\Feature;

use App\Models\FuelUp;
use App\Models\OdometerReading;
use App\Models\User;
use App\Support\FuelLedger;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminFuelTest extends TestCase
{
    use RefreshDatabase;

    protected User $coen;

    protected User $anja;

    protected User $thijs;

    protected User $joost;

    protected function setUp(): void
    {
        parent::setUp();

        $this->coen = User::factory()->create(['name' => 'Coen', 'is_admin' => true]);
        $this->anja = User::factory()->create(['name' => 'Anja']);
        $this->thijs = User::factory()->create(['name' => 'Thijs']);
        $this->joost = User::factory()->create(['name' => 'Joost']);
    }

    protected function stand(User $user, int $kilometers, string $op): OdometerReading
    {
        return OdometerReading::factory()->for($user)->create([
            'kilometers' => $kilometers,
            'created_at' => Carbon::parse($op),
        ]);
    }

    /**
     * Een gewone tankbeurt via de app, op een moment dat we zelf kiezen.
     */
    protected function tankOp(User $user, int $cents, int $kilometers, string $op): FuelUp
    {
        Carbon::setTestNow($op);
        Sanctum::actingAs($user);

        $id = $this->postJson('/api/fuel', [
            'amount_cents' => $cents,
            'kilometers' => $kilometers,
        ])->assertCreated()->json('id');

        Carbon::setTestNow();

        return FuelUp::findOrFail($id);
    }

    protected function voerIn(User $voor, int $cents, int $kilometers, ?string $op = null): TestResponse
    {
        Sanctum::actingAs($this->coen);

        return $this->postJson('/api/admin/fuel', array_filter([
            'user_id' => $voor->id,
            'amount_cents' => $cents,
            'kilometers' => $kilometers,
            'recorded_at' => $op,
        ]));
    }

    /**
     * @return array<int, int> gebruiker-id => centen
     */
    protected function verdeling(FuelUp $fuelUp): array
    {
        return $fuelUp->fresh()->shares->pluck('amount_cents', 'user_id')->all();
    }

    public function test_alleen_een_beheerder_mag_een_tankbeurt_voor_een_ander_invoeren(): void
    {
        Sanctum::actingAs($this->anja);

        $this->postJson('/api/admin/fuel', [
            'user_id' => $this->thijs->id,
            'amount_cents' => 5000,
            'kilometers' => 60000,
        ])->assertForbidden();

        $this->assertDatabaseCount('fuel_ups', 0);
        $this->assertDatabaseCount('odometer_readings', 0);
    }

    public function test_de_tankbeurt_en_de_stand_komen_op_naam_van_de_ander(): void
    {
        $this->stand($this->anja, 60000, '2026-11-01 09:00');
        $this->stand($this->thijs, 60200, '2026-11-02 09:00');

        $this->voerIn($this->thijs, 4000, 60300, '2026-11-03 12:00')
            ->assertCreated()
            ->assertJsonPath('user.name', 'Thijs')
            ->assertJsonPath('amount_cents', 4000)
            ->assertJsonPath('kilometers', 300)
            ->assertJsonPath('at', '2026-11-03T12:00:00+01:00');

        $this->assertDatabaseHas('odometer_readings', [
            'user_id' => $this->thijs->id,
            'kilometers' => 60300,
            'created_at' => '2026-11-03 12:00:00',
        ]);

        // Thijs reed 200 (tot 60200) en 100 (tot 60300) = 300 km, alles van hem.
        $fuelUp = FuelUp::firstOrFail();
        $this->assertSame([$this->thijs->id => 4000], $this->verdeling($fuelUp));
    }

    /**
     * Het scenario waar het om gaat: Thijs tankte vorige week maar gaf het
     * niet door, en daarna heeft Joost gewoon via de app getankt.
     */
    public function test_een_tankbeurt_ertussen_verdeelt_de_volgende_opnieuw(): void
    {
        $this->stand($this->anja, 60000, '2026-11-01 09:00');
        $this->stand($this->thijs, 60100, '2026-11-02 09:00');   // Thijs: 100
        $this->stand($this->anja, 60300, '2026-11-05 09:00');    // Anja: 200
        $joostTankt = $this->tankOp($this->joost, 6000, 60400, '2026-11-08 09:00'); // Joost: 100

        // Voor de correctie gaat de tankbeurt van Joost over alle 400 km.
        $this->assertSame(400, $joostTankt->kilometers);

        // Thijs tankte op 3 november, bij 60150.
        $this->voerIn($this->thijs, 2000, 60150, '2026-11-03 18:00')
            ->assertCreated()
            ->assertJsonPath('kilometers', 150);

        // Zijn tankbeurt gaat over 60000 → 60150, helemaal van hem.
        $thijsTankt = FuelUp::where('user_id', $this->thijs->id)->firstOrFail();
        $this->assertSame([$this->thijs->id => 2000], $this->verdeling($thijsTankt));

        // Die van Joost nu alleen over 60150 → 60400: Anja 150, Joost 100.
        $joostTankt->refresh();
        $this->assertSame(250, $joostTankt->kilometers);
        $this->assertSame(6000, $joostTankt->amount_cents);
        $this->assertSame([
            $this->anja->id => 3600,
            $this->joost->id => 2400,
        ], $this->verdeling($joostTankt));

        // En de familie staat bij elkaar nog steeds op nul.
        $this->assertSame(0, FuelLedger::balances()->sum());
    }

    public function test_tankbeurten_verderop_blijven_staan(): void
    {
        $this->stand($this->anja, 60000, '2026-11-01 09:00');
        $tweede = $this->tankOp($this->anja, 5000, 60200, '2026-11-05 09:00');
        $this->stand($this->joost, 60300, '2026-11-06 09:00');
        $derde = $this->tankOp($this->joost, 3000, 60400, '2026-11-08 09:00');

        $voor = $this->verdeling($derde);

        $this->voerIn($this->thijs, 2000, 60100, '2026-11-03 09:00')->assertCreated();

        // De tweede wordt opnieuw verdeeld (alleen 60100 → 60200 van Anja),
        // de derde ligt erachter en verandert niet.
        $this->assertSame(100, $tweede->fresh()->kilometers);
        $this->assertSame($voor, $this->verdeling($derde));
    }

    public function test_de_kilometers_sinds_de_laatste_tankbeurt_kloppen_daarna(): void
    {
        $this->stand($this->anja, 60000, '2026-11-01 09:00');
        $this->stand($this->joost, 60200, '2026-11-05 09:00');

        // Een tankbeurt van vorige week, terwijl Joost daarna nog heeft gereden.
        $this->voerIn($this->thijs, 2000, 60100, '2026-11-03 09:00')->assertCreated();

        // Sinds die tankbeurt reed alleen Joost: 60100 → 60200. Op volgnummer
        // zou de stand van Thijs (hoger nummer) hier ten onrechte meetellen.
        $this->assertSame([$this->joost->id => 100], FuelLedger::kilometersSinceLastFuelUp()->all());
    }

    public function test_zonder_moment_is_het_een_tankbeurt_van_nu(): void
    {
        $this->stand($this->anja, 60000, '2026-11-01 09:00');

        $this->voerIn($this->thijs, 3000, 60250)->assertCreated();

        $fuelUp = FuelUp::firstOrFail();
        $this->assertTrue($fuelUp->created_at->isToday());
        $this->assertSame([$this->thijs->id => 3000], $this->verdeling($fuelUp));
    }

    public function test_een_stand_die_niet_past_wordt_geweigerd_en_er_komt_niets_bij(): void
    {
        $this->stand($this->anja, 60000, '2026-11-01 09:00');
        $this->stand($this->joost, 60200, '2026-11-05 09:00');

        $this->voerIn($this->thijs, 2000, 60300, '2026-11-03 09:00')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('kilometers');

        $this->assertDatabaseCount('fuel_ups', 0);
        $this->assertDatabaseCount('odometer_readings', 2);
    }

    public function test_een_tankbeurt_omzetten_verandert_alleen_wie_betaalde(): void
    {
        $this->stand($this->anja, 60000, '2026-11-01 09:00');
        $this->stand($this->thijs, 60100, '2026-11-02 09:00');
        $fuelUp = $this->tankOp($this->joost, 5000, 60200, '2026-11-03 09:00');

        $verdeling = $this->verdeling($fuelUp);
        Sanctum::actingAs($this->coen);

        $this->patchJson("/api/admin/fuel/{$fuelUp->id}", ['user_id' => $this->thijs->id])
            ->assertOk()
            ->assertJsonPath('user.name', 'Thijs');

        // De verdeling en de stand blijven zoals ze waren.
        $this->assertSame($verdeling, $this->verdeling($fuelUp));
        $this->assertDatabaseHas('odometer_readings', [
            'kilometers' => 60200,
            'user_id' => $this->joost->id,
        ]);

        // Het voorgeschoten bedrag schuift van Joost naar Thijs.
        $saldo = FuelLedger::balances();
        $this->assertSame(5000 - 2500, $saldo[$this->thijs->id]);
        $this->assertSame(-2500, $saldo[$this->joost->id]);
        $this->assertSame(0, $saldo->sum());
    }

    public function test_omzetten_zonder_gereden_kilometers_neemt_het_deel_mee(): void
    {
        $this->stand($this->anja, 60000, '2026-11-01 09:00');
        $fuelUp = $this->tankOp($this->joost, 3000, 60000, '2026-11-03 09:00');

        Sanctum::actingAs($this->coen);
        $this->patchJson("/api/admin/fuel/{$fuelUp->id}", ['user_id' => $this->thijs->id])->assertOk();

        $this->assertSame([$this->thijs->id => 3000], $this->verdeling($fuelUp));
        $this->assertSame(0, FuelLedger::balances()[$this->joost->id]);
        $this->assertSame(0, FuelLedger::balances()[$this->thijs->id]);
    }

    public function test_alleen_een_beheerder_mag_een_tankbeurt_omzetten(): void
    {
        $this->stand($this->anja, 60000, '2026-11-01 09:00');
        $fuelUp = $this->tankOp($this->joost, 3000, 60100, '2026-11-03 09:00');

        Sanctum::actingAs($this->joost);
        $this->patchJson("/api/admin/fuel/{$fuelUp->id}", ['user_id' => $this->thijs->id])
            ->assertForbidden();

        $this->assertSame($this->joost->id, $fuelUp->fresh()->user_id);
    }

    public function test_een_tankbeurt_uit_de_toekomst_wordt_geweigerd(): void
    {
        $this->voerIn($this->thijs, 2000, 60000, now()->addDay()->format('Y-m-d H:i'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('recorded_at');
    }
}
