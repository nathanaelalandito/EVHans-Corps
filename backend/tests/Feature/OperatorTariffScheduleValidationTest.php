<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\StationOperator;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OperatorTariffScheduleValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_operator_cannot_schedule_tariff_in_a_previous_year(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-06-15 12:00:00'));
        $operator = User::create([
            'id_user' => 'OPS0000000091',
            'email' => 'schedule-operator@example.test',
            'password' => bcrypt('password'),
            'peran' => 'operator',
            'status_akun' => 'Aktif',
        ]);
        $location = Location::create([
            'nama_lokasi' => 'Station Jadwal',
            'alamat' => 'Jl. Test',
            'latitude' => -7.8,
            'longitude' => 110.36,
            'jam_buka' => '00:00',
            'jam_tutup' => '23:59',
            'status_loc' => 'Aktif',
        ]);
        StationOperator::create([
            'id_user' => $operator->id_user,
            'id_location' => $location->id_location,
        ]);
        Sanctum::actingAs($operator);

        $this->postJson('/api/operator/tarif', [
            'harga_per_kwh' => 2500,
            'biaya_minimum' => 0,
            'biaya_parkir_flat' => 2000,
            'mode' => 'scheduled',
            'effective_at' => '2026-06-15T12:00',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('effective_at');
    }
}
