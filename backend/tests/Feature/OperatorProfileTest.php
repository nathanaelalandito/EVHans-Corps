<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserProfile;
use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OperatorProfileTest extends TestCase
{
    use RefreshDatabase;

    private function makeOperator(string $id = 'OPS0000000001', string $email = 'operator@test.ac.id'): User
    {
        $operator = User::create([
            'id_user' => $id,
            'email' => $email,
            'password' => bcrypt('password'),
            'peran' => 'operator',
            'status_akun' => 'Aktif',
        ]);

        UserProfile::create([
            'id_user' => $operator->id_user,
            'nama_lengkap' => 'Operator Lama',
            'nomor_telepon' => '08123456789',
            'alamat' => 'Alamat lama',
            'tanggal_lahir' => '2000-01-01',
        ]);

        return $operator;
    }

    public function test_operator_can_update_name_email_phone_and_address(): void
    {
        $operator = $this->makeOperator();
        Sanctum::actingAs($operator);

        $this->putJson('/api/operator/profile', [
            'nama_lengkap' => 'Operator Baru',
            'email' => 'operator.baru@test.ac.id',
            'nomor_telepon' => '08987654321',
            'alamat' => 'Alamat baru',
        ])
            ->assertOk()
            ->assertJsonPath('message', 'Informasi akun berhasil diperbarui.');

        $this->assertDatabaseHas('users', [
            'id_user' => $operator->id_user,
            'email' => 'operator.baru@test.ac.id',
        ]);
        $this->assertDatabaseHas('user_profile', [
            'id_user' => $operator->id_user,
            'nama_lengkap' => 'Operator Baru',
            'nomor_telepon' => '08987654321',
            'alamat' => 'Alamat baru',
        ]);
    }

    public function test_operator_cannot_use_email_owned_by_another_account(): void
    {
        $operator = $this->makeOperator();
        $this->makeOperator('OPS0000000002', 'operator.lain@test.ac.id');
        Sanctum::actingAs($operator);

        $this->putJson('/api/operator/profile', [
            'nama_lengkap' => 'Operator Baru',
            'email' => 'operator.lain@test.ac.id',
            'nomor_telepon' => '08987654321',
            'alamat' => 'Alamat baru',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email' => 'Email sudah digunakan.']);

        $this->assertDatabaseHas('users', [
            'id_user' => $operator->id_user,
            'email' => 'operator@test.ac.id',
        ]);
    }

    public function test_admin_can_edit_operator_name_and_phone_from_the_operator_profile_endpoint(): void
    {
        $admin = User::create([
            'id_user' => 'ADM0000000001',
            'email' => 'admin@test.ac.id',
            'password' => bcrypt('password'),
            'peran' => 'admin',
            'status_akun' => 'Aktif',
        ]);
        $operator = $this->makeOperator();
        Sanctum::actingAs($admin);

        $this->putJson("/api/operations/operators/{$operator->id_user}/profile", [
            'nama_lengkap' => 'Nama Operator Baru',
            'nomor_telepon' => '081234567890',
        ])
            ->assertOk()
            ->assertJsonPath('message', 'Data operator berhasil diperbarui.')
            ->assertJsonPath('data.nama_lengkap', 'Nama Operator Baru')
            ->assertJsonPath('data.nomor_telepon', '081234567890');

        $this->assertDatabaseHas('user_profile', [
            'id_user' => $operator->id_user,
            'nama_lengkap' => 'Nama Operator Baru',
            'nomor_telepon' => '081234567890',
        ]);
        $this->assertSame(1, AuditLog::where('aksi', 'ubah_data_operator')
            ->where('id_entitas', $operator->id_user)
            ->count());
    }
}
