<?php

namespace Tests\Unit;

use App\Http\Controllers\AuthController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_class_exists(): void
    {
        $this->assertTrue(class_exists(AuthController::class));
    }

    public function test_has_methods(): void
    {
        $rc = new \ReflectionClass(AuthController::class);
        $this->assertGreaterThan(0, count($rc->getMethods(\ReflectionMethod::IS_PUBLIC)));
    }

    public function test_login_returns_forbidden_message_for_inactive_account(): void
    {
        User::factory()->create([
            'email' => 'inactive@test.ac.id',
            'password' => Hash::make('password'),
            'status_akun' => 'Nonaktif',
        ]);

        $request = Request::create('/api/login', 'POST', [
            'email' => 'inactive@test.ac.id',
            'password' => 'password',
        ]);

        $response = (new AuthController)->login($request);

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame('Akun Anda tidak aktif. Hubungi admin.', $response->getData()->message);
    }

    public function test_inactive_operator_gets_inactive_message_with_correct_credentials(): void
    {
        User::factory()->create([
            'email' => 'operator.nonaktif@ops.ac.id',
            'password' => Hash::make('password'),
            'peran' => 'operator',
            'status_akun' => 'Nonaktif',
        ]);

        $this->postJson('/api/login', [
            'email' => 'operator.nonaktif@ops.ac.id',
            'password' => 'password',
        ])
            ->assertStatus(403)
            ->assertJsonPath('message', 'Akun Anda tidak aktif. Hubungi admin.');
    }

    public function test_register_returns_indonesian_message_for_duplicate_email(): void
    {
        User::factory()->create(['email' => 'used@test.ac.id']);

        $request = Request::create('/api/register', 'POST', [
            'name' => 'Driver Baru',
            'email' => 'used@test.ac.id',
            'password' => 'Password123',
            'nomor_telepon' => '08123456789',
            'alamat' => 'Jl. Test',
            'tanggal_lahir' => '2000-01-01',
        ]);

        $response = (new AuthController)->register($request);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame('Email sudah digunakan.', $response->getData()->errors->email[0]);
    }
}
