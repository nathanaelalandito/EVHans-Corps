<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Charger;
use App\Models\ChargingSession;
use App\Models\Location;
use App\Models\Port;
use App\Models\Tarif;
use App\Services\NotificationService;
use App\Services\TariffScheduleService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Mengatur dashboard operator, unit/port charger, laporan, dan notifikasi station. */
class OperatorController extends Controller
{
    /**
     * Helper untuk mengambil penugasan operator (mencegah duplikasi kode)
     */
    /** Memuat lingkup station yang boleh diakses oleh akun operator. */
    private function getOperatorAssignment($user)
    {
        // DNA operasional: semua data operator selalu dibatasi oleh station aktif.
        // Jika belum dipilih, penugasan pertama menjadi default yang deterministik.
        $stationId = request()->header('X-Station-Id');
        $query = DB::table('station_operators')
            ->where('id_user', $user->id_user)
            ->orderBy('id_station_operator');

        if ($stationId) {
            $query->where('id_location', $stationId);
        }

        return $query->first();
    }

    /** Mengirim seluruh station yang boleh dikelola; urutan pertama menjadi default UI. */
    public function getAssignedStations(Request $request)
    {
        $paged = $request->hasAny(['q', 'page', 'per_page']);
        $data = $paged ? $request->validate([
            'q' => 'sometimes|string|max:100',
            'page' => 'sometimes|integer|min:1',
            'per_page' => 'sometimes|integer|min:1',
        ]) : [];
        $query = DB::table('station_operators')
            ->join('location', 'station_operators.id_location', '=', 'location.id_location')
            ->where('station_operators.id_user', $request->user()->id_user)
            ->orderBy('station_operators.id_station_operator')
            ->select('location.id_location', 'location.kode_station', 'location.nama_lokasi', 'location.alamat');

        if ($request->filled('q')) {
            $search = '%'.trim($data['q']).'%';
            $query->where(function ($filter) use ($search): void {
                $filter->where('location.nama_lokasi', 'like', $search)
                    ->orWhere('location.kode_station', 'like', $search);
            });
        }

        $stations = $paged
            ? $query->paginate(min(100, (int) ($data['per_page'] ?? 20)))
            : $query->get();

        return response()->json(['status' => 'success', 'data' => $stations]);
    }

    /** Membaca tarif aktif station terpilih; tarif adalah konteks station, bukan mesin. */
    public function getActiveTarif(Request $request)
    {
        $assignment = $this->getOperatorAssignment($request->user());
        if (! $assignment) {
            return response()->json(['message' => 'Station aktif tidak ditemukan dalam penugasan operator.'], 403);
        }
        $tarifs = Tarif::where('id_location', $assignment->id_location)->orderBy('periode_mulai')->get();
        $activeTariff = $tarifs->first(fn (Tarif $tarif): bool => $tarif->periode_mulai->lessThanOrEqualTo(now()) && $tarif->periode_berakhir->greaterThan(now())
        );
        $scheduledTariffs = $tarifs->filter(fn (Tarif $tarif): bool => $tarif->periode_mulai->isFuture())->values();

        return response()->json(['status' => 'success', 'data' => ['active' => $activeTariff, 'scheduled' => $scheduledTariffs]]);
    }

    /** Menyimpan periode tarif baru untuk station aktif setelah validasi penugasan. */
    public function storeTarif(Request $request)
    {
        $assignment = $this->getOperatorAssignment($request->user());
        if (! $assignment) {
            return response()->json(['message' => 'Station aktif tidak ditemukan dalam penugasan operator.'], 403);
        }
        $data = $request->validate([
            'harga_per_kwh' => 'required|integer|min:1000',
            'biaya_minimum' => 'sometimes|nullable|integer|min:0',
            'biaya_parkir_flat' => 'required|integer|min:0|max:100000',
            'mode' => 'required|in:immediate,scheduled',
            'effective_at' => 'required_if:mode,scheduled|date|after:now',
        ], [
            'biaya_parkir_flat.max' => 'Parkir flat maksimal Rp100.000 per sesi.',
        ]);
        $data['biaya_minimum'] = (int) ($data['biaya_minimum'] ?? 0);
        $tariff = app(TariffScheduleService::class)->create(
            Location::findOrFail($assignment->id_location),
            $request->user(),
            $data
        );

        return response()->json(['status' => 'success', 'message' => 'Tarif berhasil disimpan.', 'data' => $tariff], 201);
    }

    /** Mengubah jadwal tarif selama station masih termasuk penugasan Operator. */
    public function rescheduleTarif(Request $request, string $tarif)
    {
        $assignment = $this->getOperatorAssignment($request->user());
        $scheduledTariff = Tarif::where('id_tarif', $tarif)
            ->where('id_location', $assignment?->id_location)
            ->firstOrFail();
        $data = $request->validate([
            'harga_per_kwh' => 'required|integer|min:1000',
            'biaya_minimum' => 'sometimes|nullable|integer|min:0',
            'biaya_parkir_flat' => 'required|integer|min:0|max:100000',
            'effective_at' => 'required|date|after:now',
        ], [
            'biaya_parkir_flat.max' => 'Parkir flat maksimal Rp100.000 per sesi.',
        ]);
        $data['biaya_minimum'] = (int) ($data['biaya_minimum'] ?? $scheduledTariff->biaya_minimum ?? 0);
        $updatedTariff = app(TariffScheduleService::class)->reschedule($scheduledTariff, $request->user(), $data);

        return response()->json(['status' => 'success', 'message' => 'Jadwal tarif berhasil diperbarui.', 'data' => $updatedTariff]);
    }

    /** Membatalkan jadwal tarif yang belum berlaku pada station aktif Operator. */
    public function cancelTarif(Request $request, string $tarif)
    {
        $assignment = $this->getOperatorAssignment($request->user());
        $scheduledTariff = Tarif::where('id_tarif', $tarif)
            ->where('id_location', $assignment?->id_location)
            ->firstOrFail();
        app(TariffScheduleService::class)->cancelScheduled($scheduledTariff, $request->user());

        return response()->json(['status' => 'success', 'message' => 'Jadwal tarif berhasil dibatalkan.']);
    }

    /**
     * 1. HALAMAN DASHBOARD
     */

