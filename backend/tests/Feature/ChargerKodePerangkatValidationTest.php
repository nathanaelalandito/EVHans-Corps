<?php

namespace Tests\Feature;

use App\Models\Charger;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChargerKodePerangkatValidationTest extends TestCase
{
    use RefreshDatabase;

    private Location $station;

    /** Membuat operator dengan penugasan satu station serta charger bawaan. */
    private function makeStationContext(): void
    {
        $operator = User::create([
            'id_user' => 'OPS0000000002',
            'email' => 'operator.kode@test.ac.id',
            'password' => bcrypt('password'),
            'peran' => 'operator',
            'status_akun' => 'Aktif',
        ]);

        $this->station = Location::create([
            'nama_lokasi' => 'Station Kode Unik',
            'alamat' => 'Jl. Kode Unik',
            'latitude' => -7.8,
            'longitude' => 110.36,
            'jam_buka' => '00:00',
            'jam_tutup' => '23:59',
            'status_loc' => 'Aktif',
        ]);

        DB::table('station_operators')->insert([
            'id_user' => $operator->id_user,
            'id_location' => $this->station->id_location,
        ]);

        Charger::create([
            'id_location' => $this->station->id_location,
            'kode_perangkat' => 'CHG-DUP-01',
            'merek_model' => 'Test',
            'kap_tot_kw' => 50,
            'status_mesin' => 'Active',
        ]);

        Sanctum::actingAs($operator);
    }

    private function createPayload(array $overrides = []): array
    {
        return array_merge([
            'kode_perangkat' => 'CHG-BARU-01',
            'merek_model' => 'Unit Baru',
            'kap_tot_kw' => 60,
            'alasan' => 'Menambah unit untuk pengujian.',
        ], $overrides);
    }

    public function test_creating_charger_with_duplicate_kode_perangkat_returns_indonesian_message(): void
    {
        $this->makeStationContext();

        $this->postJson("/api/operations/stations/{$this->station->id_location}/chargers", $this->createPayload([
            'kode_perangkat' => 'CHG-DUP-01',
        ]))
            ->assertUnprocessable()
            ->assertJsonPath('errors.kode_perangkat.0', 'Kode perangkat sudah dipakai oleh charger lain.')
            ->assertJsonPath('message', 'Kode perangkat sudah dipakai oleh charger lain.');

        $this->assertDatabaseCount('charger', 1);
    }

    public function test_updating_charger_with_duplicate_kode_perangkat_returns_indonesian_message(): void
    {
        $this->makeStationContext();

        $charger = Charger::where('kode_perangkat', 'CHG-DUP-01')->firstOrFail();
        Charger::create([
            'id_location' => $this->station->id_location,
            'kode_perangkat' => 'CHG-DUP-02',
            'merek_model' => 'Unit Lain',
            'kap_tot_kw' => 40,
            'status_mesin' => 'Active',
        ]);

        $this->putJson("/api/operations/chargers/{$charger->id_charger}", $this->createPayload([
            'kode_perangkat' => 'CHG-DUP-02',
        ]))
            ->assertUnprocessable()
            ->assertJsonPath('errors.kode_perangkat.0', 'Kode perangkat sudah dipakai oleh charger lain.')
            ->assertJsonPath('message', 'Kode perangkat sudah dipakai oleh charger lain.');
    }

    public function test_updating_charger_keeps_its_own_kode_perangkat_allowed(): void
    {
        $this->makeStationContext();

        $charger = Charger::where('kode_perangkat', 'CHG-DUP-01')->firstOrFail();

        $this->putJson("/api/operations/chargers/{$charger->id_charger}", $this->createPayload([
            'kode_perangkat' => 'CHG-DUP-01',
            'merek_model' => 'Unit Diperbarui',
        ]))
            ->assertOk();

        $this->assertDatabaseHas('charger', [
            'id_charger' => $charger->id_charger,
            'kode_perangkat' => 'CHG-DUP-01',
            'merek_model' => 'Unit Diperbarui',
        ]);
    }

    public function test_creating_charger_with_new_kode_perangkat_succeeds(): void
    {
        $this->makeStationContext();

        $this->postJson("/api/operations/stations/{$this->station->id_location}/chargers", $this->createPayload())
            ->assertCreated()
            ->assertJsonPath('message', 'Charger berhasil ditambahkan.');

        $this->assertDatabaseCount('charger', 2);
    }
}
