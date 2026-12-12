<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserProfile;
use App\Models\Vehicle;
use App\Models\Charger;
use App\Models\ChargingSession;
use App\Models\Location;
use App\Models\Port;
use App\Models\Tarif;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class VehicleManagementTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $id, string $peran = 'driver'): User
    {
        return User::create([
            'id_user' => $id,
            'email' => strtolower($id).'@test.ac.id',
            'password' => bcrypt('password'),
            'peran' => $peran,
            'status_akun' => 'Aktif',
        ]);
    }

    private function makeDriver(string $id): User
    {
        $driver = $this->makeUser($id);

        UserProfile::create([
            'id_user' => $driver->id_user,
            'nama_lengkap' => "Driver {$id}",
            'nomor_telepon' => '081234567890',
            'alamat' => 'Jl. Test',
            'tanggal_lahir' => '1995-01-01',
        ]);

        return $driver;
    }

    private function makeVehicle(User $driver, string $plate, string $merek = 'Test'): Vehicle
    {
        return Vehicle::create([
            'id_user' => $driver->id_user,
            'merek' => $merek,
            'model' => 'EV',
            'nomor_polisi' => $plate,
            'tipe_konektor' => 'ccs2',
            'kapasitas_baterai_kwh' => 50,
        ]);
    }

    /** @return array<string, mixed> */
    private function vehiclePayload(array $overrides = []): array
    {
        return array_merge([
            'merek' => 'Tesla',
            'model' => 'Model 3',
            'nomor_polisi' => 'B 1234 EV',
            'tipe_konektor' => 'ccs2',
        ], $overrides);
    }

    public function test_driver_only_sees_own_vehicles(): void
    {
        $driver = $this->makeDriver('DRV0000000001');
        $otherDriver = $this->makeDriver('DRV0000000002');
        $this->makeVehicle($driver, 'B1111AA', 'Mobil Sendiri');
        $this->makeVehicle($driver, 'B2222BB', 'Mobil Kedua');
        $this->makeVehicle($otherDriver, 'B9999BB', 'Mobil Orang Lain');
        Sanctum::actingAs($driver);

        $this->getJson('/api/vehicles')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['nomor_polisi' => 'B 1111 AA'])
            ->assertJsonFragment(['nomor_polisi' => 'B 2222 BB'])
            ->assertJsonMissing(['nomor_polisi' => 'B 9999 BB']);
    }

    public function test_driver_can_add_vehicle_and_plate_is_normalized(): void
    {
        $driver = $this->makeDriver('DRV0000000001');
        Sanctum::actingAs($driver);

        $this->postJson('/api/vehicles', $this->vehiclePayload([
            'nomor_polisi' => 'b 1234 ev',
        ]))
            ->assertCreated()
            ->assertJsonPath('message', 'Kendaraan berhasil ditambahkan.')
            ->assertJsonPath('data.nomor_polisi', 'B 1234 EV')
            ->assertJsonPath('data.merek', 'Tesla');

        $this->assertDatabaseHas('vehicle', [
            'id_user' => $driver->id_user,
            'nomor_polisi' => 'B1234EV',
            'tipe_konektor' => 'ccs2',
        ]);
    }

    public function test_duplicate_plate_is_rejected_across_drivers(): void
    {
        $driver = $this->makeDriver('DRV0000000001');
        $otherDriver = $this->makeDriver('DRV0000000002');
        $this->makeVehicle($otherDriver, 'B1234EV');
        Sanctum::actingAs($driver);

        $this->postJson('/api/vehicles', $this->vehiclePayload())
            ->assertStatus(422)
            ->assertJsonPath('errors.nomor_polisi.0', 'Nomor polisi ini sudah terdaftar.');

        $this->assertDatabaseMissing('vehicle', ['id_user' => $driver->id_user]);
    }

    public function test_invalid_plate_and_connector_are_rejected(): void
    {
        $driver = $this->makeDriver('DRV0000000001');
        Sanctum::actingAs($driver);

        $this->postJson('/api/vehicles', $this->vehiclePayload([
            'nomor_polisi' => '12345',
            'tipe_konektor' => 'tesla',
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['nomor_polisi', 'tipe_konektor'])
            ->assertJsonPath('errors.nomor_polisi.0', 'Nomor polisi wajib berisi 1–2 huruf, 1–4 angka, dan 1–3 huruf belakang (contoh: B 1234 EV).')
            ->assertJsonPath('errors.tipe_konektor.0', 'Tipe konektor tidak valid.');
    }

    public function test_special_characters_in_brand_and_model_are_rejected(): void
    {
        $driver = $this->makeDriver('DRV0000000001');
        $vehicle = $this->makeVehicle($driver, 'B1111AA');
        Sanctum::actingAs($driver);

        $this->postJson('/api/vehicles', $this->vehiclePayload([
            'merek' => 'Tesla@#$',
            'model' => 'Model 3!',
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['merek', 'model'])
            ->assertJsonPath('errors.merek.0', 'Merek hanya boleh berisi huruf dan angka.')
            ->assertJsonPath('errors.model.0', 'Model hanya boleh berisi huruf dan angka.');

        $this->putJson("/api/vehicles/{$vehicle->id_vehicle}", $this->vehiclePayload([
            'merek' => 'Hyundai (Baru)',
            'model' => 'Ioniq 5*',
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['merek', 'model']);

        $this->assertDatabaseMissing('vehicle', ['id_user' => $driver->id_user, 'merek' => 'Tesla@#$']);
        $this->assertDatabaseHas('vehicle', ['id_vehicle' => $vehicle->id_vehicle, 'merek' => 'Test']);
    }

    public function test_driver_can_update_own_vehicle(): void
    {
        $driver = $this->makeDriver('DRV0000000001');
        $vehicle = $this->makeVehicle($driver, 'B1111AA', 'Mobil Lama');
        Sanctum::actingAs($driver);

        $this->putJson("/api/vehicles/{$vehicle->id_vehicle}", $this->vehiclePayload([
            'merek' => 'Hyundai',
            'model' => 'Ioniq 5',
            'nomor_polisi' => 'b 5678 xyz',
            'tipe_konektor' => 'type_2',
        ]))
            ->assertOk()
            ->assertJsonPath('message', 'Kendaraan berhasil diperbarui.')
            ->assertJsonPath('data.merek', 'Hyundai')
            ->assertJsonPath('data.nomor_polisi', 'B 5678 XYZ')
            ->assertJsonPath('data.tipe_konektor', 'type_2');

        $this->assertDatabaseHas('vehicle', [
            'id_vehicle' => $vehicle->id_vehicle,
            'merek' => 'Hyundai',
            'nomor_polisi' => 'B5678XYZ',
            'tipe_konektor' => 'type_2',
        ]);
    }

    public function test_plate_must_have_trailing_letters_on_create_and_update(): void
    {
        $driver = $this->makeDriver('DRV0000000004');
        $vehicle = $this->makeVehicle($driver, 'B1111AA');
        Sanctum::actingAs($driver);

        $this->postJson('/api/vehicles', $this->vehiclePayload([
            'nomor_polisi' => 'AB 1234',
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['nomor_polisi']);

        $this->putJson("/api/vehicles/{$vehicle->id_vehicle}", $this->vehiclePayload([
            'nomor_polisi' => 'AB 1234',
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['nomor_polisi']);

        $this->assertDatabaseHas('vehicle', [
            'id_vehicle' => $vehicle->id_vehicle,
            'nomor_polisi' => 'B1111AA',
        ]);
    }

    public function test_driver_cannot_update_or_delete_another_drivers_vehicle(): void
    {
        $driver = $this->makeDriver('DRV0000000001');
        $otherDriver = $this->makeDriver('DRV0000000002');
        $vehicle = $this->makeVehicle($otherDriver, 'B9999BB');
        Sanctum::actingAs($driver);

        $this->putJson("/api/vehicles/{$vehicle->id_vehicle}", $this->vehiclePayload())
            ->assertNotFound();
        $this->deleteJson("/api/vehicles/{$vehicle->id_vehicle}")
            ->assertNotFound();

        $this->assertDatabaseHas('vehicle', ['id_vehicle' => $vehicle->id_vehicle]);
    }

    public function test_driver_can_delete_own_vehicle(): void
    {
        $driver = $this->makeDriver('DRV0000000001');
        $vehicle = $this->makeVehicle($driver, 'B1111AA');
        Sanctum::actingAs($driver);

        $this->deleteJson("/api/vehicles/{$vehicle->id_vehicle}")
            ->assertOk()
            ->assertJsonPath('message', 'Kendaraan berhasil dihapus.');

        $this->assertSoftDeleted('vehicle', ['id_vehicle' => $vehicle->id_vehicle]);
    }

    public function test_driver_can_delete_vehicle_with_history_while_preserving_charging_records(): void
    {
        $driver = $this->makeDriver('DRV0000000003');
        $vehicle = $this->makeVehicle($driver, 'B7777CC');
        $location = Location::create([
            'nama_lokasi' => 'History Station', 'alamat' => 'Jl. Test',
            'latitude' => -7.8, 'longitude' => 110.36, 'jam_buka' => '00:00',
            'jam_tutup' => '23:59', 'status_loc' => 'Aktif',
        ]);
        $charger = Charger::create([
            'id_location' => $location->id_location, 'kode_perangkat' => 'HISTORY-CHG',
            'merek_model' => 'Test', 'kap_tot_kw' => 50, 'status_mesin' => 'Active',
        ]);
        $port = Port::create([
            'id_charger' => $charger->id_charger, 'nomor_port' => 'Port 1',
            'tipe_konektor' => 'ccs2', 'tipe_charging' => 'DC', 'daya_maks_kw' => 50,
            'status_port' => 'Available',
        ]);
        $tariff = Tarif::create([
            'id_location' => $location->id_location, 'harga_per_kwh' => 2500,
            'biaya_minimum' => 0, 'biaya_parkir_flat' => 2000,
            'periode_mulai' => now()->subDay(), 'periode_berakhir' => now()->addYear(),
        ]);
        $session = ChargingSession::create([
            'id_user' => $driver->id_user, 'id_charger' => $charger->id_charger,
            'id_port' => $port->id_port, 'id_tarif' => $tariff->id_tarif,
            'id_vehicle' => $vehicle->id_vehicle, 'waktu_mulai' => now()->subMinutes(5),
            'waktu_selesai' => now(), 'total_energi_kwh' => 2, 'status' => 'Selesai',
            'soc_awal' => 20,
        ]);
        Sanctum::actingAs($driver);

        $this->deleteJson("/api/vehicles/{$vehicle->id_vehicle}")
            ->assertOk()
            ->assertJsonPath('message', 'Kendaraan berhasil dihapus.');

        $this->assertSoftDeleted('vehicle', ['id_vehicle' => $vehicle->id_vehicle]);
        $this->assertDatabaseHas('charging_session', ['id_session' => $session->id_session]);
        $this->assertSame($vehicle->id_vehicle, $session->fresh()->vehicle->id_vehicle);
        $this->getJson('/api/vehicles')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_driver_cannot_delete_vehicle_while_charging_session_is_active(): void
    {
        $driver = $this->makeDriver('DRV0000000004');
        $vehicle = $this->makeVehicle($driver, 'B7777DD');
        $location = Location::create([
            'nama_lokasi' => 'Active Session Station', 'alamat' => 'Jl. Test',
            'latitude' => -7.8, 'longitude' => 110.36, 'jam_buka' => '00:00',
            'jam_tutup' => '23:59', 'status_loc' => 'Aktif',
        ]);
        $charger = Charger::create([
            'id_location' => $location->id_location, 'kode_perangkat' => 'ACTIVE-CHG',
            'merek_model' => 'Test', 'kap_tot_kw' => 50, 'status_mesin' => 'Active',
        ]);
        $port = Port::create([
            'id_charger' => $charger->id_charger, 'nomor_port' => 'Port 1',
            'tipe_konektor' => 'ccs2', 'tipe_charging' => 'DC', 'daya_maks_kw' => 50,
            'status_port' => 'Charging',
        ]);
        $tariff = Tarif::create([
            'id_location' => $location->id_location, 'harga_per_kwh' => 2500,
            'biaya_minimum' => 0, 'biaya_parkir_flat' => 2000,
            'periode_mulai' => now()->subDay(), 'periode_berakhir' => now()->addYear(),
        ]);
        ChargingSession::create([
            'id_user' => $driver->id_user, 'id_charger' => $charger->id_charger,
            'id_port' => $port->id_port, 'id_tarif' => $tariff->id_tarif,
            'id_vehicle' => $vehicle->id_vehicle, 'waktu_mulai' => now()->subMinutes(5),
            'waktu_selesai' => null, 'total_energi_kwh' => 2, 'status' => 'Berlangsung',
            'soc_awal' => 20,
        ]);
        Sanctum::actingAs($driver);

        $this->deleteJson("/api/vehicles/{$vehicle->id_vehicle}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'Kendaraan tidak dapat dihapus selama sesi charging masih berlangsung.');
        $this->assertDatabaseHas('vehicle', ['id_vehicle' => $vehicle->id_vehicle, 'deleted_at' => null]);
    }

    public function test_non_driver_roles_cannot_access_vehicle_endpoints(): void
    {
        $admin = $this->makeUser('ADM0000000001', 'admin');
        Sanctum::actingAs($admin);

        $this->getJson('/api/vehicles')->assertForbidden();
    }
}
