<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StationPhotoValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_pdf_station_photo_is_rejected_with_clear_format_and_size_message(): void
    {
        $this->assertInvalidPhoto(UploadedFile::fake()->create('station.pdf', 100, 'application/pdf'));
    }

    public function test_jpg_station_photo_larger_than_two_mb_is_rejected_with_clear_message(): void
    {
        $this->assertInvalidPhoto(UploadedFile::fake()->create('station.jpg', 2049, 'image/jpeg'));
    }

    private function assertInvalidPhoto(UploadedFile $photo): void
    {
        $admin = User::create([
            'id_user' => 'ADM0000000001',
            'email' => 'admin-photo-test@example.test',
            'password' => bcrypt('password'),
            'peran' => 'admin',
            'status_akun' => 'Aktif',
        ]);
        $station = Location::create([
            'nama_lokasi' => 'Station Foto Test',
            'alamat' => 'Jl. Pengujian',
            'latitude' => -7.8,
            'longitude' => 110.3,
            'jam_buka' => '00:00',
            'jam_tutup' => '23:59',
            'status_loc' => 'Nonaktif',
        ]);
        Sanctum::actingAs($admin);

        $this->put("/api/operations/stations/{$station->id_location}", [
            'nama_lokasi' => 'Station Foto Test',
            'alamat' => 'Jl. Pengujian',
            'latitude' => '-7.8',
            'longitude' => '110.3',
            'jam_buka' => '00:00',
            'jam_tutup' => '23:59',
            'alasan' => 'Perbarui foto.',
            'foto' => $photo,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['foto'])
            ->assertJsonPath('errors.foto.0', 'Foto harus berformat JPG/PNG dan maksimal 2 MB.');
    }
}
