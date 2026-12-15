<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\StationOperator;
use App\Models\Tarif;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TariffParkingMaximumValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(User::create([
            'id_user' => 'ADM0000000001',
            'email' => 'admin-parking-cap@test.ac.id',
            'password' => bcrypt('password'),
            'peran' => 'admin',
            'status_akun' => 'Aktif',
        ]));
    }

    public function test_parkir_flat_of_rp100000_is_accepted_at_the_configured_maximum(): void
    {
        $station = $this->station();

        $this->postJson("/api/operations/stations/{$station->id_location}/tarifs", $this->payload(100000))
            ->assertCreated()
            ->assertJsonPath('data.harga_per_kwh', 2500)
            ->assertJsonPath('data.biaya_parkir_flat', 100000);
    }

    public function test_parkir_flat_one_rupiah_above_maximum_is_rejected(): void
    {
        $station = $this->station();

        $this->postJson("/api/operations/stations/{$station->id_location}/tarifs", $this->payload(100001))
            ->assertUnprocessable()
            ->assertJsonPath('errors.biaya_parkir_flat.0', 'Parkir flat maksimal Rp100.000 per sesi.');
    }

    public function test_parkir_flat_of_rp5000000_is_rejected_independently(): void
    {
        $station = $this->station();

        $this->postJson("/api/operations/stations/{$station->id_location}/tarifs", $this->payload(5000000))
            ->assertUnprocessable()
            ->assertJsonPath('errors.biaya_parkir_flat.0', 'Parkir flat maksimal Rp100.000 per sesi.');
    }

    public function test_operator_tariff_endpoint_also_rejects_parkir_flat_above_maximum(): void
    {
        $station = $this->station();
        $operator = User::create([
            'id_user' => 'OPS0000000001',
            'email' => 'operator-parking-cap@test.ac.id',
            'password' => bcrypt('password'),
            'peran' => 'operator',
            'status_akun' => 'Aktif',
        ]);
        StationOperator::create([
            'id_user' => $operator->id_user,
            'id_location' => $station->id_location,
        ]);
        Sanctum::actingAs($operator);

        $this->postJson('/api/operator/tarif', $this->payload(5000000))
            ->assertUnprocessable()
            ->assertJsonPath('errors.biaya_parkir_flat.0', 'Parkir flat maksimal Rp100.000 per sesi.');
    }

    public function test_admin_cannot_reschedule_tariff_with_parkir_flat_above_maximum(): void
    {
        $station = $this->station();
        $tariff = $this->scheduledTariff($station);

        $this->putJson("/api/operations/tarifs/{$tariff->id_tarif}", [
            'harga_per_kwh' => 2500,
            'biaya_minimum' => 0,
            'biaya_parkir_flat' => 5000000,
            'effective_at' => now()->addDays(2)->toDateTimeString(),
        ])->assertUnprocessable()
            ->assertJsonPath('errors.biaya_parkir_flat.0', 'Parkir flat maksimal Rp100.000 per sesi.');
    }

    public function test_operator_cannot_reschedule_tariff_with_parkir_flat_above_maximum(): void
    {
        $station = $this->station();
        $tariff = $this->scheduledTariff($station);
        $operator = User::create([
            'id_user' => 'OPS0000000002',
            'email' => 'operator-reschedule-cap@test.ac.id',
            'password' => bcrypt('password'),
            'peran' => 'operator',
            'status_akun' => 'Aktif',
        ]);
        StationOperator::create([
            'id_user' => $operator->id_user,
            'id_location' => $station->id_location,
        ]);
        Sanctum::actingAs($operator);

        $this->putJson("/api/operator/tarif/{$tariff->id_tarif}", [
            'harga_per_kwh' => 2500,
            'biaya_minimum' => 0,
            'biaya_parkir_flat' => 5000000,
            'effective_at' => now()->addDays(2)->toDateTimeString(),
        ])->assertUnprocessable()
            ->assertJsonPath('errors.biaya_parkir_flat.0', 'Parkir flat maksimal Rp100.000 per sesi.');
    }

    private function station(): Location
    {
        return Location::create([
            'nama_lokasi' => 'Station Tarif Uji',
            'alamat' => 'Jl. Pengujian',
            'latitude' => -7.8,
            'longitude' => 110.36,
            'jam_buka' => '00:00',
            'jam_tutup' => '23:59',
            'status_loc' => 'Aktif',
        ]);
    }

    private function payload(int $parkingFee): array
    {
        return [
            'harga_per_kwh' => 2500,
            'biaya_minimum' => 0,
            'biaya_parkir_flat' => $parkingFee,
            'mode' => 'immediate',
        ];
    }

    private function scheduledTariff(Location $station): Tarif
    {
        return Tarif::create([
            'id_location' => $station->id_location,
            'harga_per_kwh' => 2500,
            'biaya_minimum' => 0,
            'biaya_parkir_flat' => 5000,
            'periode_mulai' => now()->addDay(),
            'periode_berakhir' => now()->addYears(10),
        ]);
    }
}
