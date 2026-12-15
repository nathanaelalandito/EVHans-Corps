<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Charger;
use App\Models\ChargingSession;
use App\Models\Dompet;
use App\Models\Location;
use App\Models\MetodePembayaran;
use App\Models\Payment;
use App\Models\Port;
use App\Models\StationOperator;
use App\Models\Tarif;
use App\Models\Topup;
use App\Models\User;
use App\Models\UserProfile;
use App\Models\Vehicle;
use App\Services\NotificationService;
use App\Services\TariffScheduleService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Menyediakan operasi station/tarif serta pengelolaan admin dan operator. */
class OperationsController extends Controller
{
    /** Menggabungkan data station, charger, operator, dan ringkasan untuk dashboard staff. */
    public function dashboard(Request $request): JsonResponse
    {
        $this->ensureStaff($request);

        $locationIds = $this->accessibleLocationIds($request);

        $locations = Location::with([
            'chargers.ports',
            'tarifs' => fn ($query) => $query->latest('periode_mulai'),
        ])
            ->when($locationIds !== null, fn ($query) => $query->whereIn('id_location', $locationIds))
            ->orderBy('nama_lokasi')
            ->get();

        $successfulCharging = Payment::query()
            ->where('jenis_pembayaran', 'charging')
            ->where('status_pembayaran', 'Sukses')
            ->when($locationIds !== null, fn ($query) => $query->whereHas('session.charger', fn ($chargerQuery) => $chargerQuery->whereIn('id_location', $locationIds)));

        $sessions = ChargingSession::query()
            ->when($locationIds !== null, fn ($query) => $query->whereHas('charger', fn ($chargerQuery) => $chargerQuery->whereIn('id_location', $locationIds)));

        return response()->json([
            'data' => [
                'role' => $request->user()->peran,
                'summary' => [
                    'total_station' => $locations->count(),
                    'total_charger' => $locations->sum(fn (Location $location) => $location->chargers->count()),
                    // Disesuaikan dengan enum status_mesin ('Active')
                    'charger_tersedia' => Charger::where('status_mesin', 'Active')->when($locationIds !== null, fn ($query) => $query->whereIn('id_location', $locationIds))->count(),
                    // Disesuaikan dengan enum status_mesin ('Maintenance', 'Offline')
                    'charger_gangguan' => Charger::whereIn('status_mesin', ['Maintenance', 'Offline'])->when($locationIds !== null, fn ($query) => $query->whereIn('id_location', $locationIds))->count(),
                    'sesi_berjalan' => (clone $sessions)->where('status', 'Berlangsung')->count(),
                    'pendapatan_bulan_ini' => (clone $successfulCharging)
                        ->whereMonth('waktu_pembayaran', now()->month)
                        ->whereYear('waktu_pembayaran', now()->year)
                        ->sum('total_bayar'),
                ],
                'stations' => $locations->map(fn (Location $location) => $this->presentStation($location))->values(),
                'reports' => [
                    'pendapatan_hari_ini' => (clone $successfulCharging)->whereDate('waktu_pembayaran', today())->sum('total_bayar'),
                    'sesi_selesai' => (clone $sessions)->where('status', 'Selesai')->count(),
                    'sesi_gagal' => (clone $sessions)->whereIn('status', ['Gagal', 'Dibatalkan', 'gagal', 'dibatalkan'])->count(),
                    'energi_terjual_kwh' => round((float) (clone $sessions)->where('status', 'Selesai')->sum('total_energi_kwh'), 2),
                ],
                'operators' => $request->user()->peran === 'admin' ? $this->operators() : [],
            ],
        ]);
    }

