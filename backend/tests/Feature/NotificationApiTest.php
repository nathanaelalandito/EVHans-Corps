<?php

namespace Tests\Feature;

use App\Models\Notifikasi;
use App\Models\User;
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
