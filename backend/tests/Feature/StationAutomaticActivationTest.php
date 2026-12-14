<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Location;
use App\Models\StationOperator;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StationAutomaticActivationTest extends TestCase
{
    use RefreshDatabase;

    public function test_station_activation_without_reason_returns_a_specific_required_error(): void
    {
        Sanctum::actingAs($this->user('ADM0000000001', 'admin'));

        $this->postJson('/api/operations/stations', $this->stationPayload([
            'auto_activate_when_ready' => true,
        ]))
            ->assertUnprocessable()
            ->assertJsonPath('errors.auto_activation_reason.0', 'Alasan perubahan wajib diisi.');
    }

    public function test_station_activation_reason_shorter_than_four_characters_returns_a_specific_error(): void
    {
        Sanctum::actingAs($this->user('ADM0000000001', 'admin'));

        $this->postJson('/api/operations/stations', $this->stationPayload([
            'auto_activate_when_ready' => true,
            'auto_activation_reason' => 'abc',
        ]))
            ->assertUnprocessable()
            ->assertJsonPath('errors.auto_activation_reason.0', 'Alasan perubahan minimal 4 karakter.');
    }

    public function test_backend_uses_the_same_message_when_activation_is_attempted_without_an_active_operator(): void
    {
        $admin = $this->user('ADM0000000001', 'admin');
        $station = $this->station('Station Tanpa Operator', 'Nonaktif');
        Sanctum::actingAs($admin);

        $this->putJson("/api/operations/stations/{$station->id_location}", [
            'status_loc' => 'Aktif',
            'alasan' => 'Station siap.',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.status_loc.0', 'Station aktif harus memiliki minimal satu Operator aktif.');

        $this->assertSame('Nonaktif', $station->fresh()->status_loc);
    }

    public function test_save_and_activate_activates_after_active_operator_assignment_without_waiting_for_port_or_tariff(): void
    {
        $admin = $this->user('ADM0000000001', 'admin');
        $operator = $this->user('OPS0000000001', 'operator');
        Sanctum::actingAs($admin);

        $stationId = $this->postJson('/api/operations/stations', [
            'nama_lokasi' => 'Station Baru',
            'alamat' => 'Jl. Pengujian',
            'latitude' => -7.8,
            'longitude' => 110.36,
            'jam_buka' => '00:00',
            'jam_tutup' => '23:59',
            'status_loc' => 'Aktif',
            'auto_activate_when_ready' => true,
            'auto_activation_reason' => 'Station siap diaktifkan dengan petugas.',
        ])->assertCreated()->assertJsonPath('data.status', 'Nonaktif')->json('data.id_location');

        $station = Location::findOrFail($stationId);
        $this->putJson("/api/operations/stations/{$stationId}/operators", [
            'id_operators' => [$operator->id_user],
        ])->assertOk();

        $station->refresh();
        $this->assertSame('Aktif', $station->status_loc);
        $this->assertSame(0, $station->chargers()->count());
        $this->assertSame(0, $station->tarifs()->count());
        $this->assertFalse($station->auto_activate_when_ready);
        $this->assertSame(1, AuditLog::where('aksi', 'aktivasi_otomatis_station')
            ->where('id_location', $stationId)->count());
        $this->assertSame($admin->id_user, AuditLog::where('aksi', 'aktivasi_otomatis_station')
            ->where('id_location', $stationId)->value('id_user'));
    }

    public function test_pending_activation_waits_for_inactive_operator_and_scheduler_activates_once_after_operator_is_active(): void
    {
        $admin = $this->user('ADM0000000001', 'admin');
        $operator = $this->user('OPS0000000001', 'operator', 'Nonaktif');
        $station = Location::create([
            'nama_lokasi' => 'Station Operator Pending',
            'alamat' => 'Jl. Pengujian',
            'latitude' => -7.8,
            'longitude' => 110.36,
            'jam_buka' => '00:00',
            'jam_tutup' => '23:59',
            'status_loc' => 'Nonaktif',
            'auto_activate_when_ready' => true,
            'auto_activation_requested_by' => $admin->id_user,
            'auto_activation_reason' => 'Station menunggu Operator aktif.',
        ]);
        StationOperator::create(['id_user' => $operator->id_user, 'id_location' => $station->id_location]);

        Artisan::call('stations:activate-ready');
        $this->assertSame('Nonaktif', $station->fresh()->status_loc);

        $operator->update(['status_akun' => 'Aktif']);
        Artisan::call('stations:activate-ready');
        $this->assertSame('Aktif', $station->fresh()->status_loc);

        Artisan::call('stations:activate-ready');
        $this->assertSame(1, AuditLog::where('aksi', 'aktivasi_otomatis_station')
            ->where('id_location', $station->id_location)->count());
    }

    public function test_new_operator_is_created_assigned_and_activates_station_with_account_details_but_no_password_in_response(): void
    {
        $admin = $this->user('ADM0000000001', 'admin');
        Sanctum::actingAs($admin);

        $stationId = $this->postJson('/api/operations/stations', [
            'nama_lokasi' => 'Station Operator Baru',
            'alamat' => 'Jl. Pengujian',
            'latitude' => -7.8,
            'longitude' => 110.36,
            'jam_buka' => '00:00',
            'jam_tutup' => '23:59',
            'status_loc' => 'Nonaktif',
            'auto_activate_when_ready' => true,
            'auto_activation_reason' => 'Station baru dan Operator ditambahkan.',
        ])->assertCreated()->json('data.id_location');

        $response = $this->postJson('/api/operations/operators', [
            'nama_lengkap' => 'Operator Baru',
            'email' => 'operator.baru@ops.ac.id',
            'password' => 'Operator123',
            'nomor_telepon' => '081234567890',
            'id_locations' => [$stationId],
        ])->assertCreated()
            ->assertJsonPath('data.email', 'operator.baru@ops.ac.id')
            ->assertJsonPath('data.status_akun', 'Aktif');

        $this->assertArrayNotHasKey('password', $response->json('data'));
        $this->assertDatabaseHas('station_operators', [
            'id_user' => $response->json('data.id_user'),
            'id_location' => $stationId,
        ]);
        $this->assertSame('Aktif', Location::findOrFail($stationId)->status_loc);
        $this->assertSame(1, AuditLog::where('aksi', 'aktivasi_otomatis_station')
            ->where('id_location', $stationId)->count());
    }

    public function test_station_operator_assignment_api_saves_two_operators_and_returns_success_message(): void
    {
        Sanctum::actingAs($this->user('ADM0000000001', 'admin'));
        $firstOperator = $this->user('OPS0000000001', 'operator');
        $secondOperator = $this->user('OPS0000000002', 'operator');
        $station = $this->station('Station Dua Operator', 'Nonaktif');

        $this->putJson("/api/operations/stations/{$station->id_location}/operators", [
            'id_operators' => [$firstOperator->id_user, $secondOperator->id_user],
        ])
            ->assertOk()
            ->assertJsonPath('message', 'Daftar petugas station berhasil diperbarui.');

        $this->assertDatabaseHas('station_operators', [
            'id_location' => $station->id_location,
            'id_user' => $firstOperator->id_user,
        ]);
        $this->assertDatabaseHas('station_operators', [
            'id_location' => $station->id_location,
            'id_user' => $secondOperator->id_user,
        ]);
        $this->assertSame(2, StationOperator::where('id_location', $station->id_location)->count());
    }

    public function test_rejected_empty_operator_assignment_leaves_active_station_assignments_unchanged(): void
    {
        $admin = $this->user('ADM0000000001', 'admin');
        $firstOperator = $this->user('OPS0000000001', 'operator');
        $secondOperator = $this->user('OPS0000000002', 'operator');
        $station = $this->station('Station Aktif Berpetugas', 'Aktif');
        StationOperator::create(['id_location' => $station->id_location, 'id_user' => $firstOperator->id_user]);
        StationOperator::create(['id_location' => $station->id_location, 'id_user' => $secondOperator->id_user]);
        Sanctum::actingAs($admin);

        $this->putJson("/api/operations/stations/{$station->id_location}/operators", [
            'id_operators' => [],
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.id_operators.0', 'Station aktif harus memiliki minimal satu Operator. Nonaktifkan station atau tetapkan petugas pengganti terlebih dahulu.');

        $remainingAssignments = StationOperator::where('id_location', $station->id_location)
            ->orderBy('id_user')
            ->pluck('id_user')
            ->all();

        $this->assertSame([$firstOperator->id_user, $secondOperator->id_user], $remainingAssignments);
        $this->assertSame('Aktif', $station->fresh()->status_loc);
    }

    private function user(string $id, string $role, string $status = 'Aktif'): User
    {
        return User::create([
            'id_user' => $id,
            'email' => strtolower($id).'@test.ac.id',
            'password' => bcrypt('password'),
            'peran' => $role,
            'status_akun' => $status,
        ]);
    }

    private function stationPayload(array $overrides = []): array
    {
        return array_merge([
            'nama_lokasi' => 'Station Validasi Alasan',
            'alamat' => 'Jl. Pengujian',
            'latitude' => -7.8,
            'longitude' => 110.36,
            'jam_buka' => '00:00',
            'jam_tutup' => '23:59',
            'status_loc' => 'Nonaktif',
        ], $overrides);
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
}
