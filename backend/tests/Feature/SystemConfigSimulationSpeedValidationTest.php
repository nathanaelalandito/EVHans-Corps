<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SystemConfigSimulationSpeedValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::create([
            'id_user' => 'ADM0000000001',
            'email' => 'admin-config-speed@test.ac.id',
            'password' => bcrypt('password'),
            'peran' => 'admin',
            'status_akun' => 'Aktif',
        ]));
    }

    public function test_simulation_speed_zero_is_rejected_with_range_message(): void
    {
        $this->putJson('/api/operations/config', $this->payload(0))
            ->assertUnprocessable()
            ->assertJsonPath('errors.simulation_speed.0', 'Kecepatan simulasi harus berada pada rentang 1 sampai 3600.');
    }

    public function test_simulation_speed_above_3600_is_rejected_with_range_message(): void
    {
        $this->putJson('/api/operations/config', $this->payload(5000))
            ->assertUnprocessable()
            ->assertJsonPath('errors.simulation_speed.0', 'Kecepatan simulasi harus berada pada rentang 1 sampai 3600.');
    }

    private function payload(int $simulationSpeed): array
    {
        return [
            'arrival_radius_m' => 1000,
            'require_arrival' => true,
            'default_battery_kwh' => 50,
            'simulation_speed' => $simulationSpeed,
        ];
    }
}
