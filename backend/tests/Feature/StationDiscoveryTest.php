<?php

namespace Tests\Feature;

use App\Models\Charger;
use App\Models\Location;
use App\Models\Port;
use App\Models\StationOperator;
use App\Models\Tarif;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StationDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    private function makeDriver(string $id = 'DRV0000000001'): User
    {
        return User::create([
            'id_user' => $id,
            'email' => strtolower($id).'@test.ac.id',
            'password' => bcrypt('password'),
            'peran' => 'driver',
            'status_akun' => 'Aktif',
        ]);
    }

    private function makeOperator(string $id, int $locationId): User
    {
        $operator = User::create([
            'id_user' => $id,
            'email' => strtolower($id).'@test.ac.id',
            'password' => bcrypt('password'),
            'peran' => 'operator',
            'status_akun' => 'Aktif',
        ]);

        StationOperator::create([
            'id_user' => $operator->id_user,
            'id_location' => $locationId,
        ]);

        return $operator;
    }

    private function makeStation(string $name, string $status = 'Aktif'): Location
    {
        return Location::create([
            'nama_lokasi' => $name,
            'alamat' => "Jl. {$name}",
            'latitude' => -7.8,
            'longitude' => 110.36,
            'jam_buka' => '00:00',
            'jam_tutup' => '23:59',
            'status_loc' => $status,
        ]);
    }

    private function makeCharger(Location $location, string $code, int $capacity = 100): Charger
    {
        return Charger::create([
            'id_location' => $location->id_location,
            'kode_perangkat' => $code,
            'merek_model' => 'Test',
            'kap_tot_kw' => $capacity,
            'status_mesin' => 'Active',
        ]);
    }

    private function makePort(
        Charger $charger,
        string $number,
        string $connector,
        float $power,
        string $status = 'Available',
    ): Port {
        return Port::create([
            'id_charger' => $charger->id_charger,
            'nomor_port' => $number,
            'tipe_konektor' => $connector,
            'tipe_charging' => $power > 25 ? 'DC' : 'AC',
            'daya_maks_kw' => $power,
            'status_port' => $status,
        ]);
    }

    private function makeTarif(Location $location, int $pricePerKwh, int $parking = 2000): Tarif
    {
        return Tarif::create([
            'id_location' => $location->id_location,
            'harga_per_kwh' => $pricePerKwh,
            'biaya_minimum' => 0,
            'biaya_parkir_flat' => $parking,
            'periode_mulai' => now()->subDay(),
            'periode_berakhir' => now()->addYear(),
        ]);
    }

    /** @return array{0: Location, 1: Charger, 2: Port} */
    private function seedStation(string $name, string $connector, float $power, int $tariff, string $status = 'Aktif'): array
    {
        $location = $this->makeStation($name, $status);
        $charger = $this->makeCharger($location, 'CHG-'.strtoupper(substr($name, 0, 5)), (int) $power);
        $port = $this->makePort($charger, 'Port A', $connector, $power);
        $this->makeTarif($location, $tariff);

        return [$location, $charger, $port];
    }

    public function test_driver_station_list_includes_availability_power_and_tariff(): void
    {
        [$location] = $this->seedStation('Alpha Charge', 'ccs2', 100, 2500);
        Sanctum::actingAs($this->makeDriver());

        $this->getJson('/api/stations')
            ->assertOk()
            ->assertJsonFragment([
                'id_location' => $location->id_location,
                'nama_lokasi' => 'Alpha Charge',
                'status' => 'Aktif',
                'can_start' => true,
                'port_tersedia' => 1,
                'jumlah_port' => 1,
                'daya_kw_max' => 100,
                'tarif_per_kwh' => 2500,
                'biaya_parkir_flat' => 2000,
            ])
            ->assertJsonPath('data.0.tipe_konektor', ['CCS2']);
    }

    public function test_driver_sees_inactive_station_but_cannot_use_it(): void
    {
        $this->seedStation('Alpha Charge', 'ccs2', 100, 2500);
        $this->seedStation('Station Nonaktif', 'ccs2', 100, 2500, 'Nonaktif');
        Sanctum::actingAs($this->makeDriver());

        $this->getJson('/api/stations')
            ->assertOk()
            ->assertJsonFragment(['nama_lokasi' => 'Alpha Charge'])
            ->assertJsonFragment([
                'nama_lokasi' => 'Station Nonaktif',
                'status' => 'Nonaktif',
                'can_start' => false,
                'port_tersedia' => 0,
            ]);
    }

    public function test_driver_sees_maintenance_station_but_it_has_no_available_ports_for_new_sessions(): void
    {
        [$location] = $this->seedStation('Station Maintenance', 'ccs2', 100, 2500, 'Maintenance');
        Sanctum::actingAs($this->makeDriver());

        $this->getJson('/api/stations')
            ->assertOk()
            ->assertJsonFragment([
                'nama_lokasi' => 'Station Maintenance',
                'status' => 'Dalam Perawatan',
                'can_start' => false,
                'port_tersedia' => 0,
                'jumlah_port' => 1,
            ]);

        $this->getJson("/api/stations/{$location->id_location}")
            ->assertOk()
            ->assertJsonPath('data.can_start', false)
            ->assertJsonPath('data.port_tersedia', 0)
            // Status Available menunjukkan kondisi fisik port; can_start tetap menentukan apakah sesi boleh dimulai.
            ->assertJsonPath('data.chargers.0.ports.0.status_port', 'Available');
    }

    public function test_station_list_filters_by_connector(): void
    {
        $this->seedStation('Alpha Charge', 'ccs2', 100, 2500);
        $this->seedStation('Beta Charge', 'type_2', 22, 1500);
        Sanctum::actingAs($this->makeDriver());

        $this->getJson('/api/stations?connector=ccs2')
            ->assertOk()
            ->assertJsonFragment(['nama_lokasi' => 'Alpha Charge'])
            ->assertJsonMissing(['nama_lokasi' => 'Beta Charge']);
    }

    public function test_station_list_filters_by_keyword(): void
    {
        $this->seedStation('Alpha Charge', 'ccs2', 100, 2500);
        $this->seedStation('Beta Charge', 'type_2', 22, 1500);
        Sanctum::actingAs($this->makeDriver());

        $this->getJson('/api/stations?q=beta')
            ->assertOk()
            ->assertJsonFragment(['nama_lokasi' => 'Beta Charge'])
            ->assertJsonMissing(['nama_lokasi' => 'Alpha Charge']);
    }

    public function test_station_list_filters_by_minimum_power(): void
    {
        $this->seedStation('Alpha Charge', 'ccs2', 100, 2500);
        $this->seedStation('Beta Charge', 'type_2', 22, 1500);
        Sanctum::actingAs($this->makeDriver());

        $this->getJson('/api/stations?min_power=50')
            ->assertOk()
            ->assertJsonFragment(['nama_lokasi' => 'Alpha Charge'])
            ->assertJsonMissing(['nama_lokasi' => 'Beta Charge']);
    }

    public function test_station_list_filters_by_maximum_tariff(): void
    {
        $this->seedStation('Alpha Charge', 'ccs2', 100, 2500);
        $this->seedStation('Beta Charge', 'type_2', 22, 1500);
        Sanctum::actingAs($this->makeDriver());

        $this->getJson('/api/stations?max_tariff=2000')
            ->assertOk()
            ->assertJsonFragment(['nama_lokasi' => 'Beta Charge'])
            ->assertJsonMissing(['nama_lokasi' => 'Alpha Charge']);
    }

    public function test_operator_station_list_only_includes_assigned_locations(): void
    {
        [$assigned] = $this->seedStation('Alpha Charge', 'ccs2', 100, 2500);
        $this->seedStation('Beta Charge', 'type_2', 22, 1500);
        Sanctum::actingAs($this->makeOperator('OPS0000000001', $assigned->id_location));

        $this->getJson('/api/stations')
            ->assertOk()
            ->assertJsonFragment(['nama_lokasi' => 'Alpha Charge'])
            ->assertJsonMissing(['nama_lokasi' => 'Beta Charge']);
    }

    public function test_operator_cannot_open_unassigned_station_detail(): void
    {
        [$assigned] = $this->seedStation('Alpha Charge', 'ccs2', 100, 2500);
        [$other] = $this->seedStation('Beta Charge', 'type_2', 22, 1500);
        Sanctum::actingAs($this->makeOperator('OPS0000000001', $assigned->id_location));

        $this->getJson("/api/stations/{$other->id_location}")->assertNotFound();
    }

    public function test_station_detail_returns_tariff_and_charger_ports(): void
    {
        [$location, $charger] = $this->seedStation('Alpha Charge', 'ccs2', 100, 2500);
        $this->makePort($charger, 'Port B', 'chademo', 50, 'Charging');
        Sanctum::actingAs($this->makeDriver());

        $this->getJson("/api/stations/{$location->id_location}")
            ->assertOk()
            ->assertJsonPath('data.nama_lokasi', 'Alpha Charge')
            ->assertJsonPath('data.tarif.harga_per_kwh', 2500)
            ->assertJsonPath('data.tarif.biaya_parkir_flat', 2000)
            ->assertJsonPath('data.chargers.0.kode_perangkat', 'CHG-ALPHA')
            ->assertJsonPath('data.chargers.0.jumlah_port', 2)
            ->assertJsonPath('data.chargers.0.ports.0.nomor_port', 'Port A')
            ->assertJsonPath('data.chargers.0.ports.0.tipe_konektor', 'CCS2')
            ->assertJsonPath('data.chargers.0.ports.0.tarif_per_kwh', 2500)
            ->assertJsonPath('data.chargers.0.ports.1.status_port', 'Charging');
    }

    public function test_station_detail_returns_not_found_for_unknown_location(): void
    {
        Sanctum::actingAs($this->makeDriver());

        $this->getJson('/api/stations/999999')->assertNotFound();
    }

    public function test_station_endpoints_require_authentication(): void
    {
        $this->getJson('/api/stations')->assertUnauthorized();
        $this->getJson('/api/stations/1')->assertUnauthorized();
    }
}
