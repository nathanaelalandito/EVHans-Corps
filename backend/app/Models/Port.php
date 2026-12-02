<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** Model konektor fisik pada charger beserta tipe, daya, dan status penggunaannya. */
class Port extends Model
{
    use HasFactory;

    protected $table = 'ports';

    protected $primaryKey = 'id_port';

    protected $fillable = [
        'id_charger',
        'nomor_port',
        'tipe_konektor',
        'tipe_charging',
        'daya_maks_kw',
        'status_port',
    ];

    protected $casts = [
        'daya_maks_kw' => 'float',
    ];

    public const CONNECTOR_LABELS = [
        'type_2' => 'Type 2',
        'ccs2' => 'CCS2',
        'chademo' => 'CHAdeMO',
        'gbt' => 'GB/T',
    ];

    /** Nilai enum `status_port`. */
    public const AVAILABLE = 'Available';

    public const CHARGING = 'Charging';

    // Relasi: Banyak Port milik 1 Charger
    /** Unit charger induk tempat port ini terpasang. */
    public function charger()
    {
        return $this->belongsTo(Charger::class, 'id_charger', 'id_charger');
    }

    /** Sesi charging yang pernah memakai port ini. */
    public function sessions()
    {
        return $this->hasMany(ChargingSession::class, 'id_port', 'id_port');
    }

    /**
     * Samakan penulisan konektor: kendaraan menyimpan 'type_2' / 'ccs2',
     * seeder menyimpan hal yang sama, sedangkan form operator menyimpan label
     * ('Type 2', 'CCS2'). Semuanya dipetakan ke satu kunci, mis. 'type2', 'gbt'.
     */
    public static function connectorKey(?string $connector): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower((string) $connector));
    }

    /** Mengubah kode konektor tersimpan menjadi label yang mudah dibaca. */
    public function connectorLabel(): string
    {
        return self::CONNECTOR_LABELS[$this->tipe_konektor] ?? (string) $this->tipe_konektor;
    }

    /**
     * Menentukan nomor port berikutnya sesuai pola penamaan yang sudah dipakai:
     * "Port A" berlanjut menjadi "Port B", sedangkan "Port 1" berlanjut menjadi "Port 2".
     */
    public static function nextNumberFor(int $idCharger): string
    {
        $scheme = 'number';
        $maxNumber = 0;
        $maxLetter = '';

        $ports = static::where('id_charger', $idCharger)
            ->orderBy('id_port')
            ->pluck('nomor_port');

        foreach ($ports as $nomorPort) {
            $value = trim((string) $nomorPort);

            if (preg_match('/^Port\s+(\d+)$/i', $value, $matches)) {
                $scheme = 'number';
                $maxNumber = max($maxNumber, (int) $matches[1]);

                continue;
            }

            if (preg_match('/^Port\s+([A-Za-z]+)$/i', $value, $matches)) {
                $scheme = 'letter';
                $letter = strtoupper($matches[1]);
                $maxLetter = self::letterValue($letter) > self::letterValue($maxLetter) ? $letter : $maxLetter;
            }
        }

        if ($scheme === 'letter') {
            return 'Port '.self::letterFromValue(self::letterValue($maxLetter) + 1);
        }

        return 'Port '.($maxNumber + 1);
    }

    /** Mengubah urutan huruf (A, B, ..., Z, AA) menjadi nilai numerik. */
    private static function letterValue(string $letters): int
    {
        if ($letters === '') {
            return 0;
        }

        $value = 0;

        foreach (str_split($letters) as $letter) {
            $value = $value * 26 + (ord($letter) - 64);
        }

        return $value;
    }

    /** Mengubah nilai numerik menjadi urutan huruf (A, B, ..., Z, AA). */
    private static function letterFromValue(int $value): string
    {
        $letters = '';

        while ($value > 0) {
            $letters = chr(65 + (($value - 1) % 26)).$letters;
            $value = intdiv($value - 1, 26);
        }

        return $letters;
    }

    /** Apakah konektor port ini cocok dengan konektor kendaraan? */
    public function matchesConnector(?string $vehicleConnector): bool
    {
        return self::connectorKey($this->tipe_konektor) === self::connectorKey($vehicleConnector);
    }

    /** Memeriksa apakah port dapat dipilih untuk sesi baru. */
    public function isAvailable(): bool
    {
        return strtolower((string) $this->status_port) === 'available';
    }
}
