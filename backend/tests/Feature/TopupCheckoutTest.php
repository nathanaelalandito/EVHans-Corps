<?php

namespace Tests\Feature;

use App\Models\Dompet;
use App\Models\MetodePembayaran;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TopupCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private function makeDriver(
        string $id = 'DRV0000000001',
        string $phone = '081234567890',
        string $walletStatus = 'Aktif',
        bool $withProfile = true,
    ): User {
        $driver = User::create([
            'id_user' => $id,
            'email' => strtolower($id).'@test.ac.id',
            'password' => bcrypt('password'),
            'peran' => 'driver',
            'status_akun' => 'Aktif',
        ]);

        if ($withProfile) {
            UserProfile::create([
                'id_user' => $driver->id_user,
                'nama_lengkap' => "Driver {$id}",
                'nomor_telepon' => $phone,
                'alamat' => 'Jl. Test',
                'tanggal_lahir' => '1995-01-01',
            ]);
        }

        Dompet::create([
            'id_user' => $driver->id_user,
            'saldo' => 0,
            'saldo_hold' => 0,
            'status_dompet' => $walletStatus,
        ]);

        return $driver;
    }

    private function makeMethod(
        string $name = 'GoPay',
        string $type = 'ewallet',
        int $fee = 0,
        string $status = 'Aktif',
    ): MetodePembayaran {
        return MetodePembayaran::create([
            'nama_metode' => $name,
            'tipe_metode' => $type,
            'biaya_layanan' => $fee,
            'status_metode' => $status,
        ]);
    }

    /** @return array<string, mixed> */
    private function topupPayload(int $methodId, int $amount = 50000): array
    {
        return ['method' => $methodId, 'amount' => $amount];
    }

    public function test_methods_endpoint_only_lists_active_methods(): void
    {
        $driver = $this->makeDriver();
        $active = $this->makeMethod('GoPay', 'ewallet', 1000);
        $this->makeMethod('VA Nonaktif', 'va', 2500, 'Nonaktif');
        Sanctum::actingAs($driver);

        $this->getJson('/api/topup/methods')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data.methods')
            ->assertJsonPath('data.methods.0.id', $active->id_metode)
            ->assertJsonPath('data.methods.0.name', 'GoPay')
            ->assertJsonPath('data.methods.0.type', 'qr')
            ->assertJsonPath('data.methods.0.fee', 1000)
            ->assertJsonPath('data.methods.0.description', 'Bayar ke nomor GoPay Anda')
            ->assertJsonPath('data.min_amount', 10000)
            ->assertJsonPath('data.max_amount', 5000000)
            ->assertJsonMissing(['name' => 'VA Nonaktif']);
    }

    public function test_topup_rejects_amount_below_minimum(): void
    {
        $driver = $this->makeDriver();
        $method = $this->makeMethod();
        Sanctum::actingAs($driver);

        $this->postJson('/api/topup', $this->topupPayload($method->id_metode, 9999))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['amount']);
    }

    public function test_topup_rejects_amount_above_maximum(): void
    {
        $driver = $this->makeDriver();
        $method = $this->makeMethod();
        Sanctum::actingAs($driver);

        $this->postJson('/api/topup', $this->topupPayload($method->id_metode, 5000001))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['amount']);
    }

    public function test_topup_rejects_inactive_payment_method(): void
    {
        $driver = $this->makeDriver();
        $method = $this->makeMethod('GoPay Nonaktif', 'ewallet', 0, 'Nonaktif');
        Sanctum::actingAs($driver);

        $this->postJson('/api/topup', $this->topupPayload($method->id_metode))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['method']);
    }

    public function test_topup_creates_virtual_account_instruction(): void
    {
        $driver = $this->makeDriver();
        $method = $this->makeMethod('VA BRI', 'va', 2500);
        Sanctum::actingAs($driver);

        $this->postJson('/api/topup', $this->topupPayload($method->id_metode, 50000))
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.method_name', 'VA BRI')
            ->assertJsonPath('data.type', 'va')
            ->assertJsonPath('data.amount', 50000)
            ->assertJsonPath('data.total', 52500)
            ->assertJsonPath('data.payment_code', '7777781234567890')
            ->assertJsonPath('data.phone_number', '081234567890')
            ->assertJsonPath('data.status', 'pending');

        $this->assertDatabaseHas('topup', [
            'id_wallet' => $driver->dompet->id_wallet,
            'id_metode' => $method->id_metode,
            'nominal' => 50000,
            'biaya_layanan' => 2500,
            'status_topup' => 'Pending',
        ]);
    }

    public function test_topup_creates_wallet_instruction_with_phone_as_payment_code(): void
    {
        $driver = $this->makeDriver();
        $method = $this->makeMethod('DANA', 'ewallet', 0);
        Sanctum::actingAs($driver);

        $this->postJson('/api/topup', $this->topupPayload($method->id_metode))
            ->assertCreated()
            ->assertJsonPath('data.type', 'qr')
            ->assertJsonPath('data.payment_code', '081234567890');
    }

    public function test_topup_requires_phone_number_in_profile(): void
    {
        $driver = $this->makeDriver('DRV0000000001', withProfile: false);
        $method = $this->makeMethod();
        Sanctum::actingAs($driver);

        $this->postJson('/api/topup', $this->topupPayload($method->id_metode))
            ->assertStatus(422)
            ->assertJsonPath('message', 'Nomor telepon belum diisi di profil Anda.');

        $this->assertDatabaseCount('topup', 0);
    }

    public function test_topup_rejects_inactive_wallet(): void
    {
        $driver = $this->makeDriver('DRV0000000001', walletStatus: 'Nonaktif');
        $method = $this->makeMethod();
        Sanctum::actingAs($driver);

        $this->postJson('/api/topup', $this->topupPayload($method->id_metode))
            ->assertStatus(422)
            ->assertJsonPath('message', 'Dompet Anda sedang nonaktif.');

        $this->assertDatabaseCount('topup', 0);
    }

    public function test_topup_detail_is_limited_to_owner(): void
    {
        $owner = $this->makeDriver('DRV0000000001');
        $otherDriver = $this->makeDriver('DRV0000000002', '081298765432');
        $method = $this->makeMethod();

        Sanctum::actingAs($owner);
        $reference = $this->postJson('/api/topup', $this->topupPayload($method->id_metode))
            ->assertCreated()
            ->json('data.reference');

        $this->getJson("/api/topup/{$reference}")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.saldo', 0);

        Sanctum::actingAs($otherDriver);
        $this->getJson("/api/topup/{$reference}")->assertNotFound();
    }

    public function test_simulate_pay_credits_wallet_once_and_records_payment(): void
    {
        $driver = $this->makeDriver();
        $method = $this->makeMethod('VA BRI', 'va', 2500);
        Sanctum::actingAs($driver);

        $reference = $this->postJson('/api/topup', $this->topupPayload($method->id_metode, 50000))
            ->assertCreated()
            ->json('data.reference');

        $this->postJson("/api/topup/{$reference}/simulate-pay")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.saldo', 50000);

        $this->postJson("/api/topup/{$reference}/simulate-pay")
            ->assertOk()
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.saldo', 50000);

        $this->assertDatabaseHas('dompet', [
            'id_user' => $driver->id_user,
            'saldo' => 50000,
        ]);
        $this->assertDatabaseCount('payment', 1);
        $this->assertDatabaseHas('payment', [
            'id_metode' => $method->id_metode,
            'jenis_pembayaran' => 'topup',
            'total_bayar' => 52500,
            'status_pembayaran' => 'Sukses',
        ]);
    }

    public function test_simulate_pay_rejects_expired_instruction(): void
    {
        $driver = $this->makeDriver();
        $method = $this->makeMethod();
        Sanctum::actingAs($driver);

        $reference = $this->postJson('/api/topup', $this->topupPayload($method->id_metode))
            ->assertCreated()
            ->json('data.reference');

        DB::table('topup')->where('referensi', $reference)->update([
            'kedaluwarsa_pada' => now()->subMinute(),
        ]);

        $this->postJson("/api/topup/{$reference}/simulate-pay")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Kode pembayaran sudah kedaluwarsa.');

        $this->assertDatabaseHas('topup', [
            'referensi' => $reference,
            'status_topup' => 'Gagal',
        ]);
        $this->assertSame(0, (int) DB::table('dompet')->where('id_user', $driver->id_user)->value('saldo'));
    }

    public function test_topup_endpoints_require_driver_role(): void
    {
        $admin = User::create([
            'id_user' => 'ADM0000000001',
            'email' => 'admin@test.ac.id',
            'password' => bcrypt('password'),
            'peran' => 'admin',
            'status_akun' => 'Aktif',
        ]);
        Sanctum::actingAs($admin);

        $this->getJson('/api/topup/methods')->assertForbidden();
    }
}
