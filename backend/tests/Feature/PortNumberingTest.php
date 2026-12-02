<?php

namespace Tests\Feature;

use App\Models\Charger;
use App\Models\Location;
use App\Models\Port;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PortNumberingTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: User, 1: Charger} */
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
            'kode_perangkat' => 'CHG-PORT-NUMBER',
            'merek_model' => 'Test',
            'kap_tot_kw' => 50,
            'status_mesin' => 'Active',
        ]);

        Sanctum::actingAs($operator);

        return [$operator, $charger];
    }

    private function createPortPayload(array $overrides = []): array
    {
        return array_merge([
            'tipe_konektor' => 'CCS2',
            'tipe_charging' => 'DC',
            'daya_maks_kw' => 50,
            'alasan' => 'Menambah port untuk pengujian.',
        ], $overrides);
    }

    public function test_new_port_number_is_generated_and_ignores_manual_input(): void
    {
        [, $charger] = $this->makeOperatorChargerContext();

        $this->postJson("/api/operations/chargers/{$charger->id_charger}/ports", $this->createPortPayload([
            'nomor_port' => 'Port 99',
        ]))
            ->assertCreated()
            ->assertJsonPath('data.nomor_port', 'Port 1');

        $this->assertDatabaseHas('ports', [
            'id_charger' => $charger->id_charger,
            'nomor_port' => 'Port 1',
        ]);
    }

    public function test_next_number_continues_from_highest_existing_number_after_middle_port_deleted(): void
    {
        [, $charger] = $this->makeOperatorChargerContext();

        foreach (range(1, 3) as $expected) {
            $this->postJson("/api/operations/chargers/{$charger->id_charger}/ports", $this->createPortPayload())
                ->assertCreated()
                ->assertJsonPath('data.nomor_port', "Port {$expected}");
        }

        DB::table('ports')
            ->where('id_charger', $charger->id_charger)
            ->where('nomor_port', 'Port 2')
            ->delete();

        $this->postJson("/api/operations/chargers/{$charger->id_charger}/ports", $this->createPortPayload())
            ->assertCreated()
            ->assertJsonPath('data.nomor_port', 'Port 4');
    }

    public function test_port_number_cannot_be_changed_manually_on_update(): void
    {
        [, $charger] = $this->makeOperatorChargerContext();

        $portId = $this->postJson("/api/operations/chargers/{$charger->id_charger}/ports", $this->createPortPayload())
            ->assertCreated()
            ->json('data.id_port');

        $this->putJson("/api/operations/ports/{$portId}", [
            'nomor_port' => 'Port 99',
            'tipe_konektor' => 'CHAdeMO',
            'alasan' => 'Mengubah konektor port.',
        ])->assertOk();

        $this->assertDatabaseHas('ports', [
            'id_port' => $portId,
            'nomor_port' => 'Port 1',
            'tipe_konektor' => 'CHAdeMO',
        ]);
    }

    public function test_next_number_uses_custom_legacy_numeric_name_as_baseline(): void
    {
        [, $charger] = $this->makeOperatorChargerContext();

        Port::create([
            'id_charger' => $charger->id_charger,
            'nomor_port' => 'Port 7',
            'tipe_konektor' => 'CCS2',
            'tipe_charging' => 'DC',
            'daya_maks_kw' => 50,
            'status_port' => 'Available',
        ]);

        $this->postJson("/api/operations/chargers/{$charger->id_charger}/ports", $this->createPortPayload())
            ->assertCreated()
            ->assertJsonPath('data.nomor_port', 'Port 8');
    }

    public function test_next_number_continues_alphabetically_when_ports_use_letters(): void
    {
        [, $charger] = $this->makeOperatorChargerContext();

        foreach (['A', 'B'] as $letter) {
            Port::create([
                'id_charger' => $charger->id_charger,
                'nomor_port' => "Port {$letter}",
                'tipe_konektor' => 'CCS2',
                'tipe_charging' => 'DC',
                'daya_maks_kw' => 50,
                'status_port' => 'Available',
            ]);
        }

        $this->postJson("/api/operations/chargers/{$charger->id_charger}/ports", $this->createPortPayload())
            ->assertCreated()
            ->assertJsonPath('data.nomor_port', 'Port C');
    }

    public function test_alphabetical_numbering_wraps_after_z(): void
    {
        [, $charger] = $this->makeOperatorChargerContext();

        Port::create([
            'id_charger' => $charger->id_charger,
            'nomor_port' => 'Port Z',
            'tipe_konektor' => 'CCS2',
            'tipe_charging' => 'DC',
            'daya_maks_kw' => 50,
            'status_port' => 'Available',
        ]);

        $this->postJson("/api/operations/chargers/{$charger->id_charger}/ports", $this->createPortPayload())
            ->assertCreated()
            ->assertJsonPath('data.nomor_port', 'Port AA');
    }
}