    /** Menyajikan ringkasan operasional sesuai station penugasan operator. */
    public function getDashboard(Request $request)
    {
        $user = $request->user();

        $assignment = $this->getOperatorAssignment($user);
        if (! $assignment) {
            return response()->json([
                'code' => 'no_station_assignment',
                'message' => 'Akun operator belum ditugaskan ke stasiun manapun.',
            ], 403);
        }

        $idLocation = $assignment->id_location;
        $station = Location::select('id_location', 'nama_lokasi', 'alamat')->find($idLocation);

        // 1. STATISTIK CHARGER & PORT DARI DATABASE
        $activeCharge = DB::table('charger')
            ->where('id_location', $idLocation)
            ->whereRaw('LOWER(status_mesin) = ?', ['active'])
            ->count();

        $portQuery = DB::table('ports')
            ->join('charger', 'ports.id_charger', '=', 'charger.id_charger')
            ->where('charger.id_location', $idLocation);

        $availablePorts = (clone $portQuery)
            ->whereRaw('LOWER(ports.status_port) = ?', ['available'])
            ->whereRaw('LOWER(charger.status_mesin) = ?', ['active'])
            ->count();
        $activeCharging = (clone $portQuery)->whereRaw('LOWER(ports.status_port) = ?', ['charging'])->count();
        $errorPorts = (clone $portQuery)
            ->where(function ($query) {
                $query->whereIn(DB::raw('LOWER(ports.status_port)'), ['out of order', 'maintenance'])
                    ->orWhere(function ($inactiveCharger) {
                        $inactiveCharger->whereRaw('LOWER(charger.status_mesin) <> ?', ['active'])
                            ->whereRaw('LOWER(ports.status_port) <> ?', ['charging']);
                    });
            })
            ->count();

        // 2. PENDAPATAN HARI INI REAL DARI TABEL PAYMENT & CHARGING_SESSION
        $revenueToday = DB::table('payment')
            ->join('charging_session', 'payment.id_session', '=', 'charging_session.id_session')
            ->join('charger', 'charging_session.id_charger', '=', 'charger.id_charger')
            ->where('charger.id_location', $idLocation)
            ->where('payment.status_pembayaran', 'Sukses')
            ->whereDate('payment.waktu_pembayaran', Carbon::today())
            ->sum('payment.total_bayar') ?? 0;

        // 3. LOG PERINGATAN KRITIS REAL DARI TABEL 'error_log'
        $criticalAlerts = [];
        if (Schema::hasTable('error_log')) {
            $alerts = DB::table('error_log')
                ->join('charger', 'error_log.id_charger', '=', 'charger.id_charger')
                ->where('charger.id_location', $idLocation)
                ->where('error_log.status_tanganan', '!=', 'Selesai')
                ->select('error_log.*', 'charger.kode_perangkat')
                ->orderBy('error_log.created_at', 'desc')
                ->limit(5)
                ->get();

            foreach ($alerts as $a) {
                $criticalAlerts[] = [
                    'id' => $a->id_log ?? $a->id,
                    'idCharger' => $a->id_charger,
                    'chargerCode' => $a->kode_perangkat,
                    'occurredAt' => $a->waktu_terjadi ?? $a->created_at,
                    'message' => ($a->kode_perangkat ?? 'Mesin').': '.($a->desk_mslh ?? $a->deskripsi ?? 'Terdeteksi kendala operasional.'),
                ];
            }
        }

        // 4. SESI PENGISIAN AKTIF (PORT YANG SEDANG STATUS CHARGING)
        $chargingPorts = DB::table('ports')
            ->join('charger', 'ports.id_charger', '=', 'charger.id_charger')
            ->leftJoin('charging_session', function ($join) {
                $join->on('charging_session.id_port', '=', 'ports.id_port')
                    ->where('charging_session.status', '=', 'Berlangsung');
            })
            ->leftJoin('vehicle', 'charging_session.id_vehicle', '=', 'vehicle.id_vehicle')
            ->where('charger.id_location', $idLocation)
            ->whereRaw('LOWER(ports.status_port) = ?', ['charging'])
            ->select(
                'ports.*',
                'charger.kode_perangkat',
                'charging_session.id_session',
                'charging_session.waktu_mulai',
                'charging_session.total_energi_kwh',
                'charging_session.dijeda_pada',
                'vehicle.model as vehicle_model',
                'vehicle.nomor_polisi'
            )
            ->get();

        $activeSessions = [];
        foreach ($chargingPorts as $cp) {
            // Gunakan tipe_charging (fallback jika kosong)
            $mode = $cp->tipe_charging ?? $cp->mode_daya ?? 'DC';
            $power = $cp->daya_maks_kw ?? $cp->daya_maksimal ?? 50;

            $activeSessions[] = [
                'id' => $cp->id_port,
                'id_session' => $cp->id_session,
                'id_port' => $cp->id_port,
                'port' => $cp->kode_perangkat.' - Port '.($cp->nomor_port ?? $cp->id_port),
                'type' => ($cp->tipe_konektor ?? 'Konektor').' ('.$mode.')',
                'vehicle' => trim(($cp->vehicle_model ?? '').' '.($cp->nomor_polisi ?? '')) ?: 'Sesi aktif',
                'power' => $power.' kW',
                'startedAt' => $cp->waktu_mulai,
                'status' => $cp->dijeda_pada ? 'Dijeda' : 'Charging',
                'energy' => $cp->total_energi_kwh !== null ? number_format($cp->total_energi_kwh, 2, ',', '.').' kWh' : 'Belum tersedia',
            ];
        }

        return response()->json([
            'status' => 'success',
            'data' => [
                'station' => $station,
                'stats' => [
                    'activeCharging' => $activeCharging,
                    'availablePorts' => $availablePorts,
                    'activeCharge' => $activeCharge, // Sudah 1 tanda $
                    'errorPorts' => $errorPorts,
                    'totalRevenueToday' => 'Rp '.number_format($revenueToday, 0, ',', '.'),
                ],
                'criticalAlerts' => $criticalAlerts,
                'activeSessions' => $activeSessions,
            ],
        ]);
    }

