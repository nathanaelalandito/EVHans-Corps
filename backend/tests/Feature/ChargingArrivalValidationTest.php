<?php

namespace Tests\Feature;

use App\Models\Charger;
use App\Models\Dompet;
use App\Models\Location;
use App\Models\Port;
use App\Models\Tarif;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChargingArrivalValidationTest extends TestCase
{
    use RefreshDatabase;

    private function chargingFixture(): array
    {
        $driver = User::create([
            'id_user' => 'DRV0000000091',
            'email' => 'arrival-driver@test.ac.id',
            'password' => bcrypt('password'),
            'peran' => 'driver',
            'status_akun' => 'Aktif',
        ]);
        $vehicle = Vehicle::create([
            'id_user' => $driver->id_user,
            'merek' => 'Test',
            'model' => 'EV',
            'nomor_polisi' => 'B1234EV',
            'tipe_konektor' => 'ccs2',
            'kapasitas_baterai_kwh' => 50,
        ]);
        $location = Location::create([
            'nama_lokasi' => 'Arrival Station',
            'alamat' => 'Jl. Test',
            'latitude' => -7.8,
            'longitude' => 110.36,
            'jam_buka' => '00:00',
            'jam_tutup' => '23:59',
            'status_loc' => 'Aktif',
        ]);
        $charger = Charger::create([
            'id_location' => $location->id_location,
            'kode_perangkat' => 'ARRIVAL-CHG',
            'merek_model' => 'Test',
            'kap_tot_kw' => 50,
            'status_mesin' => 'Active',
        ]);
        $port = Port::create([
            'id_charger' => $charger->id_charger,
            'nomor_port' => 'Port 1',
            'tipe_konektor' => 'ccs2',
            'tipe_charging' => 'DC',
            'daya_maks_kw' => 50,
            'status_port' => 'Available',
        ]);
        Tarif::create([
            'id_location' => $location->id_location,
            'harga_per_kwh' => 2500,
            'biaya_minimum' => 0,
            'biaya_parkir_flat' => 2000,
            'periode_mulai' => now()->subDay(),
            'periode_berakhir' => now()->addYear(),
        ]);

        Sanctum::actingAs($driver);

        return [$location, $vehicle, $port];
    }

    private function preparePayload(Location $location, Vehicle $vehicle, Port $port): array
    {
        return [
            'id_port' => $port->id_port,
            'id_vehicle' => $vehicle->id_vehicle,
            'latitude' => (float) $location->latitude,
            'longitude' => (float) $location->longitude,
            'location_accuracy_m' => 25,
            'location_timestamp' => (int) now()->valueOf(),
        ];
    }

    public function test_charging_settings_exposes_the_authoritative_backend_radius(): void
    {
        config([
            'charging.require_arrival' => true,
            'charging.arrival_radius_m' => 1250,
        ]);
        $this->chargingFixture();

        $this->getJson('/api/charging-settings')
            ->assertOk()
            ->assertJsonPath('data.arrival_radius_m', 1250)
            ->assertJsonPath('data.require_arrival', true);
    }

    public function test_prepare_requires_fresh_accurate_location_inside_the_configured_radius(): void
    {
        config([
            'charging.require_arrival' => true,
            'charging.arrival_radius_m' => 1000,
            'charging.arrival_max_accuracy_m' => 150,
            'charging.arrival_location_max_age_seconds' => 30,
        ]);
        [$location, $vehicle, $port] = $this->chargingFixture();
        $payload = $this->preparePayload($location, $vehicle, $port);

        $this->postJson('/api/charging-sessions/prepare', $payload)->assertOk();

        $this->postJson('/api/charging-sessions/prepare', [
            ...$payload,
            'location_accuracy_m' => 151,
        ])->assertUnprocessable();

        $this->postJson('/api/charging-sessions/prepare', [
            ...$payload,
            'location_timestamp' => (int) now()->subSeconds(31)->valueOf(),
        ])->assertUnprocessable()->assertJsonPath('kode', 'lokasi_kedaluwarsa');

        $this->postJson('/api/charging-sessions/prepare', [
            ...$payload,
            'latitude' => -7.82,
        ])->assertUnprocessable()->assertJsonPath('kode', 'belum_sampai');
    }

    public function test_prepare_and_start_allow_missing_location_when_arrival_is_required(): void
    {
        config(['charging.require_arrival' => true]);
        [$location, $vehicle, $port] = $this->chargingFixture();
        $payload = $this->preparePayload($location, $vehicle, $port);
        unset($payload['latitude'], $payload['longitude'], $payload['location_accuracy_m'], $payload['location_timestamp']);

        $this->postJson('/api/charging-sessions/prepare', $payload)->assertOk();

        Dompet::create([
            'id_user' => $vehicle->id_user,
            'saldo' => 100000,
            'saldo_hold' => 0,
            'pin_transaksi' => Hash::make('123456'),
            'status_dompet' => 'Aktif',
        ]);

        $this->postJson('/api/charging-sessions/start', [
            'id_port' => $port->id_port,
            'id_vehicle' => $vehicle->id_vehicle,
            'soc_awal' => 50,
            'target_kwh' => 10,
            'pin' => '123456',
        ])
            ->assertCreated()
            ->assertJsonPath('message', 'Sesi charging dimulai. Saldo estimasi berhasil di-hold.');
    }

    public function test_arrival_metadata_is_not_required_when_admin_disables_arrival_check(): void
    {
        config(['charging.require_arrival' => false]);
        [$location, $vehicle, $port] = $this->chargingFixture();
        $payload = $this->preparePayload($location, $vehicle, $port);
        unset($payload['latitude'], $payload['longitude'], $payload['location_accuracy_m'], $payload['location_timestamp']);

        $this->postJson('/api/charging-sessions/prepare', $payload)->assertOk();
    }

    public function test_backend_rejects_direct_session_start_when_station_is_in_maintenance(): void
    {
        config(['charging.require_arrival' => true]);
        [$location, $vehicle, $port] = $this->chargingFixture();
        $location->update(['status_loc' => 'Maintenance']);

        $payload = [
            ...$this->preparePayload($location, $vehicle, $port),
            'soc_awal' => 50,
            'target_kwh' => 10,
            'pin' => '123456',
        ];

        $this->postJson('/api/charging-sessions/start', $payload)
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Station sedang tidak beroperasi.');
    }
}
