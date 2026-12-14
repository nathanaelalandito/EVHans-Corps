<?php

namespace Tests\Feature;

use App\Models\Charger;
use App\Models\ChargingSession;
use App\Models\ErrorLog;
use App\Models\Location;
use App\Models\MetodePembayaran;
use App\Models\Payment;
use App\Models\Port;
use App\Models\Tarif;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OperatorChargerDeletionTest extends TestCase
{
    use RefreshDatabase;

    private function loginAs(User $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($user);
    }

    /** @return array{0: User, 1: Location, 2: Charger} */
    private function makeOperatorChargerContext(): array
    {
        $operator = User::create([
            'id_user' => 'OPS0000000001',
            'email' => 'operator@test.ac.id',
            'password' => bcrypt('password'),
            'peran' => 'operator',
            'status_akun' => 'Aktif',
        ]);

        $location = Location::create([
            'nama_lokasi' => 'Test Station',
            'alamat' => 'Jl. Test',
            'latitude' => -7.8,
            'longitude' => 110.36,
            'jam_buka' => '00:00',
            'jam_tutup' => '23:59',
            'status_loc' => 'Aktif',
        ]);

        DB::table('station_operators')->insert([
            'id_user' => $operator->id_user,
            'id_location' => $location->id_location,
        ]);

        $charger = Charger::create([
            'id_location' => $location->id_location,
            'kode_perangkat' => 'CHG-DELETE-TEST',
            'merek_model' => 'Test',
            'kap_tot_kw' => 50,
            'status_mesin' => 'Active',
        ]);

        return [$operator, $location, $charger];
    }

    private function makePort(Charger $charger, string $number = 'Port 1'): Port
    {
        return Port::create([
            'id_charger' => $charger->id_charger,
            'nomor_port' => $number,
            'tipe_konektor' => 'ccs2',
            'tipe_charging' => 'DC',
            'daya_maks_kw' => 50,
            'status_port' => 'Available',
        ]);
    }

    public function test_operator_can_delete_port_before_deleting_charger(): void
    {
        [$operator, , $charger] = $this->makeOperatorChargerContext();
        $port = $this->makePort($charger);
        $this->loginAs($operator);

        $this->deleteJson("/api/operator/delchargers/{$charger->id_charger}")
            ->assertStatus(400)
            ->assertJsonPath('message', 'Tidak dapat menghapus charger karena masih ada port yang terhubung. Hapus port terlebih dahulu.')
            ->assertJsonPath('messages', ['Tidak dapat menghapus charger karena masih ada port yang terhubung. Hapus port terlebih dahulu.']);

        $this->deleteJson("/api/operator/delports/{$port->id_port}")
            ->assertOk()
            ->assertJsonPath('message', 'Port berhasil dihapus.');

        $this->assertDatabaseMissing('ports', ['id_port' => $port->id_port]);

        $this->deleteJson("/api/operator/delchargers/{$charger->id_charger}")
            ->assertOk()
            ->assertJsonPath('message', 'Mesin charger berhasil dihapus.');

        $this->assertDatabaseMissing('charger', ['id_charger' => $charger->id_charger]);
    }

    public function test_operator_cannot_delete_port_with_active_charging_session(): void
    {
        [$operator, $location, $charger] = $this->makeOperatorChargerContext();
        $port = $this->makePort($charger);

        $driver = User::create([
            'id_user' => 'DRV0000000001',
            'email' => 'driver@test.ac.id',
            'password' => bcrypt('password'),
            'peran' => 'driver',
            'status_akun' => 'Aktif',
        ]);

        $vehicle = Vehicle::create([
            'id_user' => $driver->id_user,
            'merek' => 'Test',
            'model' => 'EV',
            'nomor_polisi' => 'B1234EV',
            'tipe_konektor' => 'ccs2',
            'kapasitas_baterai_kwh' => 50,
        ]);

        $tarif = Tarif::create([
            'id_location' => $location->id_location,
            'harga_per_kwh' => 2500,
            'biaya_minimum' => 0,
            'biaya_parkir_flat' => 2000,
            'periode_mulai' => now()->subDay(),
            'periode_berakhir' => now()->addYears(10),
        ]);

        ChargingSession::create([
            'id_user' => $driver->id_user,
            'id_charger' => $charger->id_charger,
            'id_port' => $port->id_port,
            'id_tarif' => $tarif->id_tarif,
            'id_vehicle' => $vehicle->id_vehicle,
            'waktu_mulai' => now()->subMinutes(10),
            'total_energi_kwh' => 0,
            'status' => 'Berlangsung',
            'soc_awal' => 20,
        ]);

        $this->loginAs($operator);

        $this->deleteJson("/api/operator/delports/{$port->id_port}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'Port masih memiliki sesi charging aktif. Selesaikan sesi terlebih dahulu.');

        $this->assertDatabaseHas('ports', ['id_port' => $port->id_port]);

        $this->deleteJson("/api/operator/delchargers/{$charger->id_charger}")
            ->assertStatus(409)
            ->assertJsonPath('messages.0', 'Tidak dapat menghapus charger karena masih ada sesi charging aktif.')
            ->assertJsonPath('messages.1', 'Tidak dapat menghapus charger karena masih ada port yang terhubung. Hapus port terlebih dahulu.')
            ->assertJsonPath('message', "Tidak dapat menghapus charger karena masih ada sesi charging aktif.\nTidak dapat menghapus charger karena masih ada port yang terhubung. Hapus port terlebih dahulu.");
    }

    public function test_operator_can_delete_charger_with_finished_sessions_and_error_logs(): void
    {
        DB::statement('PRAGMA foreign_keys = ON;');

        [$operator, $location, $charger] = $this->makeOperatorChargerContext();
        $port = $this->makePort($charger);

        $driver = User::create([
            'id_user' => 'DRV0000000002',
            'email' => 'driver2@test.ac.id',
            'password' => bcrypt('password'),
            'peran' => 'driver',
            'status_akun' => 'Aktif',
        ]);

        $vehicle = Vehicle::create([
            'id_user' => $driver->id_user,
            'merek' => 'Test',
            'model' => 'EV',
            'nomor_polisi' => 'B5678EV',
            'tipe_konektor' => 'ccs2',
            'kapasitas_baterai_kwh' => 50,
        ]);

        $tarif = Tarif::create([
            'id_location' => $location->id_location,
            'harga_per_kwh' => 2500,
            'biaya_minimum' => 0,
            'biaya_parkir_flat' => 2000,
            'periode_mulai' => now()->subDay(),
            'periode_berakhir' => now()->addYears(10),
        ]);

        $session = ChargingSession::create([
            'id_user' => $driver->id_user,
            'id_charger' => $charger->id_charger,
            'id_port' => $port->id_port,
            'id_tarif' => $tarif->id_tarif,
            'id_vehicle' => $vehicle->id_vehicle,
            'waktu_mulai' => now()->subHour(),
            'waktu_selesai' => now()->subMinutes(30),
            'total_energi_kwh' => 5,
            'status' => 'Gagal',
            'soc_awal' => 20,
            'soc_akhir' => 30,
        ]);

        $method = MetodePembayaran::create([
            'nama_metode' => 'Dompet Digital',
            'tipe_metode' => 'ewallet',
            'biaya_layanan' => 0,
            'status_metode' => 'Aktif',
        ]);

        $payment = Payment::create([
            'id_session' => $session->id_session,
            'id_metode' => $method->id_metode,
            'jenis_pembayaran' => 'charging',
            'total_bayar' => 14500,
            'status_pembayaran' => 'Sukses',
            'waktu_pembayaran' => now()->subMinutes(30),
        ]);

        $errorLog = ErrorLog::create([
            'id_charger' => $charger->id_charger,
            'id_session' => $session->id_session,
            'id_user' => $driver->id_user,
            'jenis_error' => 'Gangguan dilaporkan driver',
            'desk_mslh' => 'Simulasi gangguan',
            'waktu_terjadi' => now()->subMinutes(30),
            'status_tanganan' => 'Selesai',
        ]);

        $this->loginAs($operator);

        $this->deleteJson("/api/operator/delports/{$port->id_port}")->assertOk();

        $this->deleteJson("/api/operator/delchargers/{$charger->id_charger}")
            ->assertOk()
            ->assertJsonPath('message', 'Mesin charger berhasil dihapus.');

        $this->assertDatabaseMissing('charger', ['id_charger' => $charger->id_charger]);
        $this->assertDatabaseMissing('error_log', ['id_log' => $errorLog->id_log]);
        $this->assertDatabaseMissing('charging_session', ['id_session' => $session->id_session]);
        $this->assertDatabaseHas('payment', [
            'id_payment' => $payment->id_payment,
            'id_session' => null,
        ]);
    }
}
