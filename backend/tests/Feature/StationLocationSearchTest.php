<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StationLocationSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::forget('station-geocode:'.sha1(mb_strtolower('Jalan Contoh')));
        RateLimiter::clear('nominatim-geocode-global');
    }

    public function test_query_shorter_than_three_characters_after_trimming_is_rejected_without_geocoding(): void
    {
        Sanctum::actingAs($this->admin());
        Http::fake();

        $this->getJson('/api/operations/station-location-search?query=%20ab%20')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('query');

        Http::assertNothingSent();
    }

    public function test_repeated_search_is_rate_limited_even_when_the_result_is_cached(): void
    {
        Sanctum::actingAs($this->admin());
        Http::fake([
            'nominatim.openstreetmap.org/search*' => Http::response([
                ['display_name' => 'Jalan Contoh', 'lat' => '-7.8', 'lon' => '110.3'],
            ], 200),
        ]);

        $this->getJson('/api/operations/station-location-search?query=Jalan%20Contoh')
            ->assertOk()
            ->assertJsonPath('data.0.label', 'Jalan Contoh');

        $this->getJson('/api/operations/station-location-search?query=Jalan%20Contoh')
            ->assertStatus(429)
            ->assertJsonPath('message', 'Tunggu sebentar sebelum mencari lokasi lagi.');

        Http::assertSentCount(1);
    }

    private function admin(): User
    {
        return User::create([
            'id_user' => 'ADM0000000001',
            'email' => 'admin-location-search@test.ac.id',
            'password' => bcrypt('password'),
            'peran' => 'admin',
            'status_akun' => 'Aktif',
        ]);
    }
}
