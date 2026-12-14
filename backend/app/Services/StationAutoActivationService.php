<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Location;
use App\Models\StationOperator;
use Illuminate\Support\Facades\DB;

/** Mengaktifkan station yang sebelumnya diminta aktif setelah semua prasyarat operasional siap. */
class StationAutoActivationService
{
    /** Aktifkan station bila minimal satu Operator aktif sudah ditugaskan. */
    public function activateIfReady(Location $location): bool
    {
        return DB::transaction(function () use ($location): bool {
            $station = Location::query()
                ->whereKey($location->id_location)
                ->lockForUpdate()
                ->first();

            if (! $station || ! $station->auto_activate_when_ready || $station->status_loc !== 'Nonaktif') {
                return false;
            }

            $hasActiveOperator = StationOperator::query()
                ->where('id_location', $station->id_location)
                ->whereHas('user', fn ($query) => $query->where('peran', 'operator')->where('status_akun', 'Aktif'))
                ->exists();
            if (! $hasActiveOperator) {
                return false;
            }

            $before = ['status_loc' => $station->status_loc];
            $station->update([
                'status_loc' => 'Aktif',
                'auto_activate_when_ready' => false,
            ]);

            AuditLog::create([
                'id_user' => $station->auto_activation_requested_by,
                'id_location' => $station->id_location,
                'aksi' => 'aktivasi_otomatis_station',
                'entitas' => 'station',
                'id_entitas' => (string) $station->id_location,
                'data_sebelum' => $before,
                'data_sesudah' => ['status_loc' => 'Aktif'],
                'alasan' => $station->auto_activation_reason ?: 'Sekurangnya satu Operator aktif telah ditugaskan ke station.',
            ]);

            $station->update([
                'auto_activation_requested_by' => null,
                'auto_activation_reason' => null,
            ]);

            return true;
        });
    }

    /** Memproses seluruh station yang menunggu Operator aktif ditugaskan atau diaktifkan kembali. */
    public function activateReadyStations(): int
    {
        $activated = 0;
        Location::query()
            ->where('auto_activate_when_ready', true)
            ->where('status_loc', 'Nonaktif')
            ->orderBy('id_location')
            ->chunkById(100, function ($stations) use (&$activated): void {
                foreach ($stations as $station) {
                    if ($this->activateIfReady($station)) {
                        $activated++;
                    }
                }
            }, 'id_location');

        return $activated;
    }
}
