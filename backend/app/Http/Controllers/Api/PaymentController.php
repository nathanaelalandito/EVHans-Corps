<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Port;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Menyediakan riwayat dan rincian pembayaran milik pengemudi. */
class PaymentController extends Controller
{
    /** Mengambil riwayat pembayaran milik pengguna yang sedang login. */
    public function history(Request $request): JsonResponse
    {
        $payments = Payment::with([
            'method',
            'session.charger.location',
            'session.port',
            'session.vehicle',
            'session.tarif',
            'topup.wallet',
        ])
            ->where($this->ownedBy($request->user()->id_user))
            ->latest('waktu_pembayaran')
            ->limit(15)
            ->get()
            ->map(fn (Payment $payment) => $this->presentSummary($payment))
            ->values();

        return response()->json(['data' => $payments]);
    }

    /** Menampilkan detail transaksi setelah memastikan transaksi milik pengguna. */
    public function show(Request $request, Payment $payment): JsonResponse
    {
        $payment = Payment::with([
            'method',
            'session.charger.location',
            'session.port',
            'session.vehicle',
            'session.tarif',
            'topup.wallet',
        ])
            ->whereKey($payment->id_payment)
            ->where($this->ownedBy($request->user()->id_user))
            ->first();

        if (! $payment) {
            throw (new ModelNotFoundException)->setModel(Payment::class, [$payment?->id_payment]);
        }

        return response()->json(['data' => $this->presentDetail($payment)]);
    }

    /** Membatasi query pembayaran ke sesi yang dimiliki pengemudi tertentu. */
    private function ownedBy(string $idUser): \Closure
    {
        return function (Builder $query) use ($idUser): void {
            $query
                ->whereHas('session', fn (Builder $session) => $session->where('id_user', $idUser))
                ->orWhereHas('topup.wallet', fn (Builder $wallet) => $wallet->where('id_user', $idUser));
        };
    }

    /** Menyusun data singkat transaksi untuk daftar riwayat. */
    private function presentSummary(Payment $payment): array
    {
        if ($payment->jenis_pembayaran === 'topup') {
            return [
                'id_payment' => $payment->id_payment,
                'id_session' => null,
                'jenis_pembayaran' => 'topup',
                'judul' => 'Top Up Dompet Digital',
                'nama_lokasi' => 'Top Up Dompet Digital',
                'tanggal' => $payment->waktu_pembayaran?->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i'),
                'energi_kwh' => null,
                'total' => $payment->total_bayar,
                'status' => $this->paymentStatusLabel($payment->status_pembayaran),
                'status_pembayaran' => $payment->status_pembayaran,
                'metode_pembayaran' => $payment->method?->nama_metode,
            ];
        }

        $session = $payment->session;

        return [
            'id_payment' => $payment->id_payment,
            'id_session' => $session?->id_session,
            'jenis_pembayaran' => 'charging',
            'judul' => $session?->charger?->location?->nama_lokasi ?? 'Charging EV',
            'nama_lokasi' => $session?->charger?->location?->nama_lokasi ?? 'Charging EV',
            'tanggal' => $payment->waktu_pembayaran?->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i'),
            'energi_kwh' => $session ? (float) $session->total_energi_kwh : null,
            'total' => $payment->total_bayar,
            'status' => $this->sessionStatusLabel($session?->status, $payment->status_pembayaran),
            'status_pembayaran' => $payment->status_pembayaran,
            'metode_pembayaran' => $payment->method?->nama_metode,
        ];
    }

