<?php

namespace App\Services;

use App\Models\Charger;
use App\Models\Location;
use App\Models\Notifikasi;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class NotificationService
{
    public function notifySessionCompleted($session, int $actualCost, int $refund): void
    {
        $this->safeCreate($session->id_user, 'charging_selesai', 'Charging selesai', "Sesi charging selesai. Biaya aktual Rp{$actualCost}, sisa hold Rp{$refund} dikembalikan.", $session->id_session, 'charging_session', "session_completed:{$session->id_session}");
    }

    public function notifySessionStoppedByOperator($session, ?string $reason = null): void
    {
        $title = 'Sesi Charging Telah Dihentikan Operator';
        $message = $reason ? "Alasan: {$reason}." : 'Sesi dihentikan oleh operator.';

        $this->safeCreate($session->id_user, 'charging_dihentikan_operator', $title, $message, $session->id_session, 'charging_session', "session_stopped_by_operator:{$session->id_session}");
    }

    public function notifySessionFailed($session, string $status, int $actualCost, int $refund): void
    {
        $this->safeCreate($session->id_user, 'charging_gagal', "Charging {$status}", "Sesi charging {$status}. Biaya aktual Rp{$actualCost}, sisa hold Rp{$refund} dikembalikan.", $session->id_session, 'charging_session', "session_failed:{$session->id_session}:{$status}");
    }

    public function notifyTopupFailed(string $userId, $topup, string $reason): void
    {
        $this->safeCreate($userId, 'topup_gagal', 'Top up gagal', "Top up {$topup->referensi} gagal: {$reason}.", $topup->id_topup ?? null, 'topup', "topup_failed:{$topup->id_topup}:{$reason}");
    }

    public function notifyOperatorCreated(User $operator): void
    {
        $admins = User::where('peran', 'admin')->where('status_akun', 'Aktif')->pluck('id_user');

        foreach ($admins as $adminId) {
            $this->safeCreate(
                $adminId,
                'operator_baru',
                'Operator baru',
                "Operator {$operator->profile?->nama_lengkap} ({$operator->email}) ditambahkan.",
                $operator->id_user,
                'user',
                "operator_created:{$operator->id_user}:{$adminId}"
            );
        }
    }

    public function notifyStationCreated(Location $station): void
    {
        $admins = User::where('peran', 'admin')->where('status_akun', 'Aktif')->pluck('id_user');

        foreach ($admins as $adminId) {
            $this->safeCreate(
                $adminId,
                'station_baru',
                'Station baru',
                "Station {$station->kode_station} - {$station->nama_lokasi} ditambahkan.",
                $station->id_location,
                'location',
                "station_created:{$station->id_location}:{$adminId}"
            );
        }
    }

    public function notifyChargerIssue(Charger $charger, string $status, ?string $reason = null, array $driverIds = []): void
    {
        foreach ($this->chargerIssueRecipients($charger, $driverIds) as $userId) {
            $this->safeCreate(
                $userId,
                'charger_gangguan',
                'Gangguan charger',
                "Charger {$charger->kode_perangkat} berstatus {$status}.".($reason ? " Alasan: {$reason}." : ''),
                $charger->id_charger,
                'charger',
                "charger_issue:{$charger->id_charger}:{$status}:{$userId}"
            );
        }
    }

    /** Memberi tahu bahwa laporan Driver menunggu konfirmasi Operator tanpa menyatakan charger sudah rusak. */
    public function notifyChargerIssueReported(Charger $charger, string $sessionId, ?string $reason = null, array $driverIds = []): void
    {
        $message = "Laporan gangguan untuk charger {$charger->kode_perangkat} menunggu konfirmasi Operator. Status perangkat belum diubah.";
        if ($reason) {
            $message .= " Alasan laporan: {$reason}.";
        }

        foreach ($this->chargerIssueRecipients($charger, $driverIds) as $userId) {
            $this->safeCreate(
                $userId,
                'charger_gangguan',
                'Laporan gangguan menunggu konfirmasi',
                $message,
                $charger->id_charger,
                'charger',
                "charger_issue_report_pending:{$sessionId}:{$userId}"
            );
        }
    }

    /** Mengumpulkan admin, operator station, sesi aktif, dan pelapor untuk notifikasi charger. */
    private function chargerIssueRecipients(Charger $charger, array $driverIds)
    {
        $admins = User::where('peran', 'admin')->where('status_akun', 'Aktif')->pluck('id_user');
        $operatorIds = DB::table('station_operators')
            ->where('id_location', $charger->id_location)
            ->pluck('id_user');
        $activeDriverIds = DB::table('charging_session')
            ->where('id_charger', $charger->id_charger)
            ->where('status', 'Berlangsung')
            ->pluck('id_user');

        return collect($admins)
            ->merge($operatorIds)
            ->merge($activeDriverIds)
            ->merge($driverIds)
            ->unique();
    }

    private function safeCreate(?string $userId, string $type, string $title, string $message, $entityId, string $entityType, string $dedupKey): void
    {
        if (! $userId) {
            return;
        }

        try {
            Notifikasi::firstOrCreate(
                ['dedup_key' => $dedupKey],
                [
                    'id_user' => $userId,
                    'tipe' => $type,
                    'judul' => $title,
                    'pesan' => $message,
                    'id_entitas' => $entityId !== null ? (string) $entityId : null,
                    'tipe_entitas' => $entityType,
                ]
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal membuat notifikasi: '.$e->getMessage());
        }
    }
}
