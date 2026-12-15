<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OperatorCredentialsValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(User::create([
            'id_user' => 'ADM0000000001',
            'email' => 'admin-operator-validation@test.ac.id',
            'password' => bcrypt('password'),
            'peran' => 'admin',
            'status_akun' => 'Aktif',
        ]));
    }

    public function test_operator_password_without_a_number_is_rejected(): void
    {
        $this->postJson('/api/operations/operators', $this->payload(password: 'Password'))
            ->assertUnprocessable()
            ->assertJsonPath('errors.password.0', 'Password minimal 8 karakter dan harus mengandung huruf serta angka.');

        $this->assertSame(0, User::where('peran', 'operator')->count());
    }

    public function test_operator_phone_with_seven_digits_is_rejected(): void
    {
        $this->postJson('/api/operations/operators', $this->payload(phone: '0812345'))
            ->assertUnprocessable()
            ->assertJsonPath('errors.nomor_telepon.0', 'Nomor telepon 8 sampai 15 digit angka.');
    }

    public function test_operator_phone_with_eight_digits_is_accepted(): void
    {
        $this->postJson('/api/operations/operators', $this->payload(phone: '08123456'))
            ->assertCreated()
            ->assertJsonPath('data.profile.nomor_telepon', '08123456');
    }

    public function test_operator_phone_with_fifteen_digits_is_accepted(): void
    {
        $phone = '081234567890123';

        $this->postJson('/api/operations/operators', $this->payload(phone: $phone))
            ->assertCreated()
            ->assertJsonPath('data.profile.nomor_telepon', $phone);
    }

    public function test_operator_phone_with_sixteen_digits_is_rejected(): void
    {
        $this->postJson('/api/operations/operators', $this->payload(phone: '0812345678901234'))
            ->assertUnprocessable()
            ->assertJsonPath('errors.nomor_telepon.0', 'Nomor telepon 8 sampai 15 digit angka.');
    }

    private function payload(string $password = 'Operator123', string $phone = '081234567890'): array
    {
        return [
            'nama_lengkap' => 'Operator Uji Validasi',
            'email' => 'operator-uji@ops.ac.id',
            'password' => $password,
            'nomor_telepon' => $phone,
        ];
    }
}
