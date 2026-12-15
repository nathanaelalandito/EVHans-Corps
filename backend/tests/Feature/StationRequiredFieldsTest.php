<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StationRequiredFieldsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(User::create([
            'id_user' => 'ADM0000000001',
            'email' => 'station-required-fields@test.ac.id',
            'password' => bcrypt('password'),
            'peran' => 'admin',
            'status_akun' => 'Aktif',
        ]));
    }

    public function test_empty_station_name_is_rejected_independently(): void
    {
        $this->assertRequiredFieldRejected('nama_lokasi');
    }

    public function test_empty_station_address_is_rejected_independently(): void
    {
        $this->assertRequiredFieldRejected('alamat');
    }

    public function test_empty_station_opening_time_is_rejected_independently(): void
    {
        $this->assertRequiredFieldRejected('jam_buka');
    }

    public function test_empty_station_closing_time_is_rejected_independently(): void
    {
        $this->assertRequiredFieldRejected('jam_tutup');
    }

    private function assertRequiredFieldRejected(string $field): void
    {
        $payload = [
            'nama_lokasi' => 'Station Uji Wajib',
            'alamat' => 'Jl. Pengujian',
            'latitude' => -7.8,
            'longitude' => 110.36,
            'jam_buka' => '06:00',
            'jam_tutup' => '22:00',
            'status_loc' => 'Nonaktif',
        ];
        $payload[$field] = '';

        $this->postJson('/api/operations/stations', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        $this->assertSame(0, Location::count(), "Request dengan {$field} kosong tidak boleh membuat station.");
    }
}