    /** Menyusun laporan charging yang dapat difilter oleh rentang tanggal, station, dan charger. */
    public function reports(Request $request): JsonResponse
    {
        $this->ensureStaff($request);

        $filters = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'id_location' => ['nullable', 'integer', 'exists:location,id_location'],
            'id_charger' => ['nullable', 'integer', 'exists:charger,id_charger'],
            'status_sesi' => ['nullable', Rule::in(['Pending', 'Berlangsung', 'Selesai', 'Gagal', 'Dibatalkan'])],
        ]);
        $allowedLocationIds = $this->accessibleLocationIds($request);
        if (isset($filters['id_location']) && $allowedLocationIds !== null && ! in_array((int) $filters['id_location'], $allowedLocationIds, true)) {
            abort(403, 'Station berada di luar penugasan akun ini.');
        }

        $sessionQuery = ChargingSession::query()
            ->whereDate('waktu_mulai', '>=', $filters['from'])
            ->whereDate('waktu_mulai', '<=', $filters['to'])
            ->when(isset($filters['id_charger']), fn ($query) => $query->where('id_charger', $filters['id_charger']))
            ->when(isset($filters['id_location']), fn ($query) => $query->whereHas('charger', fn ($chargerQuery) => $chargerQuery->where('id_location', $filters['id_location'])))
            ->when(isset($filters['status_sesi']), fn ($query) => $query->where('status', $filters['status_sesi']))
            ->when($allowedLocationIds !== null, fn ($query) => $query->whereHas('charger', fn ($chargerQuery) => $chargerQuery->whereIn('id_location', $allowedLocationIds)));

        $paymentQuery = Payment::query()
            ->where('jenis_pembayaran', 'charging')
            ->where('status_pembayaran', 'Sukses')
            ->whereDate('waktu_pembayaran', '>=', $filters['from'])
            ->whereDate('waktu_pembayaran', '<=', $filters['to'])
            ->when(isset($filters['id_charger']), fn ($query) => $query->whereHas('session', fn ($session) => $session->where('id_charger', $filters['id_charger'])))
            ->when(isset($filters['id_location']), fn ($query) => $query->whereHas('session.charger', fn ($charger) => $charger->where('id_location', $filters['id_location'])))
            ->when(isset($filters['status_sesi']), fn ($query) => $query->whereHas('session', fn ($session) => $session->where('status', $filters['status_sesi'])))
            ->when($allowedLocationIds !== null, fn ($query) => $query->whereHas('session.charger', fn ($charger) => $charger->whereIn('id_location', $allowedLocationIds)));

        $stationQuery = Location::query()
            ->with(['chargers.ports'])
            ->when(isset($filters['id_location']), fn ($query) => $query->where('id_location', $filters['id_location']))
            ->when(isset($filters['id_charger']), fn ($query) => $query->whereHas('chargers', fn ($charger) => $charger->where('id_charger', $filters['id_charger'])))
            ->when(isset($filters['status_sesi']), fn ($query) => $query->whereHas('chargers.sessions', fn ($session) => $session
                ->where('status', $filters['status_sesi'])
                ->whereDate('waktu_mulai', '>=', $filters['from'])
                ->whereDate('waktu_mulai', '<=', $filters['to'])
                ->when(isset($filters['id_charger']), fn ($scopedSession) => $scopedSession->where('id_charger', $filters['id_charger']))))
            ->when($allowedLocationIds !== null, fn ($query) => $query->whereIn('id_location', $allowedLocationIds))
            ->orderBy('nama_lokasi')
            ->get();

        $malfunctionQuery = DB::table('error_log')
            ->join('charger', 'error_log.id_charger', '=', 'charger.id_charger')
            ->leftJoin('location', 'charger.id_location', '=', 'location.id_location')
            ->leftJoin('users', 'error_log.id_user', '=', 'users.id_user')
            ->leftJoin('user_profile', 'users.id_user', '=', 'user_profile.id_user')
            ->whereDate('error_log.waktu_terjadi', '>=', $filters['from'])
            ->whereDate('error_log.waktu_terjadi', '<=', $filters['to'])
            ->when(isset($filters['id_charger']), fn ($query) => $query->where('error_log.id_charger', $filters['id_charger']))
            ->when(isset($filters['id_location']), fn ($query) => $query->where('charger.id_location', $filters['id_location']))
            ->when(isset($filters['status_sesi']), fn ($query) => $query->whereExists(fn ($session) => $session->selectRaw('1')
                ->from('charging_session')
                ->whereColumn('charging_session.id_session', 'error_log.id_session')
                ->where('charging_session.status', $filters['status_sesi'])))
            ->when($allowedLocationIds !== null, fn ($query) => $query->whereIn('charger.id_location', $allowedLocationIds))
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

        $malfunctionSummaryQuery = clone $malfunctionQuery;
        $malfunctionSummary = [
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
            'data' => [
                'filters' => $filters,
                'summary' => [
                    'pendapatan' => (clone $paymentQuery)->sum('total_bayar'),
                    'sesi_selesai' => (clone $sessionQuery)->where('status', 'Selesai')->count(),
                    'sesi_terhenti' => (clone $sessionQuery)->whereIn('status', ['Gagal', 'Dibatalkan'])->count(),
                    'energi_kwh' => round((float) (clone $sessionQuery)->where('status', 'Selesai')->sum('total_energi_kwh'), 2),
                    'malfunctions' => $malfunctionSummary,
                ],
                'malfunctions' => $malfunctions,
                'stations' => $stationQuery->map(function (Location $station) use ($filters, $allowedLocationIds): array {
                    $reportChargers = $station->chargers->when(
                        isset($filters['id_charger']),
                        fn ($chargers) => $chargers->where('id_charger', (int) $filters['id_charger'])
                    );
                    $stationSessions = ChargingSession::query()
                        ->whereDate('waktu_mulai', '>=', $filters['from'])
                        ->whereDate('waktu_mulai', '<=', $filters['to'])
                        ->when(isset($filters['status_sesi']), fn ($query) => $query->where('status', $filters['status_sesi']))
                        ->whereHas('charger', function ($chargerQuery) use ($station, $filters): void {
                            $chargerQuery->where('id_location', $station->id_location)
                                ->when(isset($filters['id_charger']), fn ($query) => $query->where('id_charger', $filters['id_charger']));
                        })
                        ->when($allowedLocationIds !== null, fn ($query) => $query->whereHas('charger', fn ($charger) => $charger->whereIn('id_location', $allowedLocationIds)));

                    $stationPayments = Payment::query()
                        ->where('jenis_pembayaran', 'charging')
                        ->where('status_pembayaran', 'Sukses')
                        ->whereDate('waktu_pembayaran', '>=', $filters['from'])
                        ->whereDate('waktu_pembayaran', '<=', $filters['to'])
                        ->when(isset($filters['status_sesi']), fn ($query) => $query->whereHas('session', fn ($session) => $session->where('status', $filters['status_sesi'])))
                        ->whereHas('session.charger', function ($chargerQuery) use ($station, $filters): void {
                            $chargerQuery->where('id_location', $station->id_location)
                                ->when(isset($filters['id_charger']), fn ($query) => $query->where('id_charger', $filters['id_charger']));
                        });

                    return [
                        'id_location' => $station->id_location,
                        'nama_lokasi' => $station->nama_lokasi,
                        'status' => $station->status_loc,
                        'jumlah_charger' => $reportChargers->count(),
                        'jumlah_port' => $reportChargers->flatMap->ports->count(),
                        'port_tersedia' => $station->status_loc === 'Aktif'
                            ? $reportChargers->where('status_mesin', 'Active')->flatMap->ports->where('status_port', Port::AVAILABLE)->count()
                            : 0,
                        'sesi_selesai' => (clone $stationSessions)->where('status', 'Selesai')->count(),
                        'energi_kwh' => round((float) (clone $stationSessions)->where('status', 'Selesai')->sum('total_energi_kwh'), 2),
                        'pendapatan' => (clone $stationPayments)->sum('total_bayar'),
                    ];
                })->values(),
            ],
        ]);
    }

    /** Menampilkan riwayat transaksi charging terpisah dari laporan agregat. */
    public function reportTransactions(Request $request): JsonResponse
    {
        $this->ensureStaff($request);

        $filters = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'id_location' => ['nullable', 'integer', 'exists:location,id_location'],
            'id_charger' => ['nullable', 'integer', 'exists:charger,id_charger'],
            'status_sesi' => ['nullable', Rule::in(['Pending', 'Berlangsung', 'Selesai', 'Gagal', 'Dibatalkan'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $allowedLocationIds = $this->accessibleLocationIds($request);
        if (isset($filters['id_location']) && $allowedLocationIds !== null && ! in_array((int) $filters['id_location'], $allowedLocationIds, true)) {
            abort(403, 'Station berada di luar penugasan akun ini.');
        }
        if (isset($filters['id_charger']) && $allowedLocationIds !== null) {
            $chargerInScope = Charger::where('id_charger', $filters['id_charger'])
                ->whereIn('id_location', $allowedLocationIds)
                ->exists();
            if (! $chargerInScope) {
                abort(403, 'Charger berada di luar penugasan akun ini.');
            }
        }

        $transactions = Payment::query()
            ->with(['session.user.profile', 'session.charger.location', 'session.port'])
            ->where('jenis_pembayaran', 'charging')
            ->whereDate('waktu_pembayaran', '>=', $filters['from'])
            ->whereDate('waktu_pembayaran', '<=', $filters['to'])
            ->whereHas('session', function ($query) use ($filters, $allowedLocationIds): void {
                $query->when(isset($filters['id_charger']), fn ($session) => $session->where('id_charger', $filters['id_charger']))
                    ->when(isset($filters['id_location']), fn ($session) => $session->whereHas('charger', fn ($charger) => $charger->where('id_location', $filters['id_location'])))
                    ->when(isset($filters['status_sesi']), fn ($session) => $session->where('status', $filters['status_sesi']))
                    ->when($allowedLocationIds !== null, fn ($session) => $session->whereHas('charger', fn ($charger) => $charger->whereIn('id_location', $allowedLocationIds)));
            })
            ->orderByDesc('waktu_pembayaran')
            ->orderByDesc('id_payment')
            ->paginate((int) ($filters['per_page'] ?? 25))
            ->through(function (Payment $payment): array {
                $session = $payment->session;
                $charger = $session?->charger;

                return [
                    'id_payment' => $payment->id_payment,
                    'waktu' => $payment->waktu_pembayaran?->toIso8601String(),
                    'nama_driver' => $session?->user?->profile?->nama_lengkap ?? $session?->user?->email ?? 'Driver',
                    'station' => $charger?->location?->nama_lokasi ?? '-',
                    'charger' => $charger?->kode_perangkat ?? '-',
                    'port' => $session?->port?->nomor_port ?? '-',
                    'status_pembayaran' => $payment->status_pembayaran,
                    'status_sesi' => $session?->status ?? '-',
                    'energi_kwh' => (float) ($session?->total_energi_kwh ?? 0),
                    'total_bayar' => (int) $payment->total_bayar,
                ];
            });

        return response()->json(['data' => $transactions]);
    }

    /** Memvalidasi lalu memperbarui informasi dan status sebuah lokasi station. */
    public function updateStation(Request $request, Location $station): JsonResponse
    {
        $this->ensureStaff($request);
        $this->ensureStationAccess($request, $station);

        $rules = [
            'nama_lokasi' => ['sometimes', 'string', 'max:255'],
            'alamat' => ['sometimes', 'string'],
            'latitude' => ['sometimes', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'numeric', 'between:-180,180'],
            'jam_buka' => ['sometimes', 'date_format:H:i'],
            'jam_tutup' => ['sometimes', 'date_format:H:i'],
            'status_loc' => ['sometimes', Rule::in(['Aktif', 'Nonaktif', 'Maintenance', 'Gangguan'])],
            'fasilitas' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'foto' => ['sometimes', 'file', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
            'alasan' => ['required', 'string', 'min:4', 'max:500'],
            'auto_activate_when_ready' => ['sometimes', 'boolean'],
            'auto_activation_reason' => ['required_if:auto_activate_when_ready,true', 'nullable', 'string', 'min:4', 'max:500'],
        ];
        if ($request->user()->peran !== 'admin') {
            $rules = ['status_loc' => $rules['status_loc'], 'fasilitas' => $rules['fasilitas'], 'alasan' => $rules['alasan']];
        }
        $data = $request->validate($rules, [
            'alasan.required' => 'Alasan perubahan wajib diisi.',
            'alasan.min' => 'Alasan perubahan minimal 4 karakter.',
            'foto.image' => 'Foto harus berformat JPG/PNG dan maksimal 2 MB.',
            'foto.mimes' => 'Foto harus berformat JPG/PNG dan maksimal 2 MB.',
            'foto.max' => 'Foto harus berformat JPG/PNG dan maksimal 2 MB.',
            'auto_activation_reason.required_if' => 'Alasan perubahan wajib diisi.',
            'auto_activation_reason.min' => 'Alasan perubahan minimal 4 karakter.',
        ]);
        if (array_key_exists('auto_activate_when_ready', $data)) {
            $data['auto_activation_requested_by'] = $data['auto_activate_when_ready'] ? $request->user()->id_user : null;
            if (! $data['auto_activate_when_ready']) {
                $data['auto_activation_reason'] = null;
            }
        }
        if (in_array($data['status_loc'] ?? null, ['Aktif', 'Nonaktif'], true)) {
            $data['auto_activate_when_ready'] = false;
            $data['auto_activation_requested_by'] = null;
            $data['auto_activation_reason'] = null;
        }
        // Station hanya dapat diaktifkan bila sekurangnya satu akun Operator aktif ditugaskan.
        if (($data['status_loc'] ?? null) === 'Aktif' && ! StationOperator::where('id_location', $station->id_location)
            ->whereHas('user', fn ($query) => $query->where('peran', 'operator')->where('status_akun', 'Aktif'))
            ->exists()) {
            throw ValidationException::withMessages([
                'status_loc' => 'Station aktif harus memiliki minimal satu Operator aktif.',
            ]);
        }
        $before = $station->only(['nama_lokasi', 'alamat', 'latitude', 'longitude', 'jam_buka', 'jam_tutup', 'status_loc', 'fasilitas', 'foto']);
        $reason = $data['alasan'];
        unset($data['alasan']);

        if (isset($data['status_loc']) && in_array($data['status_loc'], ['Nonaktif', 'Maintenance', 'Gangguan'], true) && $station->status_loc === 'Aktif') {
            $activeSessions = ChargingSession::whereHas('charger', fn ($query) => $query->where('id_location', $station->id_location))
                ->where('status', 'Berlangsung')
                ->get();

            foreach ($activeSessions as $activeSession) {
                $settlement = app(ChargingSessionController::class)->stopByOperator($request, $activeSession);
                if ($settlement->getStatusCode() >= 400) {
                    throw ValidationException::withMessages(['sesi' => $settlement->getData()->message ?? 'Sesi aktif tidak dapat diselesaikan.']);
                }
            }
        }

        if ($request->hasFile('foto')) {
            $data['foto'] = $request->file('foto')->store('stations', 'public');
        }

        $station->update($data);
        app(\App\Services\StationAutoActivationService::class)->activateIfReady($station);
        if ($before !== $station->fresh()->only(array_keys($before))) {
            AuditLog::create([
                'id_user' => $request->user()->id_user,
                'id_location' => $station->id_location,
                'aksi' => 'ubah_station',
                'entitas' => 'station',
                'id_entitas' => (string) $station->id_location,
                'data_sebelum' => $before,
                'data_sesudah' => $station->fresh()->only(array_keys($before)),
                'alasan' => $reason,
            ]);
        }

        return response()->json([
            'message' => 'Data station berhasil diperbarui.',
            'data' => $this->presentStation($station->fresh(['chargers.ports', 'tarifs'])),
        ]);
    }

    /** Membuat lokasi station baru beserta data awal yang diperlukan. */
    public function createStation(Request $request): JsonResponse
    {
        $this->ensureAdmin($request);

        $data = $request->validate([
            'nama_lokasi' => ['required', 'string', 'max:255'],
            'alamat' => ['required', 'string'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'jam_buka' => ['required', 'date_format:H:i'],
            'jam_tutup' => ['required', 'date_format:H:i'],
            'status_loc' => ['required', Rule::in(['Aktif', 'Nonaktif', 'Maintenance', 'Gangguan'])], // Format Kapital
            'auto_activate_when_ready' => ['sometimes', 'boolean'],
            'auto_activation_reason' => ['required_if:auto_activate_when_ready,true', 'nullable', 'string', 'min:4', 'max:500'],
            'fasilitas' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ], [
            'auto_activation_reason.required_if' => 'Alasan perubahan wajib diisi.',
            'auto_activation_reason.min' => 'Alasan perubahan minimal 4 karakter.',
        ]);

        $station = DB::transaction(function () use ($data, $request): Location {
            $lastCodeNumber = (int) Location::query()
                ->whereNotNull('kode_station')
                ->selectRaw('MAX(CAST(SUBSTRING(kode_station, 7) AS UNSIGNED)) as last_code_number')
                ->value('last_code_number');
            $autoActivate = (bool) ($data['auto_activate_when_ready'] ?? false);
            unset($data['auto_activate_when_ready']);
            $data['status_loc'] = 'Nonaktif';
            $data['auto_activate_when_ready'] = $autoActivate;
            $data['auto_activation_requested_by'] = $autoActivate ? $request->user()->id_user : null;
            $data['kode_station'] = sprintf('SPKLU-%04d', $lastCodeNumber + 1);
            $station = Location::create($data);

            AuditLog::create([
                'id_user' => $request->user()->id_user,
                'id_location' => $station->id_location,
                'aksi' => 'buat_station',
                'entitas' => 'station',
                'id_entitas' => (string) $station->id_location,
                'data_sebelum' => [],
                'data_sesudah' => $station->only(['kode_station', 'nama_lokasi', 'alamat', 'latitude', 'longitude', 'jam_buka', 'jam_tutup', 'status_loc']),
            ]);

            return $station;
        });

        app(\App\Services\StationAutoActivationService::class)->activateIfReady($station);

        app(NotificationService::class)->notifyStationCreated($station->fresh());

        return response()->json([
            'message' => 'Station baru berhasil ditambahkan.',
            'data' => $this->presentStation($station->fresh(['chargers.ports', 'tarifs'])),
        ], 201);
    }

    /** Mencari alamat secara eksplisit melalui proxy geocoding yang dibatasi dan menyimpan hasil di cache. */
    public function searchStationLocations(Request $request): JsonResponse
    {
        $this->ensureAdmin($request);
        $request->merge(['query' => trim((string) $request->input('query', ''))]);
        $data = $request->validate([
            'query' => ['required', 'string', 'min:3', 'max:200'],
            'near_lat' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'near_lng' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
        ]);
        $query = trim($data['query']);
        $nearLatitude = isset($data['near_lat'], $data['near_lng']) ? (float) $data['near_lat'] : null;
        $nearLongitude = isset($data['near_lat'], $data['near_lng']) ? (float) $data['near_lng'] : null;
        $cacheContext = $nearLatitude !== null
            ? '|'.round($nearLatitude, 2).','.round($nearLongitude, 2)
            : '';
        $cacheKey = 'station-geocode:'.sha1(mb_strtolower($query).$cacheContext);

        $rateLimitKey = 'nominatim-geocode-global';
        if (RateLimiter::tooManyAttempts($rateLimitKey, 1)) {
            return response()->json(['message' => 'Tunggu sebentar sebelum mencari lokasi lagi.'], 429)
                ->header('Retry-After', (string) RateLimiter::availableIn($rateLimitKey));
        }
        RateLimiter::hit($rateLimitKey, 1);

        if (Cache::has($cacheKey)) {
            return response()->json(['data' => Cache::get($cacheKey)]);
        }

        try {
            $searchParams = [
                'format' => 'jsonv2',
                'countrycodes' => 'id',
                'limit' => 5,
                'q' => $query,
            ];
            if ($nearLatitude !== null && $nearLongitude !== null) {
                $latitudeOffset = 0.5;
                $longitudeOffset = min(180, $latitudeOffset / max(cos(deg2rad($nearLatitude)), 0.2));
                $searchParams['viewbox'] = implode(',', [
                    max(-180, $nearLongitude - $longitudeOffset),
                    min(90, $nearLatitude + $latitudeOffset),
                    min(180, $nearLongitude + $longitudeOffset),
                    max(-90, $nearLatitude - $latitudeOffset),
                ]);
            }

            $httpRequest = Http::timeout(8);
            $caBundlePath = $this->geocodingCaBundlePath();
            if ($caBundlePath !== null) {
                $httpRequest->withOptions(['verify' => $caBundlePath]);
            }

            $places = $httpRequest
                ->withUserAgent('EVChargeHub/1.0 ('.config('app.url').')')
                ->withHeaders(['Accept-Language' => 'id-ID'])
                ->get('https://nominatim.openstreetmap.org/search', $searchParams)
                ->throw()
                ->json();
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json(['message' => 'Pencarian lokasi sedang tidak tersedia. Kamu tetap bisa memilih titik langsung pada peta.'], 502);
        }

        $results = collect($places)->map(fn (array $place): array => [
            'label' => $place['display_name'] ?? 'Lokasi ditemukan',
            'latitude' => (float) ($place['lat'] ?? 0),
            'longitude' => (float) ($place['lon'] ?? 0),
        ])->values()->all();
        Cache::put($cacheKey, $results, now()->addDay());

        return response()->json(['data' => $results]);
    }

    /** Menemukan CA bundle yang dapat dipakai Guzzle tanpa mematikan verifikasi HTTPS. */
    private function geocodingCaBundlePath(): ?string
    {
        $configuredPath = config('services.geocoding.ca_bundle')
            ?: ini_get('curl.cainfo')
            ?: ini_get('openssl.cafile');

        if (is_string($configuredPath) && $configuredPath !== '' && is_file($configuredPath)) {
            return $configuredPath;
        }

        $candidates = PHP_OS_FAMILY === 'Windows'
            ? [
                'C:/xampp/apache/bin/curl-ca-bundle.crt',
                'C:/Program Files/Git/usr/ssl/certs/ca-bundle.crt',
                'C:/Windows/System32/curl-ca-bundle.crt',
                'C:/Windows/curl-ca-bundle.crt',
            ]
            : [
                '/etc/ssl/certs/ca-certificates.crt',
                '/etc/ssl/cert.pem',
                '/etc/pki/tls/certs/ca-bundle.crt',
                '/usr/local/share/certs/ca-root-nss.crt',
            ];

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /** Membuat charger pada station staf dan mencatat alasan penambahan di audit. */
    public function createCharger(Request $request, Location $station): JsonResponse
    {
        $this->ensureStaff($request);
        $this->ensureStationAccess($request, $station);
        $data = $request->validate([
            'kode_perangkat' => ['required', 'string', 'max:12', 'unique:charger,kode_perangkat'],
            'merek_model' => ['required', 'string', 'max:255'],
            'kap_tot_kw' => ['required', 'numeric', 'min:1'],
            'status_mesin' => ['sometimes', Rule::in(['Active', 'Maintenance', 'Offline'])],
            'alasan' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'kode_perangkat.required' => 'Kode perangkat wajib diisi.',
            'kode_perangkat.max' => 'Kode perangkat maksimal 12 karakter.',
            'kode_perangkat.unique' => 'Kode perangkat sudah dipakai oleh charger lain.',
            'merek_model.required' => 'Merek model wajib diisi.',
            'kap_tot_kw.required' => 'Kapasitas daya wajib diisi.',
            'kap_tot_kw.min' => 'Kapasitas daya minimal 1 kW.',
            'alasan.required' => 'Alasan wajib diisi.',
            'alasan.min' => 'Alasan minimal 5 karakter.',
        ]);
        $reason = $data['alasan'];
        unset($data['alasan']);
        $charger = DB::transaction(function () use ($data, $reason, $request, $station): Charger {
            $charger = Charger::create($data + ['id_location' => $station->id_location, 'status_mesin' => $data['status_mesin'] ?? 'Active']);
            AuditLog::create(['id_user' => $request->user()->id_user, 'id_location' => $station->id_location, 'aksi' => 'buat_charger', 'entitas' => 'charger', 'id_entitas' => (string) $charger->id_charger, 'data_sebelum' => [], 'data_sesudah' => $charger->only(['kode_perangkat', 'merek_model', 'kap_tot_kw', 'status_mesin']), 'alasan' => $reason]);

            return $charger;
        });
        app(\App\Services\StationAutoActivationService::class)->activateIfReady($station);

        return response()->json(['message' => 'Charger berhasil ditambahkan.', 'data' => $this->presentCharger($charger->fresh('ports'))], 201);
    }

    /** Membuat port pada charger yang berada dalam lingkup station staf dan mencatat audit. */
    public function createPort(Request $request, Charger $charger): JsonResponse
    {
        $this->ensureStaff($request);
        $this->ensureStationAccess($request, Location::findOrFail($charger->id_location));
        $data = $request->validate([
            'tipe_konektor' => ['required', 'string', 'max:50'],
            'tipe_charging' => ['required', Rule::in(['AC', 'DC'])],
            'daya_maks_kw' => ['required', 'numeric', 'min:1'],
            'alasan' => ['required', 'string', 'min:5', 'max:500'],
        ]);
        $reason = $data['alasan'];
        unset($data['alasan']);
        $port = DB::transaction(function () use ($data, $reason, $request, $charger): Port {
            DB::table('charger')->where('id_charger', $charger->id_charger)->lockForUpdate()->first();
            $port = Port::create($data + [
                'id_charger' => $charger->id_charger,
                'nomor_port' => Port::nextNumberFor($charger->id_charger),
                'status_port' => Port::AVAILABLE,
            ]);
            AuditLog::create(['id_user' => $request->user()->id_user, 'id_location' => $charger->id_location, 'aksi' => 'buat_port', 'entitas' => 'port', 'id_entitas' => (string) $port->id_port, 'data_sebelum' => [], 'data_sesudah' => $port->only(['nomor_port', 'tipe_konektor', 'tipe_charging', 'daya_maks_kw', 'status_port']), 'alasan' => $reason]);

            return $port;
        });
        app(\App\Services\StationAutoActivationService::class)->activateIfReady(Location::findOrFail($charger->id_location));

        return response()->json(['message' => 'Port berhasil ditambahkan.', 'data' => $port], 201);
    }

    /** Memperbarui unit charger dengan pemeriksaan sesi aktif sebelum perubahan status. */
    public function updateCharger(Request $request, Charger $charger): JsonResponse
    {
        $this->ensureStaff($request);
        $this->ensureStationAccess($request, Location::findOrFail($charger->id_location));

        $data = $request->validate([
            'kode_perangkat' => ['sometimes', 'string', 'max:12', Rule::unique('charger', 'kode_perangkat')->ignore($charger->id_charger, 'id_charger')],
            'merek_model' => ['sometimes', 'string', 'max:255'],
            'kap_tot_kw' => ['sometimes', 'integer', 'min:1'],
            'status_mesin' => ['sometimes', Rule::in(['Active', 'Maintenance', 'Offline'])],
            'alasan' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'kode_perangkat.max' => 'Kode perangkat maksimal 12 karakter.',
            'kode_perangkat.unique' => 'Kode perangkat sudah dipakai oleh charger lain.',
            'kap_tot_kw.min' => 'Kapasitas daya minimal 1 kW.',
            'alasan.required' => 'Alasan wajib diisi.',
            'alasan.min' => 'Alasan minimal 5 karakter.',
        ]);

        $activeDriverIds = [];
        if (isset($data['status_mesin']) && $charger->status_mesin === 'Active' && $data['status_mesin'] !== 'Active') {
            $activeSessions = ChargingSession::whereHas('port.charger', function ($query) use ($charger) {
                $query->where('id_charger', $charger->id_charger);
            })->where('status', 'Berlangsung')->get();
            $activeDriverIds = $activeSessions->pluck('id_user')->all();

            foreach ($activeSessions as $activeSession) {
                $settlement = app(ChargingSessionController::class)->stopByOperator($request, $activeSession);
                if ($settlement->getStatusCode() >= 400) {
                    throw ValidationException::withMessages(['sesi' => $settlement->getData()->message ?? 'Sesi aktif tidak dapat diselesaikan.']);
                }
            }
        }

        $reason = $data['alasan'];
        unset($data['alasan']);
        $before = $charger->only(['kode_perangkat', 'merek_model', 'kap_tot_kw', 'status_mesin']);
        $charger->update($data);
        $after = $charger->fresh()->only(array_keys($before));

        if (isset($data['status_mesin']) && in_array($data['status_mesin'], ['Maintenance', 'Offline'], true) && ($before['status_mesin'] ?? null) !== $data['status_mesin']) {
            try {
                app(NotificationService::class)->notifyChargerIssue($charger->fresh(), $data['status_mesin'], $reason, $activeDriverIds);
            } catch (\Throwable $e) {
                \Log::warning('Gagal mengirim notifikasi charger: '.$e->getMessage());
            }
        }
        if ($before !== $after) {
            AuditLog::create([
                'id_user' => $request->user()->id_user,
                'id_location' => $charger->id_location,
                'aksi' => 'ubah_data_charger',
                'entitas' => 'charger',
                'id_entitas' => (string) $charger->id_charger,
                'data_sebelum' => $before,
                'data_sesudah' => $after,
                'alasan' => $reason,
            ]);
        }

        app(\App\Services\StationAutoActivationService::class)->activateIfReady(Location::findOrFail($charger->id_location));

        return response()->json([
            'message' => 'Status unit charger berhasil diperbarui.',
            'data' => $this->presentCharger($charger->fresh('ports')),
        ]);
    }

    /** Memperbarui detail teknis port dengan alasan dan jejak audit wajib. */
    public function updatePort(Request $request, Port $port): JsonResponse
    {
        $this->ensureStaff($request);
        $charger = Charger::findOrFail($port->id_charger);
        $this->ensureStationAccess($request, Location::findOrFail($charger->id_location));

        $data = $request->validate([
            'tipe_konektor' => ['sometimes', 'string', 'max:50'],
            'tipe_charging' => ['sometimes', Rule::in(['AC', 'DC'])],
            'daya_maks_kw' => ['sometimes', 'numeric', 'min:1'],
            'status_port' => ['sometimes', Rule::in(['Available', 'Out of Order', 'Maintenance'])],
            'alasan' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $activeDriverIds = [];
        if (isset($data['status_port']) && $data['status_port'] !== $port->status_port && $data['status_port'] !== Port::AVAILABLE) {
            $activeSession = ChargingSession::where('id_port', $port->id_port)->where('status', 'Berlangsung')->first();
            $activeDriverIds = $activeSession ? [$activeSession->id_user] : [];
            if ($activeSession) {
                $settlement = app(ChargingSessionController::class)->stopByOperator($request, $activeSession);
                if ($settlement->getStatusCode() >= 400) {
                    throw ValidationException::withMessages(['sesi' => $settlement->getData()->message ?? 'Sesi aktif tidak dapat diselesaikan.']);
                }
            }
        }

        $reason = $data['alasan'];
        unset($data['alasan']);
        $before = $port->only(['nomor_port', 'tipe_konektor', 'tipe_charging', 'daya_maks_kw', 'status_port']);
        $port->update($data);
        $after = $port->fresh()->only(array_keys($before));

        if (isset($data['status_port']) && in_array($data['status_port'], ['Out of Order', 'Maintenance'], true) && ($before['status_port'] ?? null) !== $data['status_port']) {
            try {
                app(NotificationService::class)->notifyChargerIssue($charger, $data['status_port'], $reason, $activeDriverIds);
            } catch (\Throwable $e) {
                \Log::warning('Gagal mengirim notifikasi charger: '.$e->getMessage());
            }
        }

        if ($before !== $after) {
            AuditLog::create([
                'id_user' => $request->user()->id_user,
                'id_location' => $charger->id_location,
                'aksi' => 'ubah_data_port',
                'entitas' => 'port',
                'id_entitas' => (string) $port->id_port,
                'data_sebelum' => $before,
                'data_sesudah' => $after,
                'alasan' => $reason,
            ]);
        }

        app(\App\Services\StationAutoActivationService::class)->activateIfReady(Location::findOrFail($charger->id_location));

        return response()->json([
            'message' => 'Data teknis port berhasil diperbarui.',
            'data' => $port->fresh(),
        ]);
    }

    /** Menjadwalkan tarif baru untuk lokasi tanpa mengubah tarif sesi yang sudah berjalan. */
    public function updateTarif(Request $request, Location $station): JsonResponse
    {
        $this->ensureStaff($request);
        $this->ensureStationAccess($request, $station);

        $data = $request->validate([
            'harga_per_kwh' => ['required', 'integer', 'min:1000'],
            'biaya_minimum' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'biaya_parkir_flat' => ['required', 'integer', 'min:0', 'max:100000'],
            'mode' => ['required', Rule::in(['immediate', 'scheduled'])],
            'effective_at' => ['required_if:mode,scheduled', 'date', 'after:now'],
        ], [
            'biaya_parkir_flat.max' => 'Parkir flat maksimal Rp100.000 per sesi.',
        ]);
        $data['biaya_minimum'] = (int) ($data['biaya_minimum'] ?? 0);
        $tarif = app(TariffScheduleService::class)->create($station, $request->user(), $data);
        app(\App\Services\StationAutoActivationService::class)->activateIfReady($station);

        return response()->json([
            'message' => 'Tarif baru berhasil disimpan.',
            'data' => $tarif,
        ], 201);
    }

    /** Mengubah jadwal tarif yang belum berlaku pada station yang dapat dikelola staf. */
    public function rescheduleTarif(Request $request, Tarif $tarif): JsonResponse
    {
        $this->ensureStaff($request);
        $station = Location::findOrFail($tarif->id_location);
        $this->ensureStationAccess($request, $station);
        $data = $request->validate([
            'harga_per_kwh' => ['required', 'integer', 'min:1000'],
            'biaya_minimum' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'biaya_parkir_flat' => ['required', 'integer', 'min:0', 'max:100000'],
            'effective_at' => ['required', 'date', 'after:now'],
        ], [
            'biaya_parkir_flat.max' => 'Parkir flat maksimal Rp100.000 per sesi.',
        ]);
        $data['biaya_minimum'] = (int) ($data['biaya_minimum'] ?? $tarif->biaya_minimum ?? 0);

        $updatedTariff = app(TariffScheduleService::class)->reschedule($tarif, $request->user(), $data);
        app(\App\Services\StationAutoActivationService::class)->activateIfReady($station);

        return response()->json(['message' => 'Jadwal tarif berhasil diperbarui.', 'data' => $updatedTariff]);
    }

    /** Membatalkan tarif terjadwal sebelum waktu berlakunya. */
    public function cancelTarif(Request $request, Tarif $tarif): JsonResponse
    {
        $this->ensureStaff($request);
        $this->ensureStationAccess($request, Location::findOrFail($tarif->id_location));
        app(TariffScheduleService::class)->cancelScheduled($tarif, $request->user());

        return response()->json(['message' => 'Jadwal tarif berhasil dibatalkan.']);
    }

    /** Membuat akun operator dan data penugasannya dalam transaksi database. */
    public function createOperator(Request $request): JsonResponse
    {
        $this->ensureAdmin($request);

        $data = $request->validate([
            'nama_lengkap' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'regex:/^[a-z0-9][a-z0-9._-]*@ops\.ac\.id$/', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'regex:/^(?=.*[A-Za-z])(?=.*\d).+$/'],
            'nomor_telepon' => ['required', 'string', 'regex:/^[0-9]{8,15}$/'],
            'id_locations' => ['sometimes', 'array'],
            'id_locations.*' => ['integer', 'distinct', 'exists:location,id_location'],
        ], [
            'nomor_telepon.regex' => 'Nomor telepon 8 sampai 15 digit angka.',
            'password.min' => 'Password minimal 8 karakter dan harus mengandung huruf serta angka.',
            'password.regex' => 'Password minimal 8 karakter dan harus mengandung huruf serta angka.',
            'email.email' => 'Gunakan huruf, angka, titik, garis bawah, atau tanda hubung sebelum @ops.ac.id.',
            'email.regex' => 'Gunakan huruf, angka, titik, garis bawah, atau tanda hubung sebelum @ops.ac.id.',
            'email.unique' => 'Email Operator sudah terdaftar.',
        ]);

        $operator = DB::transaction(function () use ($data, $request): User {
            $user = User::create([
                'id_user' => $this->nextUserId('OPS'),
                'email' => $data['email'],
                'email_verified_at' => now(),
                'password' => Hash::make($data['password']),
                'peran' => 'operator',
                'status_akun' => 'Aktif', // Format Kapital
            ]);

            UserProfile::create([
                'id_user' => $user->id_user,
                'nama_lengkap' => $data['nama_lengkap'],
                'nomor_telepon' => $data['nomor_telepon'],
                'alamat' => 'Belum diisi',
                'tanggal_lahir' => '2000-01-01',
            ]);

            foreach ($data['id_locations'] ?? [] as $locationId) {
                StationOperator::create([
                    'id_user' => $user->id_user,
                    'id_location' => $locationId,
                ]);
            }

            AuditLog::create([
                'id_user' => $request->user()->id_user,
                'aksi' => 'buat_operator',
                'entitas' => 'operator',
                'id_entitas' => $user->id_user,
                'data_sebelum' => [],
                'data_sesudah' => [
                    'id_user' => $user->id_user,
                    'email' => $user->email,
                    'status_akun' => $user->status_akun,
                    'id_locations' => $data['id_locations'] ?? [],
                ],
            ]);

            return $user->load('profile');
        });

        foreach ($data['id_locations'] ?? [] as $locationId) {
            app(\App\Services\StationAutoActivationService::class)->activateIfReady(Location::findOrFail($locationId));
        }

        app(NotificationService::class)->notifyOperatorCreated($operator);

        return response()->json([
            'message' => 'Akun operator berhasil dibuat.',
            'data' => $operator,
        ], 201);
    }

    /** Mengubah lokasi kerja yang ditugaskan kepada operator. */
    public function assignOperator(Request $request, string $operator): JsonResponse
    {
        $this->ensureAdmin($request);

        $user = User::where('id_user', $operator)->where('peran', 'operator')->firstOrFail();

        $data = $request->validate([
            'id_locations' => ['required', 'array'],
            'id_locations.*' => ['integer', 'distinct', 'exists:location,id_location'],
        ]);
        $before = StationOperator::where('id_user', $user->id_user)
            ->pluck('id_location')
            ->map(fn ($id) => (int) $id)
            ->all();
        DB::transaction(function () use ($data, $request, $user, $before): void {
            StationOperator::where('id_user', $user->id_user)->delete();
            foreach ($data['id_locations'] as $locationId) {
                StationOperator::create(['id_user' => $user->id_user, 'id_location' => $locationId]);
            }
            AuditLog::create([
                'id_user' => $request->user()->id_user,
                'aksi' => 'ubah_penugasan_operator',
                'entitas' => 'operator',
                'id_entitas' => $user->id_user,
                'data_sebelum' => ['id_locations' => $before],
                'data_sesudah' => ['id_locations' => $data['id_locations']],
            ]);
        });

        foreach (array_unique(array_merge($before, $data['id_locations'])) as $locationId) {
            app(\App\Services\StationAutoActivationService::class)->activateIfReady(Location::findOrFail($locationId));
        }

        return response()->json([
            'message' => 'Penugasan station operator berhasil diperbarui.',
            'data' => collect($this->operators())->firstWhere('id_user', $user->id_user),
        ]);
    }

    /** Mengganti seluruh daftar Operator pada satu station tanpa mengubah penugasan station lain. */
    public function assignStationOperators(Request $request, Location $station): JsonResponse
    {
        $this->ensureAdmin($request);
        $data = $request->validate([
            'id_operators' => ['present', 'array'],
            'id_operators.*' => ['string', 'distinct', Rule::exists('users', 'id_user')->where(fn ($query) => $query->where('peran', 'operator'))],
        ]);
        $operatorIds = collect($data['id_operators'])->values()->all();
        if ($station->status_loc === 'Aktif' && $operatorIds === []) {
            throw ValidationException::withMessages([
                'id_operators' => 'Station aktif harus memiliki minimal satu Operator. Nonaktifkan station atau tetapkan petugas pengganti terlebih dahulu.',
            ]);
        }
        $inactiveSelected = User::whereIn('id_user', $operatorIds)->where('status_akun', '!=', 'Aktif')->exists();
        if ($inactiveSelected) {
            throw ValidationException::withMessages(['id_operators' => 'Hanya akun Operator aktif yang dapat ditugaskan ke station.']);
        }

        $before = StationOperator::where('id_location', $station->id_location)->pluck('id_user')->all();
        DB::transaction(function () use ($operatorIds, $before, $request, $station): void {
            StationOperator::where('id_location', $station->id_location)->delete();
            foreach ($operatorIds as $operatorId) {
                StationOperator::create(['id_user' => $operatorId, 'id_location' => $station->id_location]);
            }
            $after = StationOperator::where('id_location', $station->id_location)->pluck('id_user')->all();
            if (collect($before)->sort()->values()->all() !== collect($after)->sort()->values()->all()) {
                AuditLog::create([
                    'id_user' => $request->user()->id_user,
                    'id_location' => $station->id_location,
                    'aksi' => 'ubah_petugas_station',
                    'entitas' => 'station',
                    'id_entitas' => (string) $station->id_location,
                    'data_sebelum' => ['id_operators' => $before],
                    'data_sesudah' => ['id_operators' => $after],
                ]);
            }
        });

        app(\App\Services\StationAutoActivationService::class)->activateIfReady($station);

        return response()->json(['message' => 'Daftar petugas station berhasil diperbarui.']);
    }

    /** Memperbarui data kontak akun operator dari panel admin. */
    /** Memvalidasi dan menyimpan profil Operator bersama jejak audit dalam satu transaksi. */
    public function updateOperator(Request $request, string $operator): JsonResponse
    {
        $this->ensureAdmin($request);

        $user = User::where('id_user', $operator)->where('peran', 'operator')->firstOrFail();
        $profile = $user->profile;

        $data = $request->validate([
            'nama_lengkap' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'email', 'regex:/^[a-z0-9][a-z0-9._-]*@ops\.ac\.id$/', 'max:255', 'unique:users,email,'.$user->id_user.',id_user'],
            'nomor_telepon' => ['sometimes', 'required', 'string', 'regex:/^[0-9]{8,15}$/'],
            'alamat' => ['sometimes', 'nullable', 'string', 'max:255'],
        ], [
            'nomor_telepon.regex' => 'Nomor telepon 8 sampai 15 digit angka.',
            'email.regex' => 'Email Operator harus menggunakan domain @ops.ac.id.',
            'email.unique' => 'Email Operator sudah digunakan akun lain.',
        ]);

        // Email, profil, dan audit disimpan bersama agar perubahan akun tidak tersimpan sebagian.
        DB::transaction(function () use ($data, $profile, $request, $user): void {
            $before = [
                'email' => $user->email,
                'nama_lengkap' => $profile?->nama_lengkap,
                'nomor_telepon' => $profile?->nomor_telepon,
                'alamat' => $profile?->alamat,
            ];

            if (array_key_exists('email', $data)) {
                $user->email = $data['email'];
                $user->save();
            }

            $profileData = array_intersect_key($data, array_flip(['nama_lengkap', 'nomor_telepon', 'alamat']));
            if ($profileData !== []) {
                if ($profile) {
                    $profile->update($profileData);
                } else {
                    UserProfile::create(array_merge(['id_user' => $user->id_user], $profileData));
                }
            }

            $updatedUser = $user->fresh(['profile']);
            $after = [
                'email' => $updatedUser->email,
                'nama_lengkap' => $updatedUser->profile?->nama_lengkap,
                'nomor_telepon' => $updatedUser->profile?->nomor_telepon,
                'alamat' => $updatedUser->profile?->alamat,
            ];

            AuditLog::create([
                'id_user' => $request->user()->id_user,
                'aksi' => 'ubah_data_operator',
                'entitas' => 'operator',
                'id_entitas' => $user->id_user,
                'data_sebelum' => $before,
                'data_sesudah' => $after,
            ]);
        });

        return response()->json([
            'message' => 'Data operator berhasil diperbarui.',
            'data' => collect($this->operators())->firstWhere('id_user', $user->id_user),
        ]);
    }

    /** Mengaktifkan atau menonaktifkan akun operator dari panel admin. */
    public function updateOperatorStatus(Request $request, string $operator): JsonResponse
    {
        $this->ensureAdmin($request);

        $user = User::where('id_user', $operator)->where('peran', 'operator')->firstOrFail();

        $data = $request->validate([
            'status_akun' => ['required', Rule::in(['Aktif', 'Nonaktif'])],
        ]);

        if ($data['status_akun'] !== 'Aktif') {
            $activeStations = StationOperator::where('id_user', $user->id_user)
                ->pluck('id_location')
                ->all();

            foreach ($activeStations as $locationId) {
                $otherActiveOperators = StationOperator::where('id_location', $locationId)
                    ->where('id_user', '!=', $user->id_user)
                    ->whereHas('user', fn ($query) => $query->where('peran', 'operator')->where('status_akun', 'Aktif'))
                    ->exists();

                $stationActive = Location::where('id_location', $locationId)->where('status_loc', 'Aktif')->exists();
                if ($stationActive && ! $otherActiveOperators) {
                    throw ValidationException::withMessages([
                        'status_akun' => 'Operator ini adalah petugas aktif terakhir pada station aktif. Tetapkan pengganti sebelum menonaktifkan.',
                    ]);
                }
            }
        }

        $oldStatus = $user->status_akun;
        $user->update(['status_akun' => $data['status_akun']]);

        if ($data['status_akun'] !== 'Aktif') {
            $user->tokens()->delete();
        }

        AuditLog::create([
            'id_user' => $request->user()->id_user,
            'aksi' => 'ubah_status_operator',
            'entitas' => 'operator',
            'id_entitas' => $user->id_user,
            'data_sebelum' => ['status_akun' => $oldStatus],
            'data_sesudah' => ['status_akun' => $user->status_akun],
        ]);

        return response()->json([
            'message' => "Status akun operator berhasil diubah menjadi {$data['status_akun']}.",
            'data' => collect($this->operators())->firstWhere('id_user', $user->id_user),
        ]);
    }

    /** Mengumpulkan aktivitas transaksi, charging, dan gangguan untuk audit admin. */
    public function auditLogs(Request $request): JsonResponse
    {
        $this->ensureAdmin($request);

        $filters = $request->validate([
            'aktor' => ['sometimes', 'string', 'max:100'],
            'entitas' => ['sometimes', 'string', 'max:80'],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
            'search' => ['sometimes', 'string', 'max:100'],
        ]);

        // 1. Audit Transaksi Sesi Pengisian & Pembayaran
        $transaksiQuery = ChargingSession::with(['charger.location', 'user.profile', 'payment'])
            ->latest('created_at')
            ->limit(50);

        if (isset($filters['from'])) {
            $transaksiQuery->whereDate('created_at', '>=', $filters['from']);
        }
        if (isset($filters['to'])) {
            $transaksiQuery->whereDate('created_at', '<=', $filters['to']);
        }
        if (isset($filters['aktor'])) {
            $aktor = $filters['aktor'];
            $transaksiQuery->whereHas('user.profile', fn ($q) => $q->where('nama_lengkap', 'like', "%{$aktor}%"));
        }
        if (isset($filters['search'])) {
            $search = $filters['search'];
            $transaksiQuery->where(function ($q) use ($search) {
                $q->whereHas('charger', fn ($c) => $c->where('kode_perangkat', 'like', "%{$search}%"))
                    ->orWhereHas('charger.location', fn ($l) => $l->where('nama_lokasi', 'like', "%{$search}%"));
            });
        }

        $transaksiLogs = $transaksiQuery->get()
            ->map(function ($s) {
                return [
                    'id' => 'TRX-'.$s->id_session,
                    'kategori' => 'Transaksi Charging',
                    'aktor' => $s->user?->profile?->nama_lengkap ?? $s->id_user,
                    'stasiun' => $s->charger?->location?->nama_lokasi ?? 'Stasiun SPKLU',
                    'detail' => "Sesi di {$s->charger?->kode_perangkat}\nEnergi: {$s->total_energi_kwh} kWh\nStatus: {$s->status}",
                    'nominal' => $s->payment?->total_bayar ?? $s->saldo_hold,
                    'status' => $s->status,
                    'timestamp' => $s->created_at ? $s->created_at->format('Y-m-d H:i:s') : '-',
                ];
            });

        // 2. Audit Perubahan Tarif
        $tarifQuery = AuditLog::with(['user.profile', 'location'])
            ->where('entitas', 'tarif')
            ->latest('created_at')
            ->limit(50);

        if (isset($filters['from'])) {
            $tarifQuery->whereDate('created_at', '>=', $filters['from']);
        }
        if (isset($filters['to'])) {
            $tarifQuery->whereDate('created_at', '<=', $filters['to']);
        }
        if (isset($filters['aktor'])) {
            $aktor = $filters['aktor'];
            $tarifQuery->whereHas('user.profile', fn ($q) => $q->where('nama_lengkap', 'like', "%{$aktor}%"));
        }
        if (isset($filters['entitas'])) {
            $tarifQuery->where('entitas', $filters['entitas']);
        }

        $tarifLogs = $tarifQuery->get()
            ->map(function (AuditLog $log) {
                return [
                    'id' => 'AUD-'.$log->id_audit,
                    'kategori' => 'Perubahan Tarif',
                    'aktor' => $log->user?->profile?->nama_lengkap ?? $log->user?->email ?? 'Akun dihapus',
                    'stasiun' => $log->location?->nama_lokasi ?? 'Station dihapus',
                    'detail' => ucwords(str_replace('_', ' ', $log->aksi))."\nSebelum: ".$this->formatAuditData($log->data_sebelum)."\nSesudah: ".$this->formatAuditData($log->data_sesudah).($log->alasan ? "\nAlasan: ".$log->alasan : ''),
                    'nominal' => ($log->data_sesudah ?? [])['harga_per_kwh'] ?? 0,
                    'status' => ucwords(str_replace('_', ' ', $log->aksi)),
                    'timestamp' => $log->created_at?->format('Y-m-d H:i:s') ?? '-',
                ];
            });

        $changeQuery = AuditLog::with(['user.profile', 'location'])
            ->whereIn('entitas', ['station', 'charger', 'port', 'operator', 'charging_session', 'system_config'])
            ->latest('created_at')
            ->limit(100);

        if (isset($filters['entitas'])) {
            $changeQuery->where('entitas', $filters['entitas']);
        }
        if (isset($filters['from'])) {
            $changeQuery->whereDate('created_at', '>=', $filters['from']);
        }
        if (isset($filters['to'])) {
            $changeQuery->whereDate('created_at', '<=', $filters['to']);
        }
        if (isset($filters['aktor'])) {
            $aktor = $filters['aktor'];
            $changeQuery->whereHas('user.profile', fn ($q) => $q->where('nama_lengkap', 'like', "%{$aktor}%"));
        }

        $changeLogs = $changeQuery->get()
            ->map(fn (AuditLog $log): array => [
                'id' => 'AUD-'.$log->id_audit,
                'kategori' => str_replace('_', ' ', $log->aksi),
                'aktor' => $log->user?->profile?->nama_lengkap ?? $log->user?->email ?? 'Akun dihapus',
                'stasiun' => $log->location?->nama_lokasi ?? '—',
                'detail' => 'Sebelum: '.$this->formatAuditData($log->data_sebelum)."\nSesudah: ".$this->formatAuditData($log->data_sesudah).($log->alasan ? "\nAlasan: ".$log->alasan : ''),
                'nominal' => 0,
                'status' => 'Tercatat',
                'timestamp' => $log->created_at?->format('Y-m-d H:i:s') ?? '-',
            ]);

        // 3. Audit Gangguan Perangkat (Error Log)
        $gangguanQuery = DB::table('error_log')
            ->join('charger', 'error_log.id_charger', '=', 'charger.id_charger')
            ->leftJoin('location', 'charger.id_location', '=', 'location.id_location')
            ->leftJoin('users', 'error_log.id_user', '=', 'users.id_user')
            ->leftJoin('user_profile', 'users.id_user', '=', 'user_profile.id_user')
            ->select('error_log.*', 'charger.kode_perangkat', 'location.nama_lokasi', 'user_profile.nama_lengkap as nama_pelapor');

        if (isset($filters['from'])) {
            $gangguanQuery->whereDate('error_log.created_at', '>=', $filters['from']);
        }
        if (isset($filters['to'])) {
            $gangguanQuery->whereDate('error_log.created_at', '<=', $filters['to']);
        }
        if (isset($filters['aktor'])) {
            $gangguanQuery->where('user_profile.nama_lengkap', 'like', "%{$filters['aktor']}%");
        }

        $gangguanLogs = $gangguanQuery
            ->latest('error_log.created_at')
            ->limit(50)
            ->get()
            ->map(function ($g) {
                return [
                    'id' => 'ERR-'.$g->id_log,
                    'kategori' => 'Gangguan Perangkat',
                    'aktor' => $g->nama_pelapor ?? 'Sistem / Sensor',
                    'stasiun' => $g->nama_lokasi ?? 'Stasiun SPKLU',
                    'detail' => "{$g->kode_perangkat}: {$g->jenis_error}\nDeskripsi: ".($g->desk_mslh ?? '-'),
                    'nominal' => 0,
                    'status' => $g->status_tanganan,
                    'timestamp' => Carbon::parse($g->created_at)->format('Y-m-d H:i:s'),
                ];
            });

        return response()->json([
            'status' => 'success',
            'data' => [
                'transaksi' => $transaksiLogs,
                'tarif' => $tarifLogs,
                'gangguan' => $gangguanLogs,
                'perubahan' => $changeLogs,
            ],
        ]);
    }

    /** Membaca konfigurasi sistem yang berlaku. */
    public function getSystemConfig(Request $request): JsonResponse
    {
        $this->ensureAdmin($request);

        return response()->json([
            'status' => 'success',
            'data' => [
                'arrival_radius_m' => (int) config('charging.arrival_radius_m', 1000),
                'require_arrival' => (bool) config('charging.require_arrival', true),
                'default_battery_kwh' => (float) config('charging.default_battery_kwh', 50),
                'simulation_speed' => (float) config('charging.simulation_speed', 60),
                'app_name' => config('app.name', 'EVChargeHub'),
            ],
        ]);
    }

    /** Memvalidasi dan menyimpan perubahan konfigurasi sistem oleh admin. */
    public function updateSystemConfig(Request $request): JsonResponse
    {
        $this->ensureAdmin($request);

        $before = [
            'arrival_radius_m' => (int) config('charging.arrival_radius_m', 1000),
            'require_arrival' => (bool) config('charging.require_arrival', true),
            'default_battery_kwh' => (float) config('charging.default_battery_kwh', 50),
            'simulation_speed' => (float) config('charging.simulation_speed', 60),
        ];

        $data = $request->validate([
            'arrival_radius_m' => ['required', 'integer', 'min:10', 'max:5000'],
            'require_arrival' => ['required', 'boolean'],
            'default_battery_kwh' => ['required', 'numeric', 'min:10', 'max:200'],
            'simulation_speed' => ['required', 'numeric', 'min:1', 'max:3600'],
        ], [
            'simulation_speed.min' => 'Kecepatan simulasi harus berada pada rentang 1 sampai 3600.',
            'simulation_speed.max' => 'Kecepatan simulasi harus berada pada rentang 1 sampai 3600.',
        ]);

        config(['charging.arrival_radius_m' => $data['arrival_radius_m']]);
        config(['charging.require_arrival' => $data['require_arrival']]);
        config(['charging.default_battery_kwh' => $data['default_battery_kwh']]);
        config(['charging.simulation_speed' => $data['simulation_speed']]);

        $envPath = base_path('.env');
        if (file_exists($envPath)) {
            $env = file_get_contents($envPath);
            if (str_contains($env, 'CHARGING_ARRIVAL_RADIUS_M=')) {
                $env = preg_replace('/^CHARGING_ARRIVAL_RADIUS_M=.*/m', "CHARGING_ARRIVAL_RADIUS_M={$data['arrival_radius_m']}", $env);
            } else {
                $env .= "\nCHARGING_ARRIVAL_RADIUS_M={$data['arrival_radius_m']}";
            }
            if (str_contains($env, 'CHARGING_REQUIRE_ARRIVAL=')) {
                $env = preg_replace('/^CHARGING_REQUIRE_ARRIVAL=.*/m', 'CHARGING_REQUIRE_ARRIVAL='.($data['require_arrival'] ? 'true' : 'false'), $env);
            } else {
                $env .= "\nCHARGING_REQUIRE_ARRIVAL=".($data['require_arrival'] ? 'true' : 'false');
            }
            if (str_contains($env, 'CHARGING_DEFAULT_BATTERY_KWH=')) {
                $env = preg_replace('/^CHARGING_DEFAULT_BATTERY_KWH=.*/m', "CHARGING_DEFAULT_BATTERY_KWH={$data['default_battery_kwh']}", $env);
            } else {
                $env .= "\nCHARGING_DEFAULT_BATTERY_KWH={$data['default_battery_kwh']}";
            }
            if (str_contains($env, 'CHARGING_SIMULATION_SPEED=')) {
                $env = preg_replace('/^CHARGING_SIMULATION_SPEED=.*/m', "CHARGING_SIMULATION_SPEED={$data['simulation_speed']}", $env);
            } else {
                $env .= "\nCHARGING_SIMULATION_SPEED={$data['simulation_speed']}";
            }
            file_put_contents($envPath, $env);
        }

        AuditLog::create([
            'id_user' => $request->user()->id_user,
            'aksi' => 'ubah_konfigurasi_sistem',
            'entitas' => 'system_config',
            'id_entitas' => 'charging',
            'data_sebelum' => $before,
            'data_sesudah' => $data,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Konfigurasi sistem berhasil diperbarui.',
            'data' => $data,
        ]);
    }

    /** Menampilkan daftar Driver dengan pencarian, filter status, dan pagination. */
    public function drivers(Request $request): JsonResponse
    {
        $this->ensureAdmin($request);

        $perPage = max(1, min((int) $request->query('per_page', 15), 50));
        $sort = $request->validate([
            'sort' => ['sometimes', Rule::in(['nama_lengkap', 'email', 'created_at', 'status_akun'])],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
        ]);
        $sortKey = $sort['sort'] ?? 'created_at';
        $direction = $sort['direction'] ?? 'desc';
        $sortColumns = [
            'nama_lengkap' => 'user_profile.nama_lengkap',
            'email' => 'users.email',
            'created_at' => 'users.created_at',
            'status_akun' => 'users.status_akun',
        ];

        $query = User::query()
            ->leftJoin('user_profile', 'user_profile.id_user', '=', 'users.id_user')
            ->where('users.peran', 'driver')
            ->select('users.*')
            ->with('profile');

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('users.email', 'like', "%{$search}%")
                    ->orWhereHas('profile', function ($profileQuery) use ($search) {
                        $profileQuery->where('nama_lengkap', 'like', "%{$search}%")
                            ->orWhere('nomor_telepon', 'like', "%{$search}%");
                    });
            });
        }

        if ($status = $request->query('status')) {
            $query->where('status_akun', $status);
        }

        $drivers = $query
            ->orderBy($sortColumns[$sortKey], $direction)
            ->orderBy('users.id_user')
            ->paginate($perPage);

        return response()->json([
            'data' => $drivers->getCollection()->map(fn (User $user) => [
                'id_user' => $user->id_user,
                'email' => $user->email,
                'status_akun' => $user->status_akun,
                'nama_lengkap' => $user->profile?->nama_lengkap,
                'nomor_telepon' => $user->profile?->nomor_telepon,
                'created_at' => $user->created_at,
            ])->values(),
            'meta' => [
                'current_page' => $drivers->currentPage(),
                'last_page' => $drivers->lastPage(),
                'per_page' => $drivers->perPage(),
                'total' => $drivers->total(),
            ],
        ]);
    }

    /** Menampilkan detail Driver beserta kendaraan dan ringkasan dompet. */
    public function driver(Request $request, string $id): JsonResponse
    {
        $this->ensureAdmin($request);

        $user = User::where('id_user', $id)->where('peran', 'driver')->firstOrFail();
        $wallet = Dompet::where('id_user', $user->id_user)->first();

        $sessions = ChargingSession::with(['charger.location', 'payment'])
            ->where('id_user', $user->id_user)
            ->latest('waktu_mulai')
            ->limit(10)
            ->get()
            ->map(fn (ChargingSession $session) => [
                'id_session' => $session->id_session,
                'status' => $session->status,
                'energi_kwh' => (float) $session->total_energi_kwh,
                'total' => $session->payment?->total_bayar ?? $session->saldo_hold,
                'waktu_mulai' => $session->waktu_mulai?->toISOString(),
            ])->values();

        $topups = Topup::with('method')
            ->where('id_wallet', $wallet?->id_wallet)
            ->latest('waktu_topup')
            ->limit(10)
            ->get()
            ->map(fn (Topup $topup) => [
                'id_topup' => $topup->id_topup,
                'referensi' => $topup->referensi,
                'nama_metode' => $topup->method?->nama_metode,
                'nominal' => (int) $topup->nominal,
                'biaya_layanan' => (int) $topup->biaya_layanan,
                'total' => (int) $topup->nominal + (int) $topup->biaya_layanan,
                'status_topup' => $topup->status_topup,
                'waktu_topup' => $topup->waktu_topup?->toISOString(),
            ])->values();

        return response()->json([
            'data' => [
                'id_user' => $user->id_user,
                'email' => $user->email,
                'status_akun' => $user->status_akun,
                'profile' => $user->profile ? [
                    'nama_lengkap' => $user->profile->nama_lengkap,
                    'nomor_telepon' => $user->profile->nomor_telepon,
                    'alamat' => $user->profile->alamat,
                    'tanggal_lahir' => $user->profile->tanggal_lahir?->format('Y-m-d'),
                ] : null,
                'vehicles' => $user->vehicles->map(fn (Vehicle $vehicle) => [
                    'id_vehicle' => $vehicle->id_vehicle,
                    'merek' => $vehicle->merek,
                    'model' => $vehicle->model,
                    'nomor_polisi' => $vehicle->nomor_polisi,
                    'tipe_konektor' => $vehicle->tipe_konektor,
                ])->values(),
                'wallet' => $wallet ? [
                    'saldo' => (int) $wallet->saldo,
                    'saldo_hold' => (int) $wallet->saldo_hold,
                    'saldo_tersedia' => $wallet->saldoTersedia(),
                    'status_dompet' => $wallet->status_dompet,
                ] : null,
                'recent_sessions' => $sessions,
                'recent_topups' => $topups,
            ],
        ]);
    }

    /** Mengaktifkan atau menonaktifkan akun Driver dan mencatat audit. */
    public function updateDriverStatus(Request $request, string $id): JsonResponse
    {
        $this->ensureAdmin($request);

        $user = User::where('id_user', $id)->where('peran', 'driver')->firstOrFail();

        $data = $request->validate([
            'status_akun' => ['required', Rule::in(['Aktif', 'Nonaktif'])],
            'alasan' => ['sometimes', 'nullable', 'string', 'min:5', 'max:500'],
        ]);

        $oldStatus = $user->status_akun;
        $newStatus = $data['status_akun'];

        if ($newStatus === 'Nonaktif' && $oldStatus !== 'Nonaktif') {
            $activeSessions = ChargingSession::where('id_user', $user->id_user)
                ->where('status', 'Berlangsung')
                ->get();

            foreach ($activeSessions as $activeSession) {
                $settled = app(ChargingSessionController::class)->settleForAccountDeactivation($request, $activeSession);
                if ($settled instanceof JsonResponse) {
                    throw ValidationException::withMessages([
                        'sesi' => $settled->getData()->message ?? 'Sesi aktif tidak dapat diselesaikan.',
                    ]);
                }
            }

            $user->tokens()->delete();
        }

        $user->update(['status_akun' => $newStatus]);

        AuditLog::create([
            'id_user' => $request->user()->id_user,
            'aksi' => 'ubah_status_driver',
            'entitas' => 'driver',
            'id_entitas' => $user->id_user,
            'data_sebelum' => ['status_akun' => $oldStatus],
            'data_sesudah' => ['status_akun' => $user->status_akun],
            'alasan' => $data['alasan'] ?? null,
        ]);

        return response()->json([
            'message' => "Status akun Driver berhasil diubah menjadi {$newStatus}.",
            'data' => [
                'id_user' => $user->id_user,
                'status_akun' => $user->status_akun,
            ],
        ]);
    }

    /** Menampilkan semua metode pembayaran Top Up (aktif dan nonaktif). */
    public function paymentMethods(Request $request): JsonResponse
    {
        $this->ensureAdmin($request);

        $perPage = max(1, min((int) $request->query('per_page', 15), 50));
        $sort = $request->validate([
            'sort' => ['sometimes', Rule::in(['nama_metode', 'tipe_metode', 'biaya_layanan', 'status_metode', 'id_metode'])],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
        ]);
        $sortKey = $sort['sort'] ?? 'id_metode';
        $direction = $sort['direction'] ?? 'desc';
        $methods = MetodePembayaran::query()
            ->orderBy($sortKey, $direction)
            ->orderBy('id_metode')
            ->paginate($perPage);

        return response()->json([
            'data' => $methods->getCollection()
                ->map(fn (MetodePembayaran $method) => $this->presentPaymentMethod($method))
                ->values(),
            'meta' => [
                'current_page' => $methods->currentPage(),
                'last_page' => $methods->lastPage(),
                'per_page' => $methods->perPage(),
                'total' => $methods->total(),
            ],
        ]);
    }

    /** Menambah metode pembayaran Top Up baru. */
    public function storePaymentMethod(Request $request): JsonResponse
    {
        $this->ensureAdmin($request);

        $data = $request->validate([
            'nama_metode' => ['required', 'string', 'max:50'],
            'tipe_metode' => ['required', Rule::in(['ewallet', 'va'])],
            'biaya_layanan' => ['required', 'integer', 'min:0', 'max:100000'],
            'status_metode' => ['sometimes', Rule::in(['Aktif', 'Nonaktif'])],
        ]);

        $data['nama_metode'] = trim($data['nama_metode']);
        if ($data['nama_metode'] === '') {
            throw ValidationException::withMessages(['nama_metode' => 'Nama metode wajib diisi.']);
        }
        $this->assertUniquePaymentMethodName($data['nama_metode']);

        $method = MetodePembayaran::create([
            'nama_metode' => $data['nama_metode'],
            'tipe_metode' => $data['tipe_metode'],
            'biaya_layanan' => $data['biaya_layanan'],
            'status_metode' => $data['status_metode'] ?? 'Aktif',
        ]);

        AuditLog::create([
            'id_user' => $request->user()->id_user,
            'aksi' => 'buat_metode_pembayaran',
            'entitas' => 'metode_pembayaran',
            'id_entitas' => (string) $method->id_metode,
            'data_sebelum' => [],
            'data_sesudah' => $method->only(['nama_metode', 'tipe_metode', 'biaya_layanan', 'status_metode']),
        ]);

        return response()->json([
            'message' => 'Metode pembayaran berhasil dibuat.',
            'data' => $this->presentPaymentMethod($method->fresh()),
        ], 201);
    }

    /** Mengubah data metode pembayaran Top Up. */
    public function updatePaymentMethod(Request $request, int $id): JsonResponse
    {
        $this->ensureAdmin($request);

        $method = MetodePembayaran::findOrFail($id);

        $data = $request->validate([
            'nama_metode' => ['sometimes', 'required', 'string', 'max:50'],
            'tipe_metode' => ['sometimes', 'required', Rule::in(['ewallet', 'va'])],
            'biaya_layanan' => ['sometimes', 'required', 'integer', 'min:0', 'max:100000'],
            'alasan' => ['sometimes', 'nullable', 'string', 'min:5', 'max:500'],
        ]);

        if (array_key_exists('nama_metode', $data)) {
            $data['nama_metode'] = trim($data['nama_metode']);
            if ($data['nama_metode'] === '') {
                throw ValidationException::withMessages(['nama_metode' => 'Nama metode wajib diisi.']);
            }
            $this->assertUniquePaymentMethodName($data['nama_metode'], (int) $method->id_metode);
        }

        $reason = $data['alasan'] ?? null;
        unset($data['alasan']);

        $before = $method->only(['nama_metode', 'tipe_metode', 'biaya_layanan', 'status_metode']);
        $method->update($data);
        $after = $method->fresh()->only(array_keys($before));

        if ($before !== $after) {
            AuditLog::create([
                'id_user' => $request->user()->id_user,
                'aksi' => 'ubah_metode_pembayaran',
                'entitas' => 'metode_pembayaran',
                'id_entitas' => (string) $method->id_metode,
                'data_sebelum' => $before,
                'data_sesudah' => $after,
                'alasan' => $reason,
            ]);
        }

        return response()->json([
            'message' => 'Metode pembayaran berhasil diperbarui.',
            'data' => $this->presentPaymentMethod($method->fresh()),
        ]);
    }

    /** Mengaktifkan atau menonaktifkan metode pembayaran Top Up. */
    public function updatePaymentMethodStatus(Request $request, int $id): JsonResponse
    {
        $this->ensureAdmin($request);

        $method = MetodePembayaran::findOrFail($id);

        $data = $request->validate([
            'status_metode' => ['required', Rule::in(['Aktif', 'Nonaktif'])],
            'alasan' => ['sometimes', 'nullable', 'string', 'min:5', 'max:500'],
        ]);

        $oldStatus = $method->status_metode;
        $method->update(['status_metode' => $data['status_metode']]);

        AuditLog::create([
            'id_user' => $request->user()->id_user,
            'aksi' => 'ubah_status_metode_pembayaran',
            'entitas' => 'metode_pembayaran',
            'id_entitas' => (string) $method->id_metode,
            'data_sebelum' => ['status_metode' => $oldStatus],
            'data_sesudah' => ['status_metode' => $method->status_metode],
            'alasan' => $data['alasan'] ?? null,
        ]);

        return response()->json([
            'message' => 'Status metode pembayaran berhasil diperbarui.',
            'data' => $this->presentPaymentMethod($method->fresh()),
        ]);
    }

    /** Menyeragamkan field metode pembayaran yang aman ditampilkan ke klien. */
    private function presentPaymentMethod(MetodePembayaran $method): array
    {
        return [
            'id_metode' => $method->id_metode,
            'nama_metode' => $method->nama_metode,
            'tipe_metode' => $method->tipe_metode,
            'biaya_layanan' => (int) $method->biaya_layanan,
            'status_metode' => $method->status_metode,
        ];
    }

    /** Menolak nama metode yang sama tanpa membedakan huruf besar/kecil. */
    private function assertUniquePaymentMethodName(string $name, ?int $ignoreId = null): void
    {
        $exists = MetodePembayaran::query()
            ->whereRaw('LOWER(nama_metode) = ?', [mb_strtolower($name)])
            ->when($ignoreId !== null, fn ($query) => $query->where('id_metode', '!=', $ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'nama_metode' => 'Nama metode pembayaran sudah digunakan.',
            ]);
        }
    }

    /** Menolak akses jika pemanggil bukan admin atau operator aktif. */
    private function ensureStaff(Request $request): void
    {
        if (! in_array($request->user()->peran, ['operator', 'admin'], true)) {
            abort(403, 'Hanya operator atau admin yang dapat mengakses dashboard operasional.');
        }
    }

    /** Menolak akses ke operasi khusus jika pemanggil bukan admin. */
    private function ensureAdmin(Request $request): void
    {
        if ($request->user()->peran !== 'admin') {
            abort(403, 'Hanya admin yang dapat mengelola akun operator.');
        }
    }

    /** Mengubah data audit menjadi teks yang mudah dibaca pada dashboard admin. */
    private function formatAuditData(?array $data): string
    {
        if (empty($data)) {
            return '-';
        }

        $parts = [];
        foreach ($data as $key => $value) {
            $label = ucwords(str_replace('_', ' ', (string) $key));
            if (is_numeric($value) && (str_contains(strtolower((string) $key), 'harga') || str_contains(strtolower((string) $key), 'biaya'))) {
                $value = 'Rp'.number_format((float) $value, 0, ',', '.');
            }
            if (is_array($value)) {
                $value = implode(', ', $value);
            } elseif (is_bool($value)) {
                $value = $value ? 'Ya' : 'Tidak';
            } elseif ($value === null) {
                $value = '-';
            }

            $parts[] = "{$label}: {$value}";
        }

        return implode("\n", $parts);
    }

    /** Mengubah model lokasi beserta charger menjadi format dashboard. */
    private function presentStation(Location $location): array
    {
        $chargers = $location->chargers;
        $tarif = $location->tarifs->first(fn (Tarif $candidate): bool => $candidate->periode_mulai->lessThanOrEqualTo(now()) && $candidate->periode_berakhir->greaterThan(now())
        );
        $scheduledTariffs = $location->tarifs
            ->filter(fn (Tarif $candidate): bool => $candidate->periode_mulai->isFuture())
            ->values()
            ->map(fn (Tarif $candidate): array => [
                'id_tarif' => $candidate->id_tarif,
                'harga_per_kwh' => $candidate->harga_per_kwh,
                'biaya_minimum' => $candidate->biaya_minimum,
                'biaya_parkir_flat' => $candidate->biaya_parkir_flat,
                'periode_mulai' => $candidate->periode_mulai,
                'periode_berakhir' => $candidate->periode_berakhir,
            ]);

        return [
            'id_location' => $location->id_location,
            'nama_lokasi' => $location->nama_lokasi,
            'kode_station' => $location->kode_station,
            'alamat' => $location->alamat,
            'latitude' => (float) $location->latitude,
            'longitude' => (float) $location->longitude,
            'status' => $location->status_loc,
            'fasilitas' => $location->fasilitas,
            'foto' => $location->foto ? Storage::url($location->foto) : null,
            'jam_buka' => substr((string) $location->jam_buka, 0, 5),
            'jam_tutup' => substr((string) $location->jam_tutup, 0, 5),
            'charger_total' => $chargers->count(),
            'charger_tersedia' => $chargers->where('status_mesin', 'Active')->count(),
            'charger_gangguan' => $chargers->whereIn('status_mesin', ['Maintenance', 'Offline'])->count(),
            'tarif' => $tarif ? [
                'id_tarif' => $tarif->id_tarif,
                'harga_per_kwh' => $tarif->harga_per_kwh,
                'biaya_minimum' => $tarif->biaya_minimum,
                'biaya_parkir_flat' => $tarif->biaya_parkir_flat,
            ] : null,
            'tarif_terjadwal' => $scheduledTariffs,
            'chargers' => $chargers->map(fn (Charger $charger) => $this->presentCharger($charger))->values(),
        ];
    }

    /** Menyusun data unit charger, port, sesi aktif, dan gangguannya. */
    private function presentCharger(Charger $charger): array
    {
        return [
            'id_charger' => $charger->id_charger,
            'kode_perangkat' => $charger->kode_perangkat,
            'merek_model' => $charger->merek_model,
            'kap_tot_kw' => $charger->kap_tot_kw,
            'status' => $charger->status_mesin,
            // Menyertakan relasi ports agar dasbor operasional tahu port apa saja di dalam mesin ini
            'ports' => $charger->relationLoaded('ports') ? $charger->ports->map(fn ($port) => [
                'id_port' => $port->id_port,
                'nomor_port' => $port->nomor_port,
                'tipe_konektor' => $port->tipe_konektor,
                'tipe_charging' => $port->tipe_charging,
                'daya_maks_kw' => $port->daya_maks_kw,
                'status_port' => $port->status_port,
            ])->values() : [],
        ];
    }

    /** Menghasilkan daftar operator beserta station penugasannya. */
    private function operators(): array
    {
        $assignments = DB::table('station_operators')
            ->join('location', 'station_operators.id_location', '=', 'location.id_location')
            ->select('station_operators.id_user', 'station_operators.id_location', 'location.nama_lokasi')
            ->get()
            ->groupBy('id_user');

        return User::with('profile')
            ->where('peran', 'operator')
            ->orderBy('id_user')
            ->get()
            ->map(fn (User $user) => [
                'id_locations' => $assignments->get($user->id_user, collect())->pluck('id_location')->map(fn ($id) => (int) $id)->values(),
                'nama_lokasi' => $assignments->get($user->id_user, collect())->pluck('nama_lokasi')->values(),
                'id_user' => $user->id_user,
                'email' => $user->email,
                'status_akun' => $user->status_akun,
                'nama_lengkap' => $user->profile?->nama_lengkap ?? $user->email,
                'nomor_telepon' => $user->profile?->nomor_telepon,
                'alamat' => $user->profile?->alamat,
            ])
            ->values()
            ->all();
    }

    /** Mengembalikan lingkup station untuk staf; null berarti Admin memiliki lingkup global. */
    private function accessibleLocationIds(Request $request): ?array
    {
        if ($request->user()->peran === 'admin') {
            return null;
        }

        return StationOperator::where('id_user', $request->user()->id_user)
            ->pluck('id_location')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /** Menolak perubahan jika Operator tidak ditugaskan pada station tersebut. */
    private function ensureStationAccess(Request $request, Location $station): void
    {
        if ($request->user()->peran === 'admin') {
            return;
        }

        $assigned = StationOperator::where('id_user', $request->user()->id_user)
            ->where('id_location', $station->id_location)
            ->exists();
        if (! $assigned) {
            abort(403, 'Station ini tidak termasuk penugasan akun Anda.');
        }
    }

    /** Membuat ID akun berikutnya dengan prefix peran yang diberikan. */
    private function nextUserId(string $prefix): string
    {
        $year = date('Y');
        $lastUser = User::where('id_user', 'LIKE', "{$prefix}-{$year}-%")
            ->orderBy('id_user', 'desc')
            ->first();
        $lastNumber = $lastUser ? (int) substr($lastUser->id_user, -4) : 0;

        return "{$prefix}-{$year}-".str_pad((string) ($lastNumber + 1), 4, '0', STR_PAD_LEFT);
    }
}
