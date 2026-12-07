<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserProfile;
use App\Models\Vehicle;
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
            ->assertJsonPath('errors.nomor_polisi.0', 'Format nomor polisi tidak valid (contoh: B 1234 EV).')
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

        $this->assertDatabaseMissing('vehicle', ['id_vehicle' => $vehicle->id_vehicle]);
    }

    public function test_non_driver_roles_cannot_access_vehicle_endpoints(): void
    {
        $admin = $this->makeUser('ADM0000000001', 'admin');
        Sanctum::actingAs($admin);

        $this->getJson('/api/vehicles')->assertForbidden();
    }
}
