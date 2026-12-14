<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuditLogPeriodFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_period_filter_returns_only_staff_changes_inside_the_selected_dates(): void
    {
        $admin = User::create([
            'id_user' => 'ADM0000000001',
            'email' => 'audit-admin@test.ac.id',
            'password' => bcrypt('password'),
            'peran' => 'admin',
            'status_akun' => 'Aktif',
        ]);
        $now = now();
        DB::table('audit_logs')->insert([
            [
                'id_user' => $admin->id_user,
                'aksi' => 'ubah_station',
                'entitas' => 'station',
                'id_entitas' => '1',
                'data_sebelum' => json_encode(['nama_lokasi' => 'Lama']),
                'data_sesudah' => json_encode(['nama_lokasi' => 'Baru']),
                'created_at' => $now->copy()->subDays(40),
                'updated_at' => $now->copy()->subDays(40),
            ],
            [
                'id_user' => $admin->id_user,
                'aksi' => 'ubah_station',
                'entitas' => 'station',
                'id_entitas' => '2',
                'data_sebelum' => json_encode(['nama_lokasi' => 'Station Lama']),
                'data_sesudah' => json_encode(['nama_lokasi' => 'Station Sesuai']),
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
        Sanctum::actingAs($admin);

        $this->getJson('/api/operations/audit-logs?from='.$now->toDateString().'&to='.$now->toDateString())
            ->assertOk()
            ->assertJsonCount(1, 'data.perubahan')
            ->assertJsonPath('data.perubahan.0.kategori', 'ubah station')
            ->assertJsonPath('data.perubahan.0.aktor', $admin->email)
            ->assertJsonPath('data.perubahan.0.stasiun', '—');

        $this->getJson('/api/operations/audit-logs?from='.$now->toDateString().'&to='.$now->copy()->subDay()->toDateString())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to');
    }
}
