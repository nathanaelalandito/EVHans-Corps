<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TariffMinimumValidationTest extends TestCase
{
    use RefreshDatabase;

    private function loginAsAdmin(): void
    {
        $admin = User::create([
            'id_user' => 'ADM0000000001',
            'email' => 'admin@test.ac.id',
            'password' => bcrypt('password'),
            'peran' => 'admin',
            'status_akun' => 'Aktif',
        ]);

        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($admin);
    }

    private function makeStation(): Location
    {
        return Location::create([
            'nama_lokasi' => 'Station Tarif',
            'alamat' => 'Jl. Tarif',
            'latitude' => -7.8,
            'longitude' => 110.36,
            'jam_buka' => '00:00',
            'jam_tutup' => '23:59',
            'status_loc' => 'Aktif',
        ]);
    }

    public function test_tariff_below_minimum_is_rejected(): void
    {
        $this->loginAsAdmin();
        $station = $this->makeStation();

        $this->postJson("/api/operations/stations/{$station->id_location}/tarifs", [
            'harga_per_kwh' => 999,
            'biaya_minimum' => 0,
            'biaya_parkir_flat' => 0,
            'mode' => 'immediate',
        ])->assertStatus(422)
            ->assertJsonValidationErrors('harga_per_kwh');
    }

    public function test_tariff_at_minimum_is_accepted(): void
    {
        $this->loginAsAdmin();
        $station = $this->makeStation();

        $this->postJson("/api/operations/stations/{$station->id_location}/tarifs", [
            'harga_per_kwh' => 1000,
            'biaya_minimum' => 0,
            'biaya_parkir_flat' => 0,
            'mode' => 'immediate',
        ])->assertCreated()
            ->assertJsonPath('data.harga_per_kwh', 1000);
    }

    public function test_valid_tariff_and_parking_flat_amounts_are_saved_exactly(): void
    {
        $this->loginAsAdmin();
        $station = $this->makeStation();

        $response = $this->postJson("/api/operations/stations/{$station->id_location}/tarifs", [
            'harga_per_kwh' => 2500,
            'biaya_minimum' => 0,
            'biaya_parkir_flat' => 5000,
            'mode' => 'immediate',
        ])->assertCreated()
            ->assertJsonPath('data.harga_per_kwh', 2500)
            ->assertJsonPath('data.biaya_parkir_flat', 5000);

        $this->assertDatabaseHas('tarif', [
            'id_tarif' => $response->json('data.id_tarif'),
            'harga_per_kwh' => 2500,
            'biaya_parkir_flat' => 5000,
        ]);
    }
}
