<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, string> */
    private function registrationPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Driver Baru',
            'email' => 'driver.baru@test.ac.id',
            'password' => 'Password123',
            'nomor_telepon' => '081234567890',
            'alamat' => 'Jl. Test No. 1',
            'tanggal_lahir' => '2000-01-01',
        ], $overrides);
    }

    private function makeUser(string $id, string $email, string $status = 'Aktif'): User
    {
        return User::create([
            'id_user' => $id,
            'email' => $email,
            'password' => bcrypt('Password123'),
            'peran' => 'driver',
            'status_akun' => $status,
        ]);
    }

    public function test_registration_creates_driver_profile_and_wallet(): void
    {
        $this->postJson('/api/register', $this->registrationPayload())
            ->assertCreated()
            ->assertJsonPath('message', 'Registrasi berhasil!')
            ->assertJsonPath('user.id_user', 'DRV0000000001')
            ->assertJsonPath('user.peran', 'driver')
            ->assertJsonPath('user.status_akun', 'Aktif');

        $this->assertDatabaseHas('users', [
            'id_user' => 'DRV0000000001',
            'email' => 'driver.baru@test.ac.id',
            'peran' => 'driver',
        ]);
        $this->assertDatabaseHas('user_profile', [
            'id_user' => 'DRV0000000001',
            'nama_lengkap' => 'Driver Baru',
            'nomor_telepon' => '081234567890',
        ]);
        $this->assertDatabaseHas('dompet', [
            'id_user' => 'DRV0000000001',
            'saldo' => 0,
            'status_dompet' => 'Aktif',
        ]);
    }

    public function test_registration_generates_the_next_driver_id(): void
    {
        $this->makeUser('DRV0000000007', 'driver.lama@test.ac.id');

        $this->postJson('/api/register', $this->registrationPayload([
            'email' => 'driver.kedelapan@test.ac.id',
        ]))
            ->assertCreated()
            ->assertJsonPath('user.id_user', 'DRV0000000008');
    }

    public function test_registration_rejects_duplicate_email(): void
    {
        $this->makeUser('DRV0000000001', 'driver.baru@test.ac.id');

        $this->postJson('/api/register', $this->registrationPayload())
            ->assertStatus(422)
            ->assertJsonPath('errors.email.0', 'Email sudah digunakan.');

        $this->assertDatabaseCount('users', 1);
    }

    public function test_registration_rejects_invalid_phone_and_weak_password(): void
    {
        $this->postJson('/api/register', $this->registrationPayload([
            'password' => 'abcdefgh',
            'nomor_telepon' => '12345',
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['password', 'nomor_telepon'])
            ->assertJsonPath('errors.nomor_telepon.0', 'Nomor telepon 8 sampai 15 digit angka.');

        $this->assertDatabaseCount('users', 0);
    }

    public function test_login_rejects_inactive_account_with_exact_message(): void
    {
        $this->makeUser('DRV0000000001', 'driver.nonaktif@test.ac.id', 'Nonaktif');

        $this->postJson('/api/login', [
            'email' => 'driver.nonaktif@test.ac.id',
            'password' => 'Password123',
        ])
            ->assertForbidden()
            ->assertJsonPath('message', 'Akun Anda tidak aktif. Hubungi admin.');
    }

    public function test_logout_revokes_the_current_access_token(): void
    {
        $user = $this->makeUser('DRV0000000001', 'driver.logout@test.ac.id');
        $token = $user->createToken('web')->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/logout')
            ->assertOk()
            ->assertJsonPath('message', 'Berhasil keluar.');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_authenticated_endpoints_reject_missing_token(): void
    {
        $this->getJson('/api/vehicles')->assertUnauthorized();
    }
}
