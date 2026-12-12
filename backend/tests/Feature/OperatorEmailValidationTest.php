<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OperatorEmailValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(User::create([
            'id_user' => 'ADM0000000001',
            'email' => 'admin-operator-email@test.example',
            'password' => bcrypt('password'),
            'peran' => 'admin',
            'status_akun' => 'Aktif',
        ]));
    }

    public function test_operator_creation_rejects_disallowed_email_characters_with_guidance(): void
    {
        $this->postJson('/api/operations/operators', $this->payload('nama pengguna@ops.ac.id'))
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'Gunakan huruf, angka, titik, garis bawah, atau tanda hubung sebelum @ops.ac.id.');
    }

    public function test_operator_creation_rejects_an_email_that_is_already_registered(): void
    {
        User::create([
            'id_user' => 'OPS0000000001',
            'email' => 'sudah.ada@ops.ac.id',
            'password' => bcrypt('password'),
            'peran' => 'operator',
            'status_akun' => 'Aktif',
        ]);

        $this->postJson('/api/operations/operators', $this->payload('sudah.ada@ops.ac.id'))
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'Email Operator sudah terdaftar.');
    }

    private function payload(string $email): array
    {
        return [
            'nama_lengkap' => 'Operator Pengujian',
            'email' => $email,
            'password' => 'Operator123',
            'nomor_telepon' => '081234567890',
        ];
    }
}
