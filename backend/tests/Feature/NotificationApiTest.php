<?php

namespace Tests\Feature;

use App\Models\Notifikasi;
use App\Models\Charger;
use App\Models\ChargingSession;
use App\Models\Dompet;
use App\Models\Location;
use App\Models\MetodePembayaran;
use App\Models\Payment;
use App\Models\Tarif;
use App\Models\Topup;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NotificationApiTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $id): User
    {
        return User::create([
            'id_user' => $id,
            'email' => strtolower($id).'@test.ac.id',
            'password' => bcrypt('password'),
            'peran' => 'driver',
            'status_akun' => 'Aktif',
        ]);
    }

    private function makeNotification(User $user, string $title, bool $read = false): Notifikasi
    {
        return Notifikasi::create([
            'id_user' => $user->id_user,
            'tipe' => 'info',
            'judul' => $title,
            'pesan' => "Pesan untuk {$title}",
            'dibaca_pada' => $read ? now() : null,
        ]);
    }

    public function test_notification_list_only_returns_authenticated_users_items(): void
    {
        $user = $this->makeUser('DRV0000000001');
        $otherUser = $this->makeUser('DRV0000000002');
        $this->makeNotification($user, 'Notifikasi Pertama');
        $this->makeNotification($user, 'Notifikasi Kedua');
        $this->makeNotification($otherUser, 'Notifikasi Milik Orang Lain');
        Sanctum::actingAs($user);

        $this->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonPath('data.total', 2)
            ->assertJsonCount(2, 'data.data')
            ->assertJsonFragment(['judul' => 'Notifikasi Pertama'])
            ->assertJsonFragment(['judul' => 'Notifikasi Kedua'])
            ->assertJsonMissing(['judul' => 'Notifikasi Milik Orang Lain']);
    }

    public function test_notification_list_includes_transaction_ids_instead_of_session_ids(): void
    {
        $user = $this->makeUser('DRV0000000011');
        $location = Location::create([
            'nama_lokasi' => 'Station Notifikasi', 'alamat' => 'Jl. Test',
            'latitude' => -7.8, 'longitude' => 110.36, 'jam_buka' => '00:00',
            'jam_tutup' => '23:59', 'status_loc' => 'Aktif',
        ]);
        $charger = Charger::create([
            'id_location' => $location->id_location, 'kode_perangkat' => 'NOTIF-CHG',
            'merek_model' => 'Test', 'kap_tot_kw' => 50, 'status_mesin' => 'Active',
        ]);
        $tarif = Tarif::create([
            'id_location' => $location->id_location, 'harga_per_kwh' => 2500,
            'biaya_minimum' => 0, 'biaya_parkir_flat' => 2000,
            'periode_mulai' => now()->subDay(), 'periode_berakhir' => now()->addYear(),
        ]);
        $vehicle = Vehicle::create([
            'id_user' => $user->id_user, 'merek' => 'Test', 'model' => 'EV',
            'nomor_polisi' => 'B1234EV', 'tipe_konektor' => 'ccs2',
            'kapasitas_baterai_kwh' => 50,
        ]);
        $session = ChargingSession::create([
            'id_user' => $user->id_user, 'id_charger' => $charger->id_charger,
            'id_tarif' => $tarif->id_tarif, 'id_vehicle' => $vehicle->id_vehicle,
            'waktu_mulai' => now()->subMinutes(10), 'waktu_selesai' => now(),
            'total_energi_kwh' => 3, 'status' => 'Selesai', 'soc_awal' => 20,
        ]);
        $method = MetodePembayaran::create([
            'nama_metode' => 'Dompet Digital', 'tipe_metode' => 'ewallet',
            'biaya_layanan' => 0, 'status_metode' => 'Aktif',
        ]);
        $payment = Payment::create([
            'id_session' => $session->id_session, 'id_metode' => $method->id_metode,
            'jenis_pembayaran' => 'charging', 'total_bayar' => 9500,
            'status_pembayaran' => 'Sukses', 'waktu_pembayaran' => now(),
        ]);

        $wallet = Dompet::create([
            'id_user' => $user->id_user, 'saldo' => 0, 'saldo_hold' => 0,
            'pin_transaksi' => bcrypt('123456'), 'status_dompet' => 'Aktif',
        ]);
        $topup = Topup::create([
            'id_wallet' => $wallet->id_wallet, 'id_payment' => null,
            'id_metode' => $method->id_metode, 'referensi' => 'EVT20261212-ABC123',
            'nominal' => 10000, 'biaya_layanan' => 0, 'status_topup' => 'Gagal',
            'waktu_topup' => now(),
        ]);
        Notifikasi::create([
            'id_user' => $user->id_user, 'tipe' => 'charging_selesai',
            'judul' => 'Charging selesai', 'pesan' => 'Sesi selesai.',
            'id_entitas' => (string) $session->id_session, 'tipe_entitas' => 'charging_session',
            'dedup_key' => 'test-session-notification',
        ]);
        Notifikasi::create([
            'id_user' => $user->id_user, 'tipe' => 'topup_gagal',
            'judul' => 'Top Up gagal', 'pesan' => 'Top Up gagal.',
            'id_entitas' => (string) $topup->id_topup, 'tipe_entitas' => 'topup',
            'dedup_key' => 'test-topup-notification',
        ]);
        Sanctum::actingAs($user);

        $this->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonFragment([
                'id_entitas' => (string) $session->id_session,
                'id_transaksi' => 'INV-'.str_pad((string) $payment->id_payment, 6, '0', STR_PAD_LEFT),
            ])
            ->assertJsonFragment([
                'id_entitas' => (string) $topup->id_topup,
                'id_transaksi' => 'EVT20261212-ABC123',
            ]);
    }

    public function test_unread_count_counts_only_authenticated_users_unread_items(): void
    {
        $user = $this->makeUser('DRV0000000001');
        $otherUser = $this->makeUser('DRV0000000002');
        $this->makeNotification($user, 'Belum Dibaca 1');
        $this->makeNotification($user, 'Belum Dibaca 2');
        $this->makeNotification($user, 'Sudah Dibaca', true);
        $this->makeNotification($otherUser, 'Milik Orang Lain');
        Sanctum::actingAs($user);

        $this->getJson('/api/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('data.unread', 2);
    }

    public function test_user_can_mark_own_notification_as_read(): void
    {
        $user = $this->makeUser('DRV0000000001');
        $notification = $this->makeNotification($user, 'Perlu Dibaca');
        Sanctum::actingAs($user);

        $this->putJson("/api/notifications/{$notification->id_notifikasi}/read")
            ->assertOk()
            ->assertJsonPath('data.id_notifikasi', $notification->id_notifikasi);

        $this->assertNotNull($notification->fresh()->dibaca_pada);
    }

    public function test_user_cannot_mark_another_users_notification_as_read(): void
    {
        $user = $this->makeUser('DRV0000000001');
        $otherUser = $this->makeUser('DRV0000000002');
        $notification = $this->makeNotification($otherUser, 'Milik Orang Lain');
        Sanctum::actingAs($user);

        $this->putJson("/api/notifications/{$notification->id_notifikasi}/read")
            ->assertNotFound();

        $this->assertNull($notification->fresh()->dibaca_pada);
    }

    public function test_mark_all_read_only_updates_authenticated_users_notifications(): void
    {
        $user = $this->makeUser('DRV0000000001');
        $otherUser = $this->makeUser('DRV0000000002');
        $this->makeNotification($user, 'Satu');
        $this->makeNotification($user, 'Dua');
        $this->makeNotification($otherUser, 'Milik Orang Lain');
        Sanctum::actingAs($user);

        $this->putJson('/api/notifications/read-all')
            ->assertOk()
            ->assertJsonPath('message', 'Semua notifikasi ditandai dibaca.');

        $this->assertSame(0, Notifikasi::where('id_user', $user->id_user)->whereNull('dibaca_pada')->count());
        $this->assertSame(1, Notifikasi::where('id_user', $otherUser->id_user)->whereNull('dibaca_pada')->count());
    }

    public function test_notification_endpoints_require_authentication(): void
    {
        $this->getJson('/api/notifications')->assertUnauthorized();
        $this->getJson('/api/notifications/unread-count')->assertUnauthorized();
    }
}
