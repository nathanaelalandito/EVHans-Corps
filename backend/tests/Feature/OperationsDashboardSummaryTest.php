<?php

namespace Tests\Feature;

use App\Models\Charger;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OperationsDashboardSummaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_dashboard_summary_aggregates_current_database_records(): void
    {
        $admin = User::create([
            'id_user' => 'ADM_DASH_0001',
            'email' => 'admin-dashboard@test.ac.id',
            'password' => bcrypt('password'),
            'peran' => 'admin',
            'status_akun' => 'Aktif',
        ]);

        $activeStation = $this->station('Station Aktif', 'Aktif');
        $inactiveStation = $this->station('Station Nonaktif', 'Nonaktif');
        $this->charger($activeStation, 'DASH-ACTIVE', 'Active');
        $this->charger($inactiveStation, 'DASH-OFFLINE', 'Offline');

        Sanctum::actingAs($admin);

        $this->getJson('/api/operations/dashboard')
            ->assertOk()
            ->assertJsonPath('data.summary.total_station', 2)
            ->assertJsonPath('data.summary.total_charger', 2)
            ->assertJsonPath('data.summary.charger_tersedia', 1)
            ->assertJsonPath('data.summary.charger_gangguan', 1)
            ->assertJsonFragment(['nama_lokasi' => 'Station Aktif'])
            ->assertJsonFragment(['nama_lokasi' => 'Station Nonaktif']);
    }

    private function station(string $name, string $status): Location
    {
        return Location::create([
            'nama_lokasi' => $name,
            'alamat' => 'Jl. Pengujian',
            'latitude' => -7.8,
            'longitude' => 110.36,
            'jam_buka' => '00:00',
            'jam_tutup' => '23:59',
            'status_loc' => $status,
        ]);
    }

    private function charger(Location $location, string $code, string $status): void
    {
        Charger::create([
            'id_location' => $location->id_location,
            'kode_perangkat' => $code,
            'merek_model' => 'Test',
            'kap_tot_kw' => 50,
            'status_mesin' => $status,
        ]);
    }
}