    /** Menyusun rincian pembayaran dan sesi untuk tampilan invoice. */
    private function presentDetail(Payment $payment): array
    {
        if ($payment->jenis_pembayaran === 'topup') {
            return [
                'id_payment' => $payment->id_payment,
                'jenis_pembayaran' => 'topup',
                'nama_lokasi' => 'Top Up Dompet Digital',
                'kode_station' => null,
                'kode_charger' => '-',
                'nominal' => (int) ($payment->topup?->nominal ?? 0),
                'biaya_layanan' => (int) ($payment->topup?->biaya_layanan ?? 0),
                'total_dibayar' => (int) $payment->total_bayar,
                'metode_pembayaran' => $payment->method?->nama_metode,
                'biaya_aktual' => $payment->total_bayar,
                'jumlah_hold' => 0,
                'selisih_dikembalikan' => 0,
                'status' => $this->paymentStatusLabel($payment->status_pembayaran),
                'status_topup' => $payment->topup?->status_topup,
                'status_pembayaran' => $payment->status_pembayaran,
                'referensi_gateway' => $payment->topup?->referensi ?? $payment->referensi_gateway,
                'waktu_topup' => $payment->topup?->waktu_topup?->toISOString(),
                'waktu_pembayaran' => $payment->waktu_pembayaran?->toISOString(),
            ];
        }

        $session = $payment->session;
        $actualKwh = $session ? (float) $session->total_energi_kwh : 0;
        $costBreakdown = $session
            ? $session->tarif->costFor($actualKwh, (float) ($session->port?->daya_maks_kw ?? $session->charger?->kap_tot_kw ?? 1))
            : null;

        return [
            'id_payment' => $payment->id_payment,
            'id_session' => $session?->id_session,
            'jenis_pembayaran' => 'charging',
            'nama_lokasi' => $session?->charger?->location?->nama_lokasi ?? 'Charging EV',
            'kode_station' => $session?->charger?->location?->kode_station,
            'alamat' => $session?->charger?->location?->alamat,
            'kode_charger' => $session?->charger?->kode_perangkat,
            'nomor_port' => $session?->port?->nomor_port,
            'tipe_konektor_port' => $session?->port
                ? (Port::CONNECTOR_LABELS[$session->port->tipe_konektor] ?? $session->port->tipe_konektor)
                : null,
            'kendaraan' => $session ? [
                'nama' => "{$session->vehicle->merek} {$session->vehicle->model}",
                'nomor_polisi' => $session->vehicle->nomor_polisi,
                'tipe_konektor' => Port::CONNECTOR_LABELS[$session->vehicle->tipe_konektor] ?? $session->vehicle->tipe_konektor,
            ] : null,
            'energi_kwh' => $session ? (float) $session->total_energi_kwh : null,
            'durasi_detik' => $session?->durasiAktualDetik(),
            'tarif_per_kwh' => $session?->tarif?->harga_per_kwh,
            'biaya_charging' => $session ? ($costBreakdown['biaya_charging'] ?? null) : null,
            'biaya_parkir' => $session ? ($costBreakdown['biaya_parkir'] ?? null) : null,
            'biaya_energi' => $session ? ($costBreakdown['biaya_charging'] ?? null) : null,
            'biaya_parkir_flat' => $session ? ($costBreakdown['biaya_parkir'] ?? null) : null,
            'biaya_aktual' => $payment->total_bayar,
            'total_dibayar' => $payment->total_bayar,
            'saldo_hold' => $session?->saldo_hold,
            'jumlah_hold' => $session?->saldo_hold,
            'selisih_dikembalikan' => $session
                ? max(0, (int) $session->saldo_hold - (int) $payment->total_bayar)
                : null,
            'metode_pembayaran' => $payment->method?->nama_metode,
            'sumber_pembayaran' => 'Dompet Digital',
            'status' => $this->sessionStatusLabel($session?->status, $payment->status_pembayaran),
            'status_pembayaran' => $payment->status_pembayaran,
            'total_jeda_detik' => $session ? (int) ($session->total_jeda_detik ?? 0) : null,
            'pernah_dijeda' => $session ? (int) ($session->total_jeda_detik ?? 0) > 0 : false,
            'keterangan_jeda' => $session && (int) ($session->total_jeda_detik ?? 0) > 0
                ? 'Sesi pernah dijeda selama '.(int) $session->total_jeda_detik.' detik.'
                : null,
            'referensi_gateway' => $payment->referensi_gateway,
            'waktu_mulai' => $session?->waktu_mulai?->toISOString(),
            'waktu_selesai' => $session?->waktu_selesai?->toISOString(),
            'waktu_pembayaran' => $payment->waktu_pembayaran?->toISOString(),
        ];
    }

    /** Mengubah kode status transaksi menjadi label yang ditampilkan ke pengguna. */
    private function paymentStatusLabel(string $status): string
    {
        return match (strtolower($status)) {
            'pending' => 'Pending',
            'sukses' => 'Sukses',
            'gagal' => 'Gagal',
            default => ucfirst($status),
        };
    }

    /** Memakai status sesi agar charging gagal tetap tampil gagal pada riwayat. */
    private function sessionStatusLabel(?string $sessionStatus, string $paymentStatus): string
    {
        if ($sessionStatus === null) {
            return $this->paymentStatusLabel($paymentStatus);
        }

        return match (strtolower($sessionStatus)) {
            'pending' => 'Estimasi',
            'berlangsung' => 'Berjalan',
            'selesai' => 'Selesai',
            'dibatalkan' => 'Terhenti',
            'gagal' => 'Gagal',
            default => ucfirst($sessionStatus),
        };
    }
}
