<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OperatorNoStationAssignmentTest extends TestCase
{
    use RefreshDatabase;

    private function makeOperatorWithoutAssignment(): User
    {
        return User::create([
            'id_user' => 'OPS0000000099',
            'email' => 'ops-tanpa-station@test.ac.id',
            'password' => bcrypt('password'),
            'peran' => 'operator',
            'status_akun' => 'Aktif',
        ]);
    }

    public function test_dashboard_reports_specific_code_when_operator_has_no_station(): void
    {
        Sanctum::actingAs($this->makeOperatorWithoutAssignment());

        $this->getJson('/api/operator/dashboard')
            ->assertStatus(403)
            ->assertJsonPath('code', 'no_station_assignment')
            ->assertJsonPath('message', 'Akun operator belum ditugaskan ke stasiun manapun.');
    }

    public function test_charger_and_report_endpoints_share_the_same_assignment_code(): void
    {
        Sanctum::actingAs($this->makeOperatorWithoutAssignment());

        foreach (['/api/operator/chargers', '/api/operator/ports', '/api/operator/reports'] as $uri) {
            $this->getJson($uri)
                ->assertStatus(403)
                ->assertJsonPath('code', 'no_station_assignment')
                ->assertJsonPath('message', 'Akun operator belum ditugaskan ke station manapun.');
        }
    }
}
