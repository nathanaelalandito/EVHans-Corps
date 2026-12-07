<?php

return [
    // Jarak maksimum (meter) driver dari station agar boleh memulai sesi charging.
    // Radius default yang disepakati untuk prototipe: 1 km.
    'arrival_radius_m' => (int) env('CHARGING_ARRIVAL_RADIUS_M', 1000),
    'arrival_max_accuracy_m' => (int) env('CHARGING_ARRIVAL_MAX_ACCURACY_M', 150),
    'arrival_location_max_age_seconds' => (int) env('CHARGING_ARRIVAL_LOCATION_MAX_AGE_SECONDS', 30),

    // Set CHARGING_REQUIRE_ARRIVAL=false di .env HANYA untuk pengembangan
    // (mis. menguji dari laptop yang jauh dari station seeder).
    'require_arrival' => (bool) env('CHARGING_REQUIRE_ARRIVAL', true),

    // Kapasitas baterai (kWh) yang dipakai kalau data kendaraan belum punya
    // kolom `kapasitas_baterai_kwh`. Dipakai untuk membatasi pengisian maks. 100%.
    'default_battery_kwh' => (float) env('CHARGING_DEFAULT_BATTERY_KWH', 50),

    // Batas maksimum jeda sesi charging (detik). Setelah lewat, sesi otomatis dilanjutkan.
    'pause_max_seconds' => (int) env('CHARGING_PAUSE_MAX_SECONDS', 300),

    // SIMULASI pengisian (sementara, sampai data asli dari Perangkat Charger ada).
    // Energi dihitung dari lama sesi berjalan: daya port (kW) x waktu x kecepatan.
    // 60 = 1 menit nyata dianggap 1 jam charging. Set 1 untuk waktu nyata.
    'simulation_speed' => (float) env('CHARGING_SIMULATION_SPEED', 60),
];