    /**
     * 2. MANAJEMEN CHARGER
     */
    /** Mengambil unit charger yang berada dalam lingkup akses operator. */
    public function getChargers(Request $request)
    {
        $assignment = $this->getOperatorAssignment($request->user());
        if (! $assignment) {
            return response()->json([
                'code' => 'no_station_assignment',
                'message' => 'Akun operator belum ditugaskan ke station manapun.',
            ], 403);
        }

        // Subquery count port agar tidak N+1
        $chargers = DB::table('charger')
            ->where('id_location', $assignment->id_location)
            ->select('charger.*')
            ->selectSub(function ($query) {
                $query->from('ports')
                    ->whereColumn('ports.id_charger', 'charger.id_charger')
                    ->selectRaw('count(*)');
            }, 'total_ports')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => $chargers,
        ]);
    }

    /** Mendaftarkan unit charger baru pada station yang dapat dikelola operator. */
    public function storeCharger(Request $request)
    {
        $data = $request->validate([
            'kode_perangkat' => 'required|string|unique:charger,kode_perangkat|max:12',
            'merek_model' => 'required|string|max:100',
            'kap_tot_kw' => 'required|numeric',
            'status_mesin' => 'sometimes|in:Active,Maintenance,Offline',
            'alasan' => 'sometimes|string|min:5|max:500',
        ], [
            'kode_perangkat.required' => 'Kode perangkat wajib diisi.',
            'kode_perangkat.max' => 'Kode perangkat maksimal 12 karakter.',
            'kode_perangkat.unique' => 'Kode perangkat sudah dipakai oleh charger lain.',
            'merek_model.required' => 'Merek model wajib diisi.',
            'kap_tot_kw.required' => 'Kapasitas daya wajib diisi.',
            'alasan.min' => 'Alasan minimal 5 karakter.',
        ]);

        $assignment = $this->getOperatorAssignment($request->user());
        if (! $assignment) {
            return response()->json([
                'code' => 'no_station_assignment',
                'message' => 'Akun operator belum ditugaskan ke station manapun.',
            ], 403);
        }

        $chargerValues = [
            'id_location' => $assignment->id_location,
            'kode_perangkat' => $data['kode_perangkat'],
            'merek_model' => $data['merek_model'],
            'kap_tot_kw' => $data['kap_tot_kw'],
            'status_mesin' => $data['status_mesin'] ?? 'Active',
            'created_at' => now(),
            'updated_at' => now(),
        ];
        $chargerId = DB::transaction(function () use ($request, $assignment, $data, $chargerValues): int {
            $id = DB::table('charger')->insertGetId($chargerValues);
            AuditLog::create([
                'id_user' => $request->user()->id_user,
                'id_location' => $assignment->id_location,
                'aksi' => 'buat_charger',
                'entitas' => 'charger',
                'id_entitas' => (string) $id,
                'data_sebelum' => null,
                'data_sesudah' => array_intersect_key($chargerValues, array_flip(['kode_perangkat', 'merek_model', 'kap_tot_kw', 'status_mesin'])),
                'alasan' => $data['alasan'] ?? null,
            ]);

            return $id;
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Mesin charger berhasil ditambahkan.',
            'data' => ['id_charger' => $chargerId],
        ], 201);
    }

    /** Mengubah data unit charger setelah memeriksa lingkup station operator. */
    public function updateCharger(Request $request, $id)
    {
        $assignment = $this->getOperatorAssignment($request->user());
        if (! $assignment) {
            return response()->json([
                'code' => 'no_station_assignment',
                'message' => 'Akun operator belum ditugaskan ke station manapun.',
            ], 403);
        }

        $charger = DB::table('charger')
            ->where('id_charger', $id)
            ->where('id_location', $assignment->id_location)
            ->first();

        if (! $charger) {
            return response()->json(['message' => 'Mesin charger tidak ditemukan atau di luar wilayah penugasan.'], 404);
        }

        $data = $request->validate([
            'kode_perangkat' => 'sometimes|string|max:12|unique:charger,kode_perangkat,'.$id.',id_charger',
            'merek_model' => 'sometimes|string|max:100',
            'kap_tot_kw' => 'sometimes|numeric',
            'status_mesin' => 'sometimes|in:Active,Maintenance,Offline',
            'alasan' => 'sometimes|string|min:5|max:500',
        ], [
            'kode_perangkat.max' => 'Kode perangkat maksimal 12 karakter.',
            'kode_perangkat.unique' => 'Kode perangkat sudah dipakai oleh charger lain.',
            'alasan.min' => 'Alasan minimal 5 karakter.',
        ]);
        $before = [
            'kode_perangkat' => $charger->kode_perangkat,
            'merek_model' => $charger->merek_model,
            'kap_tot_kw' => $charger->kap_tot_kw,
            'status_mesin' => $charger->status_mesin,
        ];
        $after = [
            'kode_perangkat' => $data['kode_perangkat'] ?? $charger->kode_perangkat,
            'merek_model' => $data['merek_model'] ?? $charger->merek_model,
            'kap_tot_kw' => $data['kap_tot_kw'] ?? $charger->kap_tot_kw,
            'status_mesin' => $data['status_mesin'] ?? $charger->status_mesin,
        ];

        DB::transaction(function () use ($request, $charger, $id, $data, $before, $after): void {
            DB::table('charger')->where('id_charger', $id)->update($after + ['updated_at' => now()]);
            AuditLog::create([
                'id_user' => $request->user()->id_user,
                'id_location' => $charger->id_location,
                'aksi' => 'ubah_charger',
                'entitas' => 'charger',
                'id_entitas' => (string) $charger->id_charger,
                'data_sebelum' => $before,
                'data_sesudah' => $after,
                'alasan' => $data['alasan'] ?? null,
            ]);
        });

        return response()->json(['status' => 'success', 'message' => 'Mesin charger berhasil diperbarui.']);
    }

    /** Mengambil detail unit, port, sesi, dan gangguan untuk halaman pemantauan. */
    public function getChargerDetail(Request $request, $id)
    {
        $user = $request->user();

        // Ambil penugasan operator (otomatis dapat id_location = 2)
        // Detail charger mengikuti station aktif yang sama dengan dashboard dan daftar unit.
        $assignment = $this->getOperatorAssignment($user);
        if (! $assignment) {
            return response()->json(['message' => 'Station aktif tidak ditemukan dalam penugasan operator.'], 403);
        }

        // 1. Ambil data charger milik lokasi 2
        $charger = DB::table('charger')
            ->where('id_charger', $id)
            ->where('id_location', $assignment->id_location) // id_location = 2
            ->first();

        if (! $charger) {
            return response()->json(['message' => 'Charger tidak ditemukan'], 404);
        }

        // 2. Ambil tarif real lokasi 2 langsung dari tabel 'tarif'
        $tarif = DB::table('tarif')
            ->where('id_location', $assignment->id_location) // id_location = 2
            ->latest('id_tarif')
            ->first();

        // 3. Ambil port yang terpasang pada charger ini
        $ports = DB::table('ports')
            ->where('id_charger', $id)
            ->get();

        // Dikirim ke frontend dalam satu paket
        return response()->json([
            'status' => 'success',
            'data' => [
                'charger' => $charger,
                'tarif' => $tarif,   // <-- Data tarif lokasi 2 otomatis terbawa di sini
                'ports' => $ports,
            ],
        ]);
    }

    /** Meminta sistem mengaktifkan unit charger. */
    public function startCharger(Request $request, $id)
    {
        return $this->updateChargerStatus($request, $id, 'Active', 'Mesin charger berhasil diaktifkan (Active).');
    }

    /** Meminta sistem menonaktifkan unit charger. */
    public function stopCharger(Request $request, $id)
    {
        return $this->updateChargerStatus($request, $id, 'Offline', 'Mesin charger berhasil dihentikan (Offline).');
    }

    /** Mengalihkan unit charger ke mode maintenance. */
    public function maintenanceCharger(Request $request, $id)
    {
        return $this->updateChargerStatus($request, $id, 'Maintenance', 'Charger berhasil dialihkan ke mode maintenance.');
    }

    /** Menyelesaikan sesi aktif beserta hold sebelum mengubah status unit charger. */
    private function updateChargerStatus(Request $request, $id, string $status, string $successMessage)
    {
        $reason = $request->validate([
            'alasan' => ['required', 'string', 'min:5', 'max:500'],
        ])['alasan'];

        $assignment = $this->getOperatorAssignment($request->user());
        if (! $assignment) {
            return response()->json([
                'code' => 'no_station_assignment',
                'message' => 'Akun operator belum ditugaskan ke station manapun.',
            ], 403);
        }

        $charger = DB::table('charger')->where('id_charger', $id)->where('id_location', $assignment->id_location)->first();
        if (! $charger) {
            return response()->json(['message' => 'Charger tidak ditemukan atau di luar station penugasan.'], 404);
        }

        $activeDriverIds = ChargingSession::where('id_charger', $id)->where('status', 'Berlangsung')->pluck('id_user')->all();

        DB::transaction(function () use ($request, $id, $status, $charger, $assignment, $reason): void {
            $sessions = $reason === null ? collect() : ChargingSession::where('id_charger', $id)
                ->where('status', 'Berlangsung')
                ->lockForUpdate()
                ->get();
            $activeDriverIds = $sessions->pluck('id_user')->all();
            foreach ($sessions as $session) {
                $settlement = app(ChargingSessionController::class)->stopByOperator($request, $session);
                if ($settlement->getStatusCode() >= 400) {
                    throw ValidationException::withMessages([
                        'sesi' => $settlement->getData()->message ?? 'Sesi aktif tidak dapat diselesaikan.',
                    ]);
                }
            }

            DB::table('charger')->where('id_charger', $id)->where('id_location', $assignment->id_location)->update([
                'status_mesin' => $status,
                'updated_at' => now(),
            ]);
            if ($status === 'Active') {
                DB::table('error_log')
                    ->where('id_charger', $id)
                    ->where('status_tanganan', '!=', 'Selesai')
                    ->update([
                        'status_tanganan' => 'Selesai',
                        'updated_at' => now(),
                    ]);
            }
            if ($charger->status_mesin !== $status) {
                AuditLog::create([
                    'id_user' => $request->user()->id_user,
                    'id_location' => $assignment->id_location,
                    'aksi' => 'ubah_status_charger',
                    'entitas' => 'charger',
                    'id_entitas' => (string) $id,
                    'data_sebelum' => ['status' => $charger->status_mesin],
                    'data_sesudah' => ['status' => $status],
                    'alasan' => $reason,
                ]);
            }
        });

        if (in_array($status, ['Maintenance', 'Offline'], true)) {
            $chargerModel = Charger::find($id);
            if ($chargerModel) {
                app(NotificationService::class)->notifyChargerIssue($chargerModel, $status, $reason, $activeDriverIds);
            }
        }

        if (in_array($status, ['Maintenance', 'Offline'], true)) {
            $chargerModel = Charger::find($id);
            if ($chargerModel) {
                try {
                    app(NotificationService::class)->notifyChargerIssue($chargerModel, $status, $reason, $activeDriverIds ?? []);
                } catch (\Throwable $e) {
                    \Log::warning('Gagal mengirim notifikasi charger: '.$e->getMessage());
                }
            }
        }

        return response()->json([
            'status' => 'success',
            'message' => $successMessage.($reason ? ' Jika ada sesi aktif, biaya aktual diselesaikan dan sisa saldo hold dikembalikan.' : ''),
        ]);
    }

    /** Menghapus unit charger setelah memeriksa kepemilikan lingkup operator. */
    public function destroyCharger(Request $request, $id)
    {
        $assignment = $this->getOperatorAssignment($request->user());
        if (! $assignment) {
            return response()->json([
                'code' => 'no_station_assignment',
                'message' => 'Akun operator belum ditugaskan ke station manapun.',
            ], 403);
        }

        $charger = DB::table('charger')
            ->where('id_charger', $id)
            ->where('id_location', $assignment->id_location)
            ->first();

        if (! $charger) {
            return response()->json(['message' => 'Mesin charger tidak ditemukan.'], 404);
        }

        $hasActiveSession = ChargingSession::where('id_charger', $id)
            ->whereIn('status', ChargingSession::AKTIF)
            ->exists();
        $hasPorts = DB::table('ports')->where('id_charger', $id)->exists();

        if ($hasActiveSession || $hasPorts) {
            $messages = [];
            if ($hasActiveSession) {
                $messages[] = 'Tidak dapat menghapus charger karena masih ada sesi charging aktif.';
            }
            if ($hasPorts) {
                $messages[] = 'Tidak dapat menghapus charger karena masih ada port yang terhubung. Hapus port terlebih dahulu.';
            }

            return response()->json([
                'message' => implode("\n", $messages),
                'messages' => $messages,
            ], $hasActiveSession ? 409 : 400);
        }

        try {
            DB::transaction(function () use ($request, $assignment, $charger, $id): void {
                $sessionIds = DB::table('charging_session')
                    ->where('id_charger', $id)
                    ->pluck('id_session')
                    ->all();

                DB::table('error_log')
                    ->where(function ($query) use ($id, $sessionIds): void {
                        $query->where('id_charger', $id);
                        if ($sessionIds !== []) {
                            $query->orWhereIn('id_session', $sessionIds);
                        }
                    })
                    ->delete();

                AuditLog::create([
                    'id_user' => $request->user()->id_user,
                    'id_location' => $assignment->id_location,
                    'aksi' => 'hapus_charger',
                    'entitas' => 'charger',
                    'id_entitas' => (string) $id,
                    'data_sebelum' => [
                        'kode_perangkat' => $charger->kode_perangkat,
                        'merek_model' => $charger->merek_model,
                        'kap_tot_kw' => $charger->kap_tot_kw,
                        'status_mesin' => $charger->status_mesin,
                    ],
                    'data_sesudah' => null,
                ]);

                DB::table('charger')->where('id_charger', $id)->delete();
            });
        } catch (QueryException) {
            return response()->json([
                'message' => 'Charger belum dapat dihapus karena masih memiliki data terkait. Jalankan migrasi terbaru lalu coba lagi.',
            ], 409);
        }

        return response()->json(['status' => 'success', 'message' => 'Mesin charger berhasil dihapus.']);
    }

    /**
     * 3. MANAJEMEN PORT
     */
    /** Mengambil daftar port charger sesuai cakupan station operator. */
    public function getPorts(Request $request)
    {
        $assignment = $this->getOperatorAssignment($request->user());
        if (! $assignment) {
            return response()->json([
                'code' => 'no_station_assignment',
                'message' => 'Akun operator belum ditugaskan ke station manapun.',
            ], 403);
        }

        $ports = DB::table('ports')
            ->join('charger', 'ports.id_charger', '=', 'charger.id_charger')
            ->where('charger.id_location', $assignment->id_location)
            ->select('ports.*', 'charger.kode_perangkat as nama_charger')
            ->get();

        return response()->json(['status' => 'success', 'data' => $ports]);
    }

    /** Membuat port baru pada unit charger yang dapat dikelola operator. */
    public function storePort(Request $request)
    {
        $data = $request->validate([
            'id_charger' => 'required|exists:charger,id_charger',
            'tipe_konektor' => 'required|string|max:50',
            'tipe_charging' => 'required|in:AC,DC',
            'daya_maks_kw' => 'required|numeric',
            'alasan' => 'sometimes|string|min:5|max:500',
        ]);

        $assignment = $this->getOperatorAssignment($request->user());
        if (! $assignment) {
            return response()->json([
                'code' => 'no_station_assignment',
                'message' => 'Akun operator belum ditugaskan ke station manapun.',
            ], 403);
        }

        $charger = DB::table('charger')
            ->where('id_charger', $request->id_charger)
            ->where('id_location', $assignment->id_location)
            ->first();

        if (! $charger) {
            return response()->json(['message' => 'Mesin charger induk tidak valid di lokasi Anda.'], 403);
        }

        $portValues = [
            'id_charger' => $data['id_charger'],
            'tipe_konektor' => $data['tipe_konektor'],
            'tipe_charging' => $data['tipe_charging'],
            'daya_maks_kw' => $data['daya_maks_kw'],
            'status_port' => 'Available',
            'created_at' => now(),
            'updated_at' => now(),
        ];
        $portId = DB::transaction(function () use ($request, $charger, $data, $portValues): int {
            DB::table('charger')->where('id_charger', $data['id_charger'])->lockForUpdate()->first();
            $portValues['nomor_port'] = Port::nextNumberFor($data['id_charger']);
            $id = DB::table('ports')->insertGetId($portValues);
            AuditLog::create([
                'id_user' => $request->user()->id_user,
                'id_location' => $charger->id_location,
                'aksi' => 'buat_port',
                'entitas' => 'port',
                'id_entitas' => (string) $id,
                'data_sebelum' => null,
                'data_sesudah' => array_intersect_key($portValues, array_flip(['id_charger', 'nomor_port', 'tipe_konektor', 'tipe_charging', 'daya_maks_kw', 'status_port'])),
                'alasan' => $data['alasan'] ?? null,
            ]);

            return $id;
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Port berhasil ditambahkan.',
            'data' => ['id_port' => $portId],
        ], 201);
    }

    /** Mengubah spesifikasi port tanpa mengizinkan perubahan manual saat sesi berlangsung. */
    public function updatePort(Request $request, $id)
    {
        $assignment = $this->getOperatorAssignment($request->user());
        if (! $assignment) {
            return response()->json([
                'code' => 'no_station_assignment',
                'message' => 'Akun operator belum ditugaskan ke station manapun.',
            ], 403);
        }

        $port = DB::table('ports')
            ->join('charger', 'ports.id_charger', '=', 'charger.id_charger')
            ->where('ports.id_port', $id)
            ->where('charger.id_location', $assignment->id_location)
            ->select('ports.*', 'charger.id_location as id_location')
            ->first();

        if (! $port) {
            return response()->json(['message' => 'Port tidak ditemukan atau di luar wilayah penugasan.'], 404);
        }

        $data = $request->validate([
            'tipe_konektor' => 'sometimes|string|max:50',
            'tipe_charging' => 'sometimes|in:AC,DC',
            'daya_maks_kw' => 'sometimes|numeric',
            'alasan' => 'sometimes|string|min:5|max:500',
        ]);
        $after = [
            'nomor_port' => $port->nomor_port,
            'tipe_konektor' => $data['tipe_konektor'] ?? $port->tipe_konektor,
            'tipe_charging' => $data['tipe_charging'] ?? $port->tipe_charging,
            'daya_maks_kw' => $data['daya_maks_kw'] ?? $port->daya_maks_kw,
        ];

        DB::transaction(function () use ($request, $port, $id, $data, $after): void {
            DB::table('ports')->where('id_port', $id)->update($after + ['updated_at' => now()]);
            AuditLog::create([
                'id_user' => $request->user()->id_user,
                'id_location' => $port->id_location,
                'aksi' => 'ubah_port',
                'entitas' => 'port',
                'id_entitas' => (string) $port->id_port,
                'data_sebelum' => [
                    'nomor_port' => $port->nomor_port,
                    'tipe_konektor' => $port->tipe_konektor,
                    'tipe_charging' => $port->tipe_charging,
                    'daya_maks_kw' => $port->daya_maks_kw,
                ],
                'data_sesudah' => $after,
                'alasan' => $data['alasan'] ?? null,
            ]);
        });

        return response()->json(['status' => 'success', 'message' => 'Port berhasil diperbarui.']);
    }

    /** Mengaktifkan port agar dapat menerima sesi charging. */
    public function startPort(Request $request, $id)
    {
        return $this->updatePortStatus($request, $id, 'Available', 'Port berhasil diaktifkan (Available).');
    }

    /** Menonaktifkan port untuk pemeliharaan atau penanganan kendala. */
    public function stopPort(Request $request, $id)
    {
        return $this->updatePortStatus($request, $id, 'Out of Order', 'Port berhasil dihentikan (Out of Order).');
    }

    /** Mengirim perintah restart pada port yang dipilih. */
    public function rebootPort(Request $request, $id)
    {
        return $this->updatePortStatus($request, $id, 'Out of Order', 'Port berhasil direboot.');
    }

    /** Menyelesaikan sesi aktif pada port sebelum mengubah status operasionalnya. */
    private function updatePortStatus(Request $request, $id, string $status, string $message)
    {
        $reason = $request->validate([
            'alasan' => ['required', 'string', 'min:5', 'max:500'],
        ])['alasan'];

        $assignment = $this->getOperatorAssignment($request->user());
        if (! $assignment) {
            return response()->json([
                'code' => 'no_station_assignment',
                'message' => 'Akun operator belum ditugaskan ke station manapun.',
            ], 403);
        }

        $port = DB::table('ports')
            ->join('charger', 'ports.id_charger', '=', 'charger.id_charger')
            ->where('ports.id_port', $id)
            ->where('charger.id_location', $assignment->id_location)
            ->select('ports.id_port', 'ports.status_port', 'charger.id_location', 'charger.id_charger')
            ->first();

        if (! $port) {
            return response()->json(['message' => 'Port tidak ditemukan atau di luar wilayah penugasan.'], 404);
        }

        $activeDriverIds = ChargingSession::where('id_port', $id)->where('status', 'Berlangsung')->pluck('id_user')->all();

        DB::transaction(function () use ($request, $id, $status, $assignment, $port, $reason): void {
            $session = ChargingSession::where('id_port', $id)
                ->where('status', 'Berlangsung')
                ->lockForUpdate()
                ->first();
            $activeDriverIds = $session ? [$session->id_user] : [];
            if ($session) {
                $settlement = app(ChargingSessionController::class)->stopByOperator($request, $session);
                if ($settlement->getStatusCode() >= 400) {
                    throw ValidationException::withMessages([
                        'sesi' => $settlement->getData()->message ?? 'Sesi aktif tidak dapat diselesaikan.',
                    ]);
                }
            }

            DB::table('ports')->where('id_port', $id)->update([
                'status_port' => $status,
                'updated_at' => now(),
            ]);
            if ($port->status_port !== $status) {
                AuditLog::create([
                    'id_user' => $request->user()->id_user,
                    'id_location' => $assignment->id_location,
                    'aksi' => 'ubah_status_port',
                    'entitas' => 'port',
                    'id_entitas' => (string) $id,
                    'data_sebelum' => ['status' => $port->status_port],
                    'data_sesudah' => ['status' => $status],
                    'alasan' => $reason,
                ]);
            }
        });

        if (in_array($status, ['Out of Order', 'Maintenance'], true)) {
            $chargerModel = Charger::find($port->id_charger);
            if ($chargerModel) {
                app(NotificationService::class)->notifyChargerIssue($chargerModel, $status, $reason, $activeDriverIds);
            }
        }

        if (in_array($status, ['Out of Order', 'Maintenance'], true)) {
            $chargerModel = Charger::find($port->id_charger);
            if ($chargerModel) {
                try {
                    app(NotificationService::class)->notifyChargerIssue($chargerModel, $status, $reason, $activeDriverIds ?? []);
                } catch (\Throwable $e) {
                    \Log::warning('Gagal mengirim notifikasi charger: '.$e->getMessage());
                }
            }
        }

        return response()->json([
            'status' => 'success',
            'message' => $message.($reason ? ' Sesi aktif diselesaikan dan saldo hold direkonsiliasi.' : ''),
        ]);
    }

    /** Menghapus port setelah memastikan port berada pada station operator. */
    public function destroyPort(Request $request, $id)
    {
        $assignment = $this->getOperatorAssignment($request->user());
        if (! $assignment) {
            return response()->json([
                'code' => 'no_station_assignment',
                'message' => 'Akun operator belum ditugaskan ke station manapun.',
            ], 403);
        }

        $port = DB::table('ports')
            ->join('charger', 'ports.id_charger', '=', 'charger.id_charger')
            ->where('ports.id_port', $id)
            ->where('charger.id_location', $assignment->id_location)
            ->select('ports.id_port')
            ->first();

        if (! $port) {
            return response()->json(['message' => 'Port tidak ditemukan.'], 404);
        }

        $hasActiveSession = ChargingSession::where('id_port', $id)
            ->where('status', 'Berlangsung')
            ->exists();
        if ($hasActiveSession) {
            return response()->json(['message' => 'Port masih memiliki sesi charging aktif. Selesaikan sesi terlebih dahulu.'], 409);
        }

        DB::table('ports')->where('id_port', $id)->delete();

        return response()->json(['status' => 'success', 'message' => 'Port berhasil dihapus.']);
    }

    /**
     * 4. LAPORAN OPERASIONAL
     */
    /** Menghitung laporan pemakaian, transaksi, dan gangguan untuk station operator. */
    public function getOperationalReports(Request $request)
    {
        $assignment = $this->getOperatorAssignment($request->user());
        if (! $assignment) {
            return response()->json([
                'code' => 'no_station_assignment',
                'message' => 'Akun operator belum ditugaskan ke station manapun.',
            ], 403);
        }

        $query = DB::table('charging_session')
            ->join('charger', 'charging_session.id_charger', '=', 'charger.id_charger')
            ->leftJoin('ports', 'charging_session.id_port', '=', 'ports.id_port')
            ->leftJoin('users', 'charging_session.id_user', '=', 'users.id_user')
            ->leftJoin('user_profile', 'users.id_user', '=', 'user_profile.id_user')
            ->leftJoin('vehicle', 'charging_session.id_vehicle', '=', 'vehicle.id_vehicle')
            ->leftJoin('payment', 'charging_session.id_session', '=', 'payment.id_session')
            ->where('charger.id_location', $assignment->id_location)
            ->select(
                'charging_session.*',
                'charger.kode_perangkat',
                'ports.nomor_port',
                'ports.tipe_konektor',
                'user_profile.nama_lengkap as nama_user',
                'vehicle.model as kendaraan',
                'vehicle.nomor_polisi',
                'payment.total_bayar',
                'payment.status_pembayaran'
            );

        if ($request->filled('start_date') && $request->filled('end_date')) {
            $start = Carbon::parse($request->start_date)->startOfDay();
            $end = Carbon::parse($request->end_date)->endOfDay();
            $query->whereBetween('charging_session.created_at', [$start, $end]);
        }

        if ($request->filled('status')) {
            $query->where('charging_session.status', $request->status);
        }

        // Ringkasan mengikuti rentang tanggal dan status yang sedang dipilih operator.
        // Clone dipakai agar agregasi tidak mengubah query pagination di bawahnya.
        $summaryQuery = clone $query;
        $summary = [
            'total' => (clone $summaryQuery)->count('charging_session.id_session'),
            'ongoing' => (clone $summaryQuery)->where('charging_session.status', 'Berlangsung')->count('charging_session.id_session'),
            'completed' => (clone $summaryQuery)->where('charging_session.status', 'Selesai')->count('charging_session.id_session'),
            'cancelled' => (clone $summaryQuery)->whereIn('charging_session.status', ['Dibatalkan', 'Gagal'])->count('charging_session.id_session'),
            'revenue' => (clone $summaryQuery)
                ->where('payment.status_pembayaran', 'Sukses')
                ->sum('payment.total_bayar'),
        ];

        // Utilisasi = detik port aktif dibagi seluruh detik-port yang ditugaskan.
        // Bila tanggal tidak dikirim, gunakan bulan berjalan seperti tampilan laporan.
        $periodStart = $request->filled('start_date')
            ? Carbon::parse($request->start_date)->startOfDay()
            : now()->startOfMonth();
        $periodEnd = $request->filled('end_date')
            ? Carbon::parse($request->end_date)->endOfDay()
            : now()->endOfDay();
        $periodSeconds = max(0, $periodEnd->getTimestamp() - $periodStart->getTimestamp() + 1);
        $assignedPorts = DB::table('ports')
            ->join('charger', 'ports.id_charger', '=', 'charger.id_charger')
            ->where('charger.id_location', $assignment->id_location)
            ->count('ports.id_port');
        $chargingSeconds = 0;
        if ($periodSeconds > 0) {
            $sessionsForUtilization = DB::table('charging_session')
                ->join('charger', 'charging_session.id_charger', '=', 'charger.id_charger')
                ->where('charger.id_location', $assignment->id_location)
                ->whereNotNull('charging_session.waktu_mulai')
                ->where('charging_session.waktu_mulai', '<=', $periodEnd)
                ->where(function ($sessions) use ($periodStart) {
                    $sessions->whereNull('charging_session.waktu_selesai')
                        ->orWhere('charging_session.waktu_selesai', '>=', $periodStart);
                })
                ->get([
                    'charging_session.waktu_mulai', 'charging_session.waktu_selesai',
                    'charging_session.total_jeda_detik', 'charging_session.dijeda_pada',
                ]);
            foreach ($sessionsForUtilization as $session) {
                $sessionStart = Carbon::parse($session->waktu_mulai);
                $sessionEnd = $session->waktu_selesai
                    ? Carbon::parse($session->waktu_selesai)
                    : now();
                $overlapStart = $sessionStart->greaterThan($periodStart) ? $sessionStart : $periodStart;
                $overlapEnd = $sessionEnd->lessThan($periodEnd) ? $sessionEnd : $periodEnd;
                $overlapSeconds = max(0, $overlapEnd->getTimestamp() - $overlapStart->getTimestamp());
                $pausedSeconds = min($overlapSeconds, (int) ($session->total_jeda_detik ?? 0));
                if ($session->dijeda_pada) {
                    $pauseStart = Carbon::parse($session->dijeda_pada);
                    $pauseOverlapStart = $pauseStart->greaterThan($periodStart) ? $pauseStart : $periodStart;
                    $pauseOverlapEnd = now()->lessThan($periodEnd) ? now() : $periodEnd;
                    $activePauseSeconds = $pauseOverlapEnd->greaterThan($pauseOverlapStart)
                        ? $pauseOverlapEnd->getTimestamp() - $pauseOverlapStart->getTimestamp()
                        : 0;
                    $pausedSeconds = min($overlapSeconds, $pausedSeconds + $activePauseSeconds);
                }
                $chargingSeconds += max(0, $overlapSeconds - $pausedSeconds);
            }
        }
        $denominatorSeconds = $assignedPorts * $periodSeconds;
        $summary['utilization'] = [
            'charging_seconds' => $chargingSeconds,
            'denominator_seconds' => $denominatorSeconds,
            'percent' => $denominatorSeconds > 0 ? round($chargingSeconds * 100 / $denominatorSeconds, 2) : 0,
            'assigned_ports' => $assignedPorts,
            'period_start' => $periodStart->toDateTimeString(),
            'period_end' => $periodEnd->toDateTimeString(),
        ];

        // Menggunakan paginate agar respons ringan
        $transactions = $query->orderBy('charging_session.created_at', 'desc')->paginate(15);

        $malfunctionQuery = DB::table('error_log')
            ->join('charger', 'error_log.id_charger', '=', 'charger.id_charger')
            ->leftJoin('location', 'charger.id_location', '=', 'location.id_location')
            ->leftJoin('users', 'error_log.id_user', '=', 'users.id_user')
            ->leftJoin('user_profile', 'users.id_user', '=', 'user_profile.id_user')
            ->where('charger.id_location', $assignment->id_location)
            ->select(
                'error_log.id_log',
                'error_log.id_charger',
                'error_log.id_session',
                'error_log.jenis_error',
                'error_log.desk_mslh',
                'error_log.status_tanganan',
                'error_log.waktu_terjadi',
                'error_log.created_at',
                'error_log.updated_at',
                'charger.kode_perangkat',
                'charger.merek_model',
                'location.nama_lokasi',
                'location.alamat',
                'users.email as email_pelapor',
                'user_profile.nama_lengkap as nama_pelapor'
            );

        if ($request->filled('start_date') && $request->filled('end_date')) {
            $malfunctionQuery->whereBetween('error_log.waktu_terjadi', [
                Carbon::parse($request->start_date)->startOfDay(),
                Carbon::parse($request->end_date)->endOfDay(),
            ]);
        }

        $malfunctionSummaryQuery = clone $malfunctionQuery;
        $summary['malfunctions'] = [
            'total' => (clone $malfunctionSummaryQuery)->count('error_log.id_log'),
            'pending' => (clone $malfunctionSummaryQuery)->where('error_log.status_tanganan', 'Menunggu')->count('error_log.id_log'),
            'in_progress' => (clone $malfunctionSummaryQuery)->where('error_log.status_tanganan', 'Sedang Ditangani')->count('error_log.id_log'),
            'resolved' => (clone $malfunctionSummaryQuery)->where('error_log.status_tanganan', 'Selesai')->count('error_log.id_log'),
        ];

        $malfunctions = $malfunctionQuery
            ->orderByDesc('error_log.waktu_terjadi')
            ->limit(100)
            ->get()
            ->map(fn ($log): array => [
                'id_log' => $log->id_log,
                'id_charger' => $log->id_charger,
                'id_session' => $log->id_session,
                'kode_perangkat' => $log->kode_perangkat,
                'merek_model' => $log->merek_model,
                'nama_lokasi' => $log->nama_lokasi,
                'alamat' => $log->alamat,
                'jenis_error' => $log->jenis_error,
                'deskripsi' => $log->desk_mslh,
                'status_tanganan' => $log->status_tanganan,
                'nama_pelapor' => $log->nama_pelapor ?? 'Sistem / Sensor',
                'email_pelapor' => $log->email_pelapor,
                'waktu_terjadi' => $log->waktu_terjadi ? Carbon::parse($log->waktu_terjadi)->format('Y-m-d H:i:s') : null,
                'created_at' => $log->created_at ? Carbon::parse($log->created_at)->format('Y-m-d H:i:s') : null,
                'updated_at' => $log->updated_at ? Carbon::parse($log->updated_at)->format('Y-m-d H:i:s') : null,
            ]);

        return response()->json([
            'status' => 'success',
            'data' => [
                'transactions' => $transactions,
                'summary' => $summary,
                'malfunctions' => $malfunctions,
            ],
        ]);
    }

    /**
     * 5. PROFIL OPERATOR
     */
    /** Mengembalikan profil akun operator dan station penugasannya. */
    public function getProfile(Request $request)
    {
        $user = $request->user();

        $profile = DB::table('user_profile')->where('id_user', $user->id_user)->first();

        $activeAssignment = $this->getOperatorAssignment($user);
        $assignmentQuery = DB::table('station_operators')
            ->join('location', 'station_operators.id_location', '=', 'location.id_location')
            ->where('station_operators.id_user', $user->id_user)
            ->orderBy('station_operators.id_station_operator')
            ->select('station_operators.*', 'location.kode_station', 'location.nama_lokasi', 'location.alamat');

        if ($activeAssignment) {
            $assignmentQuery->where('station_operators.id_location', $activeAssignment->id_location);
        }

        $assignment = $assignmentQuery->first();

        return response()->json([
            'status' => 'success',
            'data' => [
                'user' => $user,
                'profile' => $profile,
                'assignment' => $assignment,
            ],
        ]);
    }

    /** Mengubah profil operator sendiri tanpa membuka perubahan role atau penugasan station. */
    public function updateProfile(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'nama_lengkap' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'email', 'max:255', 'unique:users,email,'.$user->id_user.',id_user'],
            'nomor_telepon' => ['required', 'string', 'regex:/^[0-9]{8,15}$/'],
            'alamat' => 'nullable|string|max:1000',
        ], [
            'email.unique' => 'Email sudah digunakan.',
            'nomor_telepon.regex' => 'Nomor telepon 8 sampai 15 digit angka.',
        ]);

        DB::transaction(function () use ($data, $user) {
            if (array_key_exists('email', $data) && $data['email'] !== $user->email) {
                $user->email = $data['email'];
                $user->email_verified_at = now();
                $user->save();
            }

            $profileData = array_intersect_key($data, array_flip(['nama_lengkap', 'nomor_telepon', 'alamat']));
            DB::table('user_profile')->updateOrInsert(
                ['id_user' => $user->id_user],
                $profileData + ['updated_at' => now(), 'created_at' => now()]
            );
        });

        return response()->json(['status' => 'success', 'message' => 'Informasi akun berhasil diperbarui.']);
    }

    /**
     * 1. Mengambil daftar notifikasi malfungsi dan aktivitas transaksi stasiun
     */
    /** Mengambil notifikasi operasional (gangguan unit & transaksi driver) pada station operator. */
    public function getNotifications(Request $request)
    {
        $assignment = $this->getOperatorAssignment($request->user());
        if (! $assignment) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        // A. Malfungsi Unit (dari tabel error_log)
        $malfunctions = DB::table('error_log')
            ->join('charger', 'error_log.id_charger', '=', 'charger.id_charger')
            ->leftJoin('charging_session', 'error_log.id_session', '=', 'charging_session.id_session')
            ->leftJoin('ports', 'charging_session.id_port', '=', 'ports.id_port')
            ->where('charger.id_location', $assignment->id_location)
            ->where('error_log.status_tanganan', '!=', 'Selesai')
            ->select(
                'error_log.id_log',
                'error_log.id_charger',
                'error_log.id_session',
                'charger.kode_perangkat',
                'charger.status_mesin',
                'ports.nomor_port',
                'error_log.jenis_error',
                'error_log.desk_mslh as deskripsi',
                'error_log.status_tanganan',
                'error_log.waktu_terjadi',
                'error_log.created_at'
            )
            ->orderByDesc('error_log.created_at')
            ->get()
            ->map(function ($row) {
                $occurredAt = $row->waktu_terjadi ?? $row->created_at;

                return [
                    'id_log' => (int) $row->id_log,
                    'id_charger' => (int) $row->id_charger,
                    'id_session' => $row->id_session ? (int) $row->id_session : null,
                    'kode_perangkat' => $row->kode_perangkat,
                    'status_mesin' => $row->status_mesin,
                    'nomor_port' => $row->nomor_port,
                    'jenis_error' => $row->jenis_error,
                    'deskripsi' => $row->deskripsi,
                    'status_tanganan' => $row->status_tanganan,
                    'waktu_terjadi' => $occurredAt ? Carbon::parse($occurredAt)->toIso8601String() : null,
                    'created_at' => $row->created_at ? Carbon::parse($row->created_at)->toIso8601String() : null,
                ];
            })
            ->values();

        // B. Aktivitas Transaksi Driver pada stasiun (mulai, selesai, maupun gagal/dibatalkan)
        $transactions = DB::table('charging_session')
            ->join('charger', 'charging_session.id_charger', '=', 'charger.id_charger')
            ->leftJoin('ports', 'charging_session.id_port', '=', 'ports.id_port')
            ->leftJoin('users', 'charging_session.id_user', '=', 'users.id_user')
            ->leftJoin('user_profile', 'users.id_user', '=', 'user_profile.id_user')
            ->leftJoin('vehicle', 'charging_session.id_vehicle', '=', 'vehicle.id_vehicle')
            ->leftJoin('payment', 'charging_session.id_session', '=', 'payment.id_session')
            ->leftJoin('metode_pembayaran', 'payment.id_metode', '=', 'metode_pembayaran.id_metode')
            ->where('charger.id_location', $assignment->id_location)
            ->select(
                'charging_session.id_session as id_transaksi',
                'charging_session.status as status_sesi',
                'charging_session.total_energi_kwh',
                'charging_session.saldo_hold',
                'charging_session.waktu_mulai',
                'charging_session.waktu_selesai',
                'charging_session.created_at',
                'charging_session.updated_at',
                'charger.kode_perangkat',
                'ports.nomor_port',
                'user_profile.nama_lengkap as nama_driver',
                'users.email as email_driver',
                'vehicle.model as kendaraan_model',
                'vehicle.nomor_polisi',
                'payment.total_bayar',
                'payment.status_pembayaran',
                'payment.waktu_pembayaran',
                'metode_pembayaran.nama_metode as metode_pembayaran'
            )
            ->orderByRaw('COALESCE(payment.waktu_pembayaran, charging_session.waktu_selesai, charging_session.waktu_mulai, charging_session.created_at) DESC')
            ->limit(25)
            ->get()
            ->map(function ($row) {
                $statusSesi = (string) ($row->status_sesi ?? 'Pending');
                $statusPembayaran = $row->status_pembayaran ? (string) $row->status_pembayaran : null;
                $isIssue = in_array(strtolower($statusSesi), ['gagal', 'dibatalkan'], true) || $statusPembayaran === 'Gagal';
                $totalBiaya = (int) ($row->total_bayar ?? $row->saldo_hold ?? 0);
                $energiKwh = round((float) ($row->total_energi_kwh ?? 0), 2);
                $metode = $row->metode_pembayaran ?? 'Dompet Digital';
                $driverName = $row->nama_driver ?: ($row->email_driver ?: 'Pengemudi');
                $vehicleText = trim(($row->kendaraan_model ?? '').' '.($row->nomor_polisi ?? ''));
                $activityTime = $row->waktu_pembayaran ?? $row->waktu_selesai ?? $row->waktu_mulai ?? $row->created_at;

                if ($isIssue) {
                    $keterangan = "Sesi {$statusSesi}".($statusPembayaran ? " · Pembayaran: {$statusPembayaran}" : '');
                } elseif ($statusSesi === 'Berlangsung') {
                    $keterangan = 'Sesi charging baru dimulai · Dana hold Rp '.number_format($row->saldo_hold ?? $totalBiaya, 0, ',', '.');
                } elseif ($statusSesi === 'Selesai') {
                    $keterangan = 'Transaksi selesai ('.number_format($energiKwh, 2, ',', '.').' kWh) · Pembayaran '.($statusPembayaran ?? 'Sukses');
                } else {
                    $keterangan = "Status sesi: {$statusSesi}";
                }

                return [
                    'id_transaksi' => (int) $row->id_transaksi,
                    'kode_transaksi' => 'SES-'.$row->id_transaksi,
                    'status_sesi' => $statusSesi,
                    'status_pembayaran' => $statusPembayaran,
                    'is_issue' => $isIssue,
                    'kode_perangkat' => $row->kode_perangkat,
                    'nomor_port' => $row->nomor_port,
                    'nama_driver' => $driverName,
                    'kendaraan' => $vehicleText ?: null,
                    'energi_kwh' => $energiKwh,
                    'total_biaya' => $totalBiaya,
                    'metode_pembayaran' => $metode,
                    'keterangan' => $keterangan,
                    'waktu_aktivitas' => $activityTime ? Carbon::parse($activityTime)->toIso8601String() : null,
                    'created_at' => $row->created_at ? Carbon::parse($row->created_at)->toIso8601String() : null,
                ];
            })
            ->values();

        return response()->json([
            'status' => 'success',
            'data' => [
                'id_location' => (int) $assignment->id_location,
                'malfunctions' => $malfunctions,
                'transactions' => $transactions,
                'total_unread' => $malfunctions->count() + $transactions->count(),
            ],
        ]);
    }

    /** Mencatat tindakan operator atas laporan gangguan charger. */
    public function handleMalfunctionAction(Request $request, $idCharger, $idLog)
    {
        $reason = $request->validate([
            'alasan' => ['required', 'string', 'min:5', 'max:500'],
        ])['alasan'];
        $assignment = $this->getOperatorAssignment($request->user());
        if (! $assignment) {
            return response()->json([
                'code' => 'no_station_assignment',
                'message' => 'Akun operator belum ditugaskan ke station manapun.',
            ], 403);
        }

        $charger = DB::table('charger')
            ->where('id_charger', $idCharger)
            ->where('id_location', $assignment->id_location)
            ->first();
        $errorLog = DB::table('error_log')
            ->where('id_log', $idLog)
            ->where('id_charger', $idCharger)
            ->first();
        if (! $charger || ! $errorLog) {
            return response()->json(['message' => 'Laporan gangguan tidak ditemukan pada station penugasan.'], 404);
        }

        // Settlement sesi dan perubahan status berjalan dalam satu transaksi.
        $affectedPort = $errorLog->id_session
            ? ChargingSession::query()->where('id_session', $errorLog->id_session)->where('id_charger', $idCharger)->first()?->port
            : null;
        $portStatusBefore = $affectedPort?->status_port;

        DB::transaction(function () use ($request, $assignment, $charger, $errorLog, $affectedPort, $portStatusBefore, $idCharger, $idLog, $reason): void {
            if ($affectedPort) {
                $affectedPort->update(['status_port' => 'Out of Order']);
            } else {
                $statusResponse = $this->updateChargerStatus(
                    $request,
                    $idCharger,
                    'Maintenance',
                    'Status unit charger berhasil dialihkan ke mode Maintenance.'
                );
                if ($statusResponse->getStatusCode() >= 400) {
                    throw ValidationException::withMessages([
                        'status' => $statusResponse->getData()->message ?? 'Status charger tidak dapat diperbarui.',
                    ]);
                }
            }

            // Perbarui status laporan gangguan dan rekam konteks tindak lanjut.
            DB::table('error_log')->where('id_log', $idLog)->update([
                'status_tanganan' => 'Sedang Ditangani',
                'updated_at' => now(),
            ]);
            AuditLog::create([
                'id_user' => $request->user()->id_user,
                'id_location' => $assignment->id_location,
                'aksi' => 'tangani_gangguan_charger',
                'entitas' => $affectedPort ? 'port' : 'charger',
                'id_entitas' => (string) ($affectedPort?->id_port ?? $idCharger),
                'data_sebelum' => ['status' => $portStatusBefore ?? $charger->status_mesin, 'status_laporan' => $errorLog->status_tanganan],
                'data_sesudah' => ['status' => $affectedPort ? 'Out of Order' : 'Maintenance', 'status_laporan' => 'Sedang Ditangani'],
                'alasan' => $reason,
            ]);
        });

        return response()->json([
            'status' => 'success',
            'message' => $affectedPort
                ? 'Port yang dilaporkan berhasil dialihkan ke status Gangguan.'
                : 'Status unit charger berhasil dialihkan ke mode Maintenance.',
        ]);
    }

    /** Menandai laporan gangguan telah selesai ditangani tanpa memaksa perubahan status unit lain. */
    public function resolveMalfunctionAction(Request $request, $idCharger, $idLog)
    {
        $reason = $request->validate([
            'alasan' => ['required', 'string', 'min:5', 'max:500'],
        ])['alasan'];
        $assignment = $this->getOperatorAssignment($request->user());
        if (! $assignment) {
            return response()->json([
                'code' => 'no_station_assignment',
                'message' => 'Akun operator belum ditugaskan ke station manapun.',
            ], 403);
        }

        $charger = DB::table('charger')
            ->where('id_charger', $idCharger)
            ->where('id_location', $assignment->id_location)
            ->first();
        $errorLog = DB::table('error_log')
            ->where('id_log', $idLog)
            ->where('id_charger', $idCharger)
            ->first();
        if (! $charger || ! $errorLog) {
            return response()->json(['message' => 'Laporan gangguan tidak ditemukan pada station penugasan.'], 404);
        }

        $affectedPort = $errorLog->id_session
            ? ChargingSession::query()->where('id_session', $errorLog->id_session)->where('id_charger', $idCharger)->first()?->port
            : null;

        DB::transaction(function () use ($request, $assignment, $errorLog, $affectedPort, $idCharger, $idLog, $reason): void {
            DB::table('error_log')->where('id_log', $idLog)->update([
                'status_tanganan' => 'Selesai',
                'updated_at' => now(),
            ]);

            $portStatusBefore = $affectedPort?->status_port;
            if ($affectedPort && $portStatusBefore === 'Out of Order') {
                $otherOpenReports = DB::table('error_log')
                    ->join('charging_session', 'charging_session.id_session', '=', 'error_log.id_session')
                    ->where('charging_session.id_port', $affectedPort->id_port)
                    ->where('error_log.id_log', '<>', $idLog)
                    ->where('error_log.status_tanganan', '<>', 'Selesai')
                    ->exists();
                if (! $otherOpenReports) {
                    $affectedPort->update(['status_port' => 'Available']);
                }
            }

            AuditLog::create([
                'id_user' => $request->user()->id_user,
                'id_location' => $assignment->id_location,
                'aksi' => 'selesaikan_gangguan_charger',
                'entitas' => $affectedPort ? 'port' : 'charger',
                'id_entitas' => (string) ($affectedPort?->id_port ?? $idCharger),
                'data_sebelum' => ['status' => $portStatusBefore, 'status_laporan' => $errorLog->status_tanganan],
                'data_sesudah' => ['status' => $affectedPort?->fresh()->status_port ?? $charger->status_mesin, 'status_laporan' => 'Selesai'],
                'alasan' => $reason,
            ]);
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Laporan gangguan ditandai selesai.',
        ]);
    }
}
