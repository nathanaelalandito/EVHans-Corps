import { Fragment, useCallback, useEffect, useMemo, useRef, useState } from 'react';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import './operatorAdminDashboard.css';
import { FaMapMarkerAlt, FaChartBar, FaUsers, FaCog, FaShieldAlt, FaBolt, FaTags, FaExclamationTriangle, FaHome, FaTimes, FaEdit, FaPlus, FaSearch, FaDownload } from 'react-icons/fa';
import { 
    assignOperatorStation, 
    createOperator, 
    createStation, 
    createTarif, 
    getOperationsDashboard, 
    getOperationsReport,
    getOperationsReportTransactions,
    searchStationLocations,
    updateCharger, 
    updatePort,
    updateStation,
    updateOperatorStatus,
    updateOperatorProfile,
    getAuditLogs,
    createCharger,
    createPort,
    assignStationOperators,
    getSystemConfig,
    updateSystemConfig,
    updateScheduledTarif,
    cancelScheduledTarif,
    getDrivers,
    getDriverDetail,
    updateDriverStatus,
    getPaymentMethods,
    createPaymentMethod,
    updatePaymentMethod,
    updatePaymentMethodStatus
} from './api/operations';
import { PHONE_MAX_DIGITS, PHONE_PATTERN, PHONE_VALIDATION_MESSAGE, normalizePhone } from './utils/phone';
import { nextPortNumber } from './utils/portNumbering';
import { createOperationsReportPdf, operationsReportPdfName } from './utils/operationsReportPdf';
import NotificationsBell from './NotificationsBell';
import MalfunctionReportModal from './MalfunctionReportModal';

const STATION_STATUS = ['Aktif', 'Nonaktif', 'Maintenance', 'Gangguan'];
const CHARGER_STATUS = ['Active', 'Maintenance', 'Offline'];
const DEFAULT_MAP_POINT = { latitude: -7.8014, longitude: 110.3644 };
const OPERATOR_EMAIL_DOMAIN = '@ops.ac.id';
const OPERATOR_EMAIL_LOCAL_PATTERN = /^[a-z0-9][a-z0-9._-]*$/;
const OPERATOR_PASSWORD_PATTERN = /^(?=.*[A-Za-z])(?=.*\d).{8,}$/;
const OPERATOR_PASSWORD_MESSAGE = 'Password minimal 8 karakter dan harus mengandung huruf serta angka.';
const ADMIN_TABLE_PAGE_SIZE = 10;

/** Memformat nominal rupiah untuk tampilan panel admin. */
function rupiah(value) {
    return 'Rp' + Number(value || 0).toLocaleString('id-ID');
}

/** Mengubah kode status teknis menjadi label yang mudah dibaca. */
function readableStatus(value) {
    return String(value || '-').replaceAll('_', ' ');
}

/** Menampilkan waktu ISO dari backend dalam format lokal Indonesia. */
function formatDateTime(value) {
    if (!value) return '-';
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return '-';
    return new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'short' }).format(date);
}

/** Membuat header tabel yang bisa disortir dan menyatakan arah sortir ke pembaca layar. */
function SortableTableHeader({ label, sortKey, sortState, onSort }) {
    const active = sortState.key === sortKey;
    const direction = active ? sortState.direction : null;

    return (
        <th aria-sort={direction === 'asc' ? 'ascending' : direction === 'desc' ? 'descending' : 'none'}>
            <button type="button" className="ops-sort-button" onClick={() => onSort(sortKey)}>
                <span>{label}</span>
                <span className={`ops-sort-indicator${active ? ' is-active' : ''}`} aria-hidden="true">
                    {direction === 'asc' ? '↑' : direction === 'desc' ? '↓' : '↕'}
                </span>
            </button>
        </th>
    );
}

/** Menampilkan jumlah baris dan kontrol halaman dengan pola yang sama pada semua tabel Admin. */
function TablePagination({ page, total, pageSize, onPageChange, disabled = false }) {
    const lastPage = Math.max(1, Math.ceil(total / pageSize));
    const firstRow = total === 0 ? 0 : (page - 1) * pageSize + 1;
    const lastRow = Math.min(page * pageSize, total);

    if (total === 0) return null;

    return (
        <div className="ops-form-actions ops-pagination" aria-label="Navigasi halaman tabel">
            <span className="ops-pagination-count">Menampilkan {firstRow}–{lastRow} dari {total}</span>
            <button type="button" className="ops-button-secondary ops-compact-button" disabled={disabled || page <= 1} onClick={() => onPageChange(page - 1)}>Sebelumnya</button>
            <span>Halaman {page} dari {lastPage}</span>
            <button type="button" className="ops-button-secondary ops-compact-button" disabled={disabled || page >= lastPage} onClick={() => onPageChange(page + 1)}>Berikutnya</button>
        </div>
    );
}

/** Mengubah arah sortir untuk kolom aktif atau memulai sortir baru dari urutan naik. */
function nextSortState(current, key, initialDirection = 'asc') {
    if (current.key !== key) return { key, direction: initialDirection };
    return { key, direction: current.direction === 'asc' ? 'desc' : 'asc' };
}

/** Memberi label tipe metode pembayaran yang dipakai pada alur Top Up. */
function paymentTypeLabel(value) {
    return value === 'va' ? 'Virtual Account' : 'E-Wallet';
}

/** Menjaga input nomor telepon Operator hanya berisi angka, maksimal 15 digit. */
function normalizeOperatorPhone(value) {
    return normalizePhone(value);
}

/** Mengambil bagian nama pengguna email Operator tanpa domain tetap. */
function normalizeOperatorEmailLocalPart(value) {
    return String(value || '').trim().toLowerCase().split('@')[0].replace(/[^a-z0-9._-]/g, '');
}

/** Menggabungkan nama pengguna dengan domain email Operator resmi. */
function buildOperatorEmail(localPart) {
    return `${normalizeOperatorEmailLocalPart(localPart)}${OPERATOR_EMAIL_DOMAIN}`;
}

/** Mengambil pesan validasi backend atau memakai pesan cadangan. */
function errorMessage(error, fallback) {
    const data = error?.response?.data;
    if (data?.errors) {
        const first = Object.values(data.errors)[0];
        if (Array.isArray(first) && first[0]) return first[0];
    }
    if (data?.message) return data.message;
    return fallback;
}

/** Membuat filter laporan awal untuk 30 hari terakhir dalam zona waktu lokal browser. */
function createDefaultReportFilters() {
    const toDate = new Date();
    const fromDate = new Date(toDate);
    fromDate.setDate(fromDate.getDate() - 29);
    const formatDate = (date) => new Intl.DateTimeFormat('en-CA').format(date);
    return { from: formatDate(fromDate), to: formatDate(toDate), id_location: '', id_charger: '', status_sesi: '' };
}

/** Pemilih koordinat station berbasis peta yang mengirim posisi terpilih ke form. */
function StationMapPicker({ value, onChange }) {
    const nodeRef = useRef(null);
    const mapRef = useRef(null);
    const markerRef = useRef(null);
    const [locationQuery, setLocationQuery] = useState('');
    const [locationResults, setLocationResults] = useState([]);
    const [locationSearchBusy, setLocationSearchBusy] = useState(false);
    const [locationSearchError, setLocationSearchError] = useState('');
    const point = value?.latitude && value?.longitude ? value : DEFAULT_MAP_POINT;

    useEffect(() => {
        if (!nodeRef.current || mapRef.current) return;

        const map = L.map(nodeRef.current, { zoomControl: false }).setView([point.latitude, point.longitude], 14);
        L.control.zoom({ position: 'bottomright' }).addTo(map);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; OpenStreetMap contributors',
        }).addTo(map);

        markerRef.current = L.circleMarker([point.latitude, point.longitude], {
            radius: 8,
            color: '#ffffff',
            weight: 3,
            fillColor: '#237534',
            fillOpacity: 1,
        }).addTo(map);
        map.on('click', (event) => {
            onChange({
                latitude: Number(event.latlng.lat.toFixed(7)),
                longitude: Number(event.latlng.lng.toFixed(7)),
            });
        });
        mapRef.current = map;

        setTimeout(() => map.invalidateSize(), 80);
        return () => {
            map.remove();
            mapRef.current = null;
            markerRef.current = null;
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    useEffect(() => {
        if (!mapRef.current || !markerRef.current) return;
        markerRef.current.setLatLng([point.latitude, point.longitude]);
        mapRef.current.setView([point.latitude, point.longitude], mapRef.current.getZoom());
    }, [point.latitude, point.longitude]);

    /** Menjalankan pencarian alamat hanya setelah Admin menekan tombol cari. */
    const searchLocation = async (event) => {
        event?.preventDefault?.();
        if (locationQuery.trim().length < 3) {
            setLocationSearchError('Masukkan minimal 3 karakter nama tempat atau alamat.');
            return;
        }

        setLocationSearchBusy(true);
        setLocationSearchError('');
        setLocationResults([]);
        try {
            const center = mapRef.current?.getCenter();
            const results = await searchStationLocations(locationQuery.trim(), center ? {
                latitude: center.lat,
                longitude: center.lng,
            } : null);
            setLocationResults(results);
            if (results.length === 0) {
                setLocationSearchError('Lokasi tidak ditemukan. Tambahkan nama kota atau kabupaten, misalnya “Jalan Garuda, Yogyakarta”.');
            } else {
                const firstResult = results[0];
                onChange({ latitude: firstResult.latitude, longitude: firstResult.longitude });
                setLocationSearchError(`Peta diarahkan ke hasil teratas. Ada ${results.length} hasil; pilih hasil yang paling sesuai.`);
            }
        } catch (error) {
            setLocationSearchError(error?.response?.data?.message || 'Pencarian gagal. Kamu tetap bisa memilih titik langsung pada peta.');
        } finally {
            setLocationSearchBusy(false);
        }
    };

    return (
        <div className="ops-map-picker-wrap">
            <div className="ops-map-search">
                <label htmlFor="ops-map-location-search">Cari alamat atau nama tempat</label>
                <div><input id="ops-map-location-search" name="station-location-search" autoComplete="off" value={locationQuery} onChange={(event) => { setLocationQuery(event.target.value); setLocationSearchError(''); setLocationResults([]); }} onKeyDown={(event) => { if (event.key === 'Enter') searchLocation(event); }} placeholder="Contoh: Jalan Garuda, Yogyakarta" /><button type="button" className="ops-button-primary" onClick={() => searchLocation()} disabled={locationSearchBusy}>{locationSearchBusy ? 'Mencari…' : 'Cari lokasi'}</button></div>
                <small>Tekan Enter atau Cari lokasi. Peta akan menuju hasil teratas; pilih hasil lain jika ada beberapa lokasi bernama sama.</small>
            </div>
            {locationSearchError && <p className="ops-map-search-message" role="status">{locationSearchError}</p>}
            {locationResults.length > 0 && <ul className="ops-map-search-results" aria-label="Hasil pencarian lokasi">
                {locationResults.map((result, index) => <li key={`${result.latitude}-${result.longitude}-${index}`}><button type="button" onClick={() => { onChange({ latitude: result.latitude, longitude: result.longitude }); setLocationQuery(result.label); setLocationResults([]); setLocationSearchError(''); }}><strong>{result.label}</strong><span>{result.latitude}, {result.longitude}</span></button></li>)}
            </ul>}
            <div ref={nodeRef} className="ops-map-picker" />
            <p>© OpenStreetMap contributors. Pilih hasil pencarian, geser peta, atau klik titik yang tepat. Koordinat: {point.latitude}, {point.longitude}</p>
        </div>
    );
}

/** Panel admin untuk station, charger, tarif, operator, audit, dan konfigurasi. */
export default function OperatorAdminDashboard({ user, onLogout }) {
    const role = user?.peran;
    const isAdmin = role === 'admin';
    const displayName = user?.profile?.nama_lengkap || user?.email || 'Operator';
    const [data, setData] = useState(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const [selectedStationId, setSelectedStationId] = useState(null);
    const [stationSearch, setStationSearch] = useState('');
    const [stationStatusFilter, setStationStatusFilter] = useState('all');
    const [stationPage, setStationPage] = useState(1);
    const [stationSort, setStationSort] = useState({ key: 'kode_station', direction: 'asc' });
    const [stationDetailTab, setStationDetailTab] = useState('overview');
    const [stationCreationOpen, setStationCreationOpen] = useState(false);
    const [stationCreationStep, setStationCreationStep] = useState(1);
    const [stationCreationOperatorIds, setStationCreationOperatorIds] = useState([]);
    const [stationCreationNewOperatorOpen, setStationCreationNewOperatorOpen] = useState(false);
    const [stationCreationNewOperator, setStationCreationNewOperator] = useState({ nama_lengkap: '', email: '', password: '', nomor_telepon: '' });
    const [stationCreationOperatorAccount, setStationCreationOperatorAccount] = useState(null);
    const [stationCreationTariff, setStationCreationTariff] = useState({ harga_per_kwh: '', biaya_minimum: '0', biaya_parkir_flat: '' });
    const [stationCreationReason, setStationCreationReason] = useState('');
    const [stationCreationReasonError, setStationCreationReasonError] = useState('');
    const [stationCreationFeedback, setStationCreationFeedback] = useState('');
    const [stationCreationBusy, setStationCreationBusy] = useState(false);
    const [stationCreationRecordId, setStationCreationRecordId] = useState(null);
    const [stationCreationOperatorDone, setStationCreationOperatorDone] = useState(false);
    const [stationCreationTariffDone, setStationCreationTariffDone] = useState(false);
    const [stationForm, setStationForm] = useState({
        nama_lokasi: '',
        alamat: '',
        latitude: DEFAULT_MAP_POINT.latitude,
        longitude: DEFAULT_MAP_POINT.longitude,
        jam_buka: '06:00',
        jam_tutup: '22:00',
    });
    const [editStationForm, setEditStationForm] = useState(null);
    const [editingStation, setEditingStation] = useState(false);
    const [editingChargerId, setEditingChargerId] = useState(null);
    const [expandedChargerId, setExpandedChargerId] = useState(null);
    const [chargerSort, setChargerSort] = useState({ key: 'kode_perangkat', direction: 'asc' });
    const [editingPortId, setEditingPortId] = useState(null);
    const [addingCharger, setAddingCharger] = useState(false);
    const [addingPortFor, setAddingPortFor] = useState(null);
    const [reasonAction, setReasonAction] = useState(null);
    const [reasonText, setReasonText] = useState('');
    const [stationOperatorDraft, setStationOperatorDraft] = useState([]);
    const [stationOperatorSearch, setStationOperatorSearch] = useState('');
    const [savingStationOperators, setSavingStationOperators] = useState(false);
    const [tarifForm, setTarifForm] = useState({ harga_per_kwh: '', biaya_minimum: '0', biaya_parkir_flat: '', mode: 'immediate', effective_at: '' });
    const [editingScheduledTarifId, setEditingScheduledTarifId] = useState(null);
    const [operatorForm, setOperatorForm] = useState({ nama_lengkap: '', email: '', password: '', nomor_telepon: '', id_locations: [] });
    const [operatorFormOpen, setOperatorFormOpen] = useState(false);
    const [operatorSearch, setOperatorSearch] = useState('');
    const [operatorStatusFilter, setOperatorStatusFilter] = useState('all');
    const [operatorStationFilter, setOperatorStationFilter] = useState('all');
    const [operatorPage, setOperatorPage] = useState(1);
    const [operatorSort, setOperatorSort] = useState({ key: 'nama_lengkap', direction: 'asc' });
    const [operatorNotice, setOperatorNotice] = useState(null);
    const [stationPickerOperator, setStationPickerOperator] = useState(null);
    const [stationPickerSearch, setStationPickerSearch] = useState('');
    const [stationPickerSelectedId, setStationPickerSelectedId] = useState('');
    const [operatorSubmitting, setOperatorSubmitting] = useState(false);
    const [operatorEditingId, setOperatorEditingId] = useState(null);
    const [operatorEditForm, setOperatorEditForm] = useState({ nama_lengkap: '', email: '', nomor_telepon: '', alamat: '' });
    const [operatorEditSaving, setOperatorEditSaving] = useState(false);
    const [feedback, setFeedbackState] = useState('');
    const [feedbackTone, setFeedbackTone] = useState('success');
    /** Menampilkan feedback halaman dengan nada sesuai hasil aksi: hijau untuk sukses, merah untuk gagal. */
    const setFeedback = (message, tone = 'success') => { setFeedbackTone(tone); setFeedbackState(message); };
    /** Menampilkan feedback gagal (merah) tanpa mengubah pesan menjadi sukses. */
    const setFeedbackError = (message) => setFeedback(message, 'error');
    const [driversData, setDriversData] = useState(null);
    const [driverFilters, setDriverFilters] = useState({ search: '', status: 'all', page: 1, sort: 'created_at', direction: 'desc' });
    const [driversLoading, setDriversLoading] = useState(false);
    const [driversError, setDriversError] = useState('');
    const [selectedDriverId, setSelectedDriverId] = useState(null);
    const [driverDetail, setDriverDetail] = useState(null);
    const [driverDetailLoading, setDriverDetailLoading] = useState(false);
    const [driverDetailError, setDriverDetailError] = useState('');
    const [driverStatusAction, setDriverStatusAction] = useState(null);
    const [driverStatusReason, setDriverStatusReason] = useState('');
    const [driverStatusError, setDriverStatusError] = useState('');
    const [driverStatusSaving, setDriverStatusSaving] = useState(false);

    const [paymentMethodsData, setPaymentMethodsData] = useState(null);
    const [paymentPage, setPaymentPage] = useState(1);
    const [paymentSort, setPaymentSort] = useState({ key: 'nama_metode', direction: 'asc' });
    const [paymentLoading, setPaymentLoading] = useState(false);
    const [paymentError, setPaymentError] = useState('');
    const [paymentFormOpen, setPaymentFormOpen] = useState(false);
    const [paymentEditingId, setPaymentEditingId] = useState(null);
    const [paymentForm, setPaymentForm] = useState({ nama_metode: '', tipe_metode: 'ewallet', biaya_layanan: '0', alasan: '' });
    const [paymentFormNotice, setPaymentFormNotice] = useState(null);
    const [paymentSaving, setPaymentSaving] = useState(false);
    const [paymentStatusAction, setPaymentStatusAction] = useState(null);
    const [paymentStatusReason, setPaymentStatusReason] = useState('');
    const [paymentStatusError, setPaymentStatusError] = useState('');
    const [paymentStatusSaving, setPaymentStatusSaving] = useState(false);

    // Tab navigasi panel Admin & Operator
    const [activeTab, setActiveTabState] = useState(user?.peran === 'admin' ? 'overview' : 'stations'); // 'overview' | 'stations' | 'reports' | 'operators' | 'config' | 'audit'
    const setActiveTab = (tab) => {
        setFeedback('');
        setActiveTabState(tab);
    };

    // State filter laporan operasional agar permintaan API mengikuti pilihan Admin.
    const [reportFilters, setReportFilters] = useState(createDefaultReportFilters);
    const [reportData, setReportData] = useState(null);
    const [reportLoading, setReportLoading] = useState(false);
    const [reportError, setReportError] = useState('');
    const [reportView, setReportView] = useState('summary');
    const [reportTransactions, setReportTransactions] = useState(null);
    const [reportTransactionsLoading, setReportTransactionsLoading] = useState(false);
    const [reportTransactionsError, setReportTransactionsError] = useState('');
    const [reportTransactionsPage, setReportTransactionsPage] = useState(1);
    const [malfunctionDetail, setMalfunctionDetail] = useState(null);

    // State Konfigurasi Sistem (FR48)
    const [configData, setConfigData] = useState({
        arrival_radius_m: 1000,
        require_arrival: true,
        default_battery_kwh: 50,
        simulation_speed: 60,
    });
    const [configLoading, setConfigLoading] = useState(false);

    // State Audit Operasional (FR49)
    const [auditLogs, setAuditLogs] = useState({ transaksi: [], tarif: [], gangguan: [], perubahan: [] });
    const [auditSubCategory, setAuditSubCategory] = useState('transaksi'); // 'transaksi' | 'tarif' | 'gangguan'
    const [auditLoading, setAuditLoading] = useState(false);
    const [auditSearch, setAuditSearch] = useState('');
    const [auditFilters, setAuditFilters] = useState({ from: '', to: '' });
    const [auditError, setAuditError] = useState('');

    /** Memuat konfigurasi sistem untuk tab pengaturan admin. */
    const fetchConfig = async () => {
        setConfigLoading(true);
        try {
            const res = await getSystemConfig();
            if (res) {
                setConfigData({
                    arrival_radius_m: res.arrival_radius_m ?? 1000,
                    require_arrival: res.require_arrival ?? true,
                    default_battery_kwh: res.default_battery_kwh ?? 50,
                    simulation_speed: res.simulation_speed ?? 60,
                });
            }
        } catch (err) {
            console.error('Gagal memuat konfigurasi:', err);
        } finally {
            setConfigLoading(false);
        }
    };

    /** Memuat direktori Driver sesuai pencarian, filter status, dan halaman aktif. */
    const fetchDrivers = useCallback(async (overrides = {}) => {
        const filters = {
            search: overrides.search ?? driverFilters.search,
            status: overrides.status ?? driverFilters.status,
            page: overrides.page ?? 1,
            sort: overrides.sort ?? driverFilters.sort,
            direction: overrides.direction ?? driverFilters.direction,
        };
        setDriversLoading(true);
        setDriversError('');
        try {
            const params = { per_page: ADMIN_TABLE_PAGE_SIZE, page: filters.page, sort: filters.sort, direction: filters.direction };
            if (filters.search.trim()) params.search = filters.search.trim();
            if (filters.status !== 'all') params.status = filters.status;
            setDriversData(await getDrivers(params));
        } catch (err) {
            setDriversError(errorMessage(err, 'Gagal memuat Driver.'));
        } finally {
            setDriversLoading(false);
        }
    }, [driverFilters.search, driverFilters.status, driverFilters.sort, driverFilters.direction]);

    /** Memuat detail Driver yang dipilih tanpa menutup daftar utama. */
    const openDriverDetail = async (id) => {
        setSelectedDriverId(id);
        setDriverDetail(null);
        setDriverDetailError('');
        setDriverDetailLoading(true);
        try {
            setDriverDetail(await getDriverDetail(id));
        } catch (err) {
            setDriverDetailError(errorMessage(err, 'Gagal memuat detail Driver.'));
        } finally {
            setDriverDetailLoading(false);
        }
    };

    /** Membuka konfirmasi perubahan status Driver beserta alasan opsional. */
    const requestDriverStatus = (driver, nextStatus) => {
        setDriverStatusAction({ driver, nextStatus });
        setDriverStatusReason('');
        setDriverStatusError('');
    };

    /** Menyimpan perubahan status Driver dan menyegarkan daftar serta detailnya. */
    const submitDriverStatus = async (event) => {
        event.preventDefault();
        if (!driverStatusAction || driverStatusSaving) return;
        const { driver, nextStatus } = driverStatusAction;
        const payload = { status_akun: nextStatus };
        if (driverStatusReason.trim()) payload.alasan = driverStatusReason.trim();

        setDriverStatusSaving(true);
        setDriverStatusError('');
        try {
            await updateDriverStatus(driver.id_user, payload);
            setDriverStatusAction(null);
            setDriverStatusReason('');
            setFeedback(`Status akun Driver ${driver.nama_lengkap || driver.email} berhasil diubah menjadi ${nextStatus}.`);
            await fetchDrivers({ page: driverFilters.page, search: driverFilters.search, status: driverFilters.status, sort: driverFilters.sort, direction: driverFilters.direction });
            if (selectedDriverId === driver.id_user) await openDriverDetail(driver.id_user);
        } catch (err) {
            setDriverStatusError(errorMessage(err, 'Gagal mengubah status akun Driver.'));
        } finally {
            setDriverStatusSaving(false);
        }
    };

    /** Memuat semua metode pembayaran Top Up untuk panel Admin. */
    const fetchPaymentMethods = async (overrides = {}) => {
        const page = overrides.page ?? paymentPage;
        const sort = overrides.sort ?? paymentSort;
        setPaymentLoading(true);
        setPaymentError('');
        try {
            setPaymentMethodsData(await getPaymentMethods({
                per_page: ADMIN_TABLE_PAGE_SIZE,
                page,
                sort: sort.key,
                direction: sort.direction,
            }));
        } catch (err) {
            setPaymentError(errorMessage(err, 'Gagal memuat metode bayar.'));
        } finally {
            setPaymentLoading(false);
        }
    };

    /** Mengosongkan isian form metode tanpa menutup panelnya. */
    const resetPaymentFields = () => {
        setPaymentEditingId(null);
        setPaymentForm({ nama_metode: '', tipe_metode: 'ewallet', biaya_layanan: '0', alasan: '' });
    };

    /** Membuka form metode baru dalam keadaan bersih. */
    const openPaymentCreate = () => {
        resetPaymentFields();
        setPaymentFormNotice(null);
        setPaymentFormOpen(true);
    };

    /** Mengisi form dengan data metode yang akan diubah. */
    const openPaymentEdit = (method) => {
        setPaymentEditingId(method.id_metode);
        setPaymentForm({
            nama_metode: method.nama_metode,
            tipe_metode: method.tipe_metode || 'ewallet',
            biaya_layanan: String(method.biaya_layanan ?? 0),
            alasan: '',
        });
        setPaymentFormNotice(null);
        setPaymentFormOpen(true);
    };

    /** Menutup dan membersihkan form metode pembayaran. */
    const closePaymentForm = () => {
        setPaymentFormOpen(false);
        setPaymentFormNotice(null);
        resetPaymentFields();
    };

    /** Memvalidasi lalu menyimpan metode pembayaran baru atau perubahan datanya. */
    const submitPaymentMethod = async (event) => {
        event.preventDefault();
        if (paymentSaving) return;

        const nama = paymentForm.nama_metode.trim();
        const feeText = String(paymentForm.biaya_layanan).trim();
        const fee = Number(feeText);
        const reason = paymentForm.alasan.trim();

        if (!nama) {
            setPaymentFormNotice({ type: 'error', message: 'Nama metode pembayaran wajib diisi.' });
            return;
        }
        if (!feeText || !Number.isInteger(fee) || fee < 0 || fee > 100000) {
            setPaymentFormNotice({ type: 'error', message: 'Biaya layanan harus bilangan bulat Rp0 sampai Rp100.000.' });
            return;
        }
        if (paymentEditingId && reason && reason.length < 5) {
            setPaymentFormNotice({ type: 'error', message: 'Alasan perubahan minimal 5 karakter atau kosongkan.' });
            return;
        }

        const payload = {
            nama_metode: nama,
            tipe_metode: paymentForm.tipe_metode,
            biaya_layanan: fee,
        };
        if (paymentEditingId && reason) payload.alasan = reason;

        setPaymentSaving(true);
        setPaymentFormNotice(null);
        const isCreatingMethod = !paymentEditingId;
        const reloadPage = isCreatingMethod ? 1 : paymentPage;
        try {
            const response = paymentEditingId
                ? await updatePaymentMethod(paymentEditingId, payload)
                : await createPaymentMethod(payload);
            setPaymentFormNotice({ type: 'success', message: response?.message || 'Metode pembayaran berhasil disimpan.' });
            setPaymentFormOpen(false);
            resetPaymentFields();
            if (isCreatingMethod) setPaymentPage(1);
            await fetchPaymentMethods({ page: reloadPage });
        } catch (err) {
            setPaymentFormNotice({ type: 'error', message: errorMessage(err, 'Gagal menyimpan metode pembayaran.') });
        } finally {
            setPaymentSaving(false);
        }
    };

    /** Membuka konfirmasi aktivasi atau penonaktifan metode pembayaran. */
    const requestPaymentStatus = (method, nextStatus) => {
        setPaymentStatusAction({ method, nextStatus });
        setPaymentStatusReason('');
        setPaymentStatusError('');
    };

    /** Menyimpan perubahan status metode pembayaran dengan alasan opsional. */
    const submitPaymentStatus = async (event) => {
        event.preventDefault();
        if (!paymentStatusAction || paymentStatusSaving) return;
        const { method, nextStatus } = paymentStatusAction;
        const reason = paymentStatusReason.trim();
        const payload = { status_metode: nextStatus };
        if (reason) payload.alasan = reason;

        setPaymentStatusSaving(true);
        setPaymentStatusError('');
        try {
            await updatePaymentMethodStatus(method.id_metode, payload);
            setPaymentStatusAction(null);
            setPaymentStatusReason('');
            setFeedback(`Metode ${method.nama_metode} berhasil ${nextStatus === 'Aktif' ? 'diaktifkan' : 'dinonaktifkan'}.`);
            await fetchPaymentMethods();
        } catch (err) {
            setPaymentStatusError(errorMessage(err, 'Gagal mengubah status metode pembayaran.'));
        } finally {
            setPaymentStatusSaving(false);
        }
    };

    const fetchAudit = async () => {
        setAuditLoading(true);
        setAuditError('');
        try {
            const filters = Object.fromEntries(Object.entries(auditFilters).filter(([, value]) => value !== ''));
            const res = await getAuditLogs(filters);
            if (res) setAuditLogs(res);
        } catch (err) {
            console.error('Gagal memuat log audit:', err);
            setAuditError(errorMessage(err, 'Gagal memuat catatan audit.'));
        } finally {
            setAuditLoading(false);
        }
    };

    /** Memuat laporan untuk periode dan cakupan station yang dipilih. */
    const fetchReport = useCallback(async () => {
        setReportLoading(true);
        setReportError('');
        try {
            const filters = Object.fromEntries(Object.entries(reportFilters).filter(([, value]) => value !== ''));
            setReportData(await getOperationsReport(filters));
        } catch (err) {
            setReportError(errorMessage(err, 'Gagal memuat laporan operasional.'));
        } finally {
            setReportLoading(false);
        }
    }, [reportFilters]);

    const fetchReportTransactions = useCallback(async (page = reportTransactionsPage) => {
        setReportTransactionsLoading(true);
        setReportTransactionsError('');
        try {
            const filters = Object.fromEntries(Object.entries(reportFilters).filter(([, value]) => value !== ''));
            const result = await getOperationsReportTransactions({ ...filters, page, per_page: 25 });
            setReportTransactions(result);
            setReportTransactionsPage(page);
        } catch (error) {
            setReportTransactionsError(errorMessage(error, 'Gagal memuat riwayat transaksi.'));
        } finally {
            setReportTransactionsLoading(false);
        }
    }, [reportFilters, reportTransactionsPage]);

    /** Menghasilkan dan mengunduh PDF laporan sesuai tampilan yang aktif. */
    const downloadReportPdf = () => {
        if (!reportData) {
            setReportError('Muat laporan terlebih dahulu sebelum mengunduh PDF.');
            return;
        }

        try {
            const selectedStation = (data.stations ?? []).find((station) => String(station.id_location) === String(reportFilters.id_location));
            const selectedCharger = (data.stations ?? [])
                .flatMap((station) => station.chargers ?? [])
                .find((charger) => String(charger.id_charger) === String(reportFilters.id_charger));
            const blob = createOperationsReportPdf(reportData, {
                view: reportView,
                filters: reportFilters,
                stationLabel: selectedStation?.nama_lokasi,
                chargerLabel: selectedCharger?.kode_perangkat,
            });
            const fileName = operationsReportPdfName(reportView, reportFilters);

            if (window.navigator?.msSaveOrOpenBlob) {
                window.navigator.msSaveOrOpenBlob(blob, fileName);
            } else {
                const downloadUrl = URL.createObjectURL(blob);
                const downloadLink = document.createElement('a');
                downloadLink.href = downloadUrl;
                downloadLink.download = fileName;
                downloadLink.rel = 'noopener';
                downloadLink.style.display = 'none';
                document.body.appendChild(downloadLink);
                downloadLink.click();
                downloadLink.remove();
                window.setTimeout(() => URL.revokeObjectURL(downloadUrl), 1000);
            }

            setReportError('');
            setFeedback('PDF laporan berhasil diunduh.');
        } catch (err) {
            setReportError(errorMessage(err, 'PDF laporan belum dapat dibuat. Coba lagi.'));
        }
    };

    /** Menyimpan nilai konfigurasi yang diubah pada panel admin. */
    const handleSaveConfig = async (e) => {
        e.preventDefault();
        setFeedback('');
        try {
            await updateSystemConfig({ ...configData, simulation_speed: Number(configData.simulation_speed) });
            setFeedback('Konfigurasi sistem berhasil disimpan dan diterapkan.');
        } catch (err) {
            setFeedbackError(errorMessage(err, 'Gagal menyimpan konfigurasi sistem.'));
        }
    };

    /** Mengaktifkan atau menonaktifkan akun operator terpilih. */
    const toggleOperatorStatus = async (operator) => {
        const nextStatus = operator.status_akun === 'Aktif' ? 'Nonaktif' : 'Aktif';
        setFeedback('');
        try {
            await updateOperatorStatus(operator.id_user, nextStatus);
            await fetchDashboard();
            setFeedback(`Status akun operator ${operator.nama_lengkap} berhasil diubah menjadi ${nextStatus}.`);
        } catch (err) {
            setFeedbackError(errorMessage(err, 'Gagal mengubah status akun operator.'));
        }
    };

    /** Memuat station, charger, dan operator untuk area administrasi. */
    const fetchDashboard = async () => {
        setLoading(true);
        setError('');
        try {
            const dashboard = await getOperationsDashboard();
            setData(dashboard);
            setSelectedStationId((prev) => prev ?? dashboard.stations?.[0]?.id_location ?? null);
        } catch (err) {
            setError(errorMessage(err, 'Gagal memuat dashboard operasional.'));
        } finally {
            setLoading(false);
        }
    };

    useEffect(() => {
        fetchDashboard();
    }, []);

    useEffect(() => {
        if (activeTab !== 'drivers') return undefined;
        const timeoutId = window.setTimeout(() => {
            fetchDrivers({ page: 1, search: driverFilters.search, status: driverFilters.status, sort: driverFilters.sort, direction: driverFilters.direction });
        }, driverFilters.search ? 100 : 0);
        return () => window.clearTimeout(timeoutId);
    }, [activeTab, driverFilters.search, driverFilters.status, driverFilters.sort, driverFilters.direction, fetchDrivers]);

    useEffect(() => {
        if (!feedback) return undefined;
        const timeoutId = window.setTimeout(() => setFeedback(''), 5000);
        return () => window.clearTimeout(timeoutId);
    }, [feedback]);

    useEffect(() => {
        if (operatorNotice?.type !== 'success') return undefined;
        const timeoutId = window.setTimeout(() => setOperatorNotice(null), 7000);
        return () => window.clearTimeout(timeoutId);
    }, [operatorNotice]);

    useEffect(() => {
        if (!stationPickerOperator) return undefined;
        /** Menutup dialog pemilih station dengan tombol Escape. */
        const closeOnEscape = (event) => {
            if (event.key === 'Escape') setStationPickerOperator(null);
        };
        window.addEventListener('keydown', closeOnEscape);
        return () => window.removeEventListener('keydown', closeOnEscape);
    }, [stationPickerOperator]);

    useEffect(() => {
        if (paymentFormNotice?.type !== 'success') return undefined;
        const timeoutId = window.setTimeout(() => setPaymentFormNotice(null), 7000);
        return () => window.clearTimeout(timeoutId);
    }, [paymentFormNotice]);

    /** Menyaring daftar station berdasarkan nama/alamat dan status operasional. */
    const filteredStations = useMemo(() => {
        const query = stationSearch.trim().toLocaleLowerCase('id-ID');
        return (data?.stations ?? []).filter((station) => {
            const matchesQuery = !query || `${station.kode_station ?? ''} ${station.nama_lokasi} ${station.alamat}`.toLocaleLowerCase('id-ID').includes(query);
            const matchesStatus = stationStatusFilter === 'all' || station.status === stationStatusFilter;
            return matchesQuery && matchesStatus;
        });
    }, [data, stationSearch, stationStatusFilter]);

    /** Menyortir daftar station berdasarkan kolom yang dipilih sebelum pagination. */
    const sortedStations = useMemo(() => {
        const compare = new Intl.Collator('id-ID', { sensitivity: 'base', numeric: true });
        const getValue = (station) => {
            if (stationSort.key === 'charger') return Number(station.charger_tersedia ?? 0);
            if (stationSort.key === 'ports') return (station.chargers ?? [])
                .filter((charger) => charger.status === 'Active')
                .flatMap((charger) => charger.ports ?? [])
                .filter((port) => port.status_port === 'Available').length;
            if (stationSort.key === 'hours') return `${station.jam_buka ?? ''}-${station.jam_tutup ?? ''}`;
            if (stationSort.key === 'operators') return (data?.operators ?? [])
                .filter((operator) => operator.status_akun === 'Aktif' && (operator.id_locations ?? []).map(Number).includes(Number(station.id_location))).length;
            return station[stationSort.key] ?? '';
        };

        return [...filteredStations].sort((left, right) => {
            const leftValue = getValue(left);
            const rightValue = getValue(right);
            const result = typeof leftValue === 'number' && typeof rightValue === 'number'
                ? leftValue - rightValue
                : compare.compare(String(leftValue), String(rightValue));
            return (stationSort.direction === 'desc' ? -result : result)
                || compare.compare(String(left.kode_station ?? left.id_location), String(right.kode_station ?? right.id_location));
        });
    }, [filteredStations, stationSort, data]);
    const stationLastPage = Math.max(1, Math.ceil(sortedStations.length / ADMIN_TABLE_PAGE_SIZE));
    const visibleStationPage = Math.min(stationPage, stationLastPage);
    const stationPageRows = sortedStations.slice((visibleStationPage - 1) * ADMIN_TABLE_PAGE_SIZE, visibleStationPage * ADMIN_TABLE_PAGE_SIZE);

    useEffect(() => {
        if (stationPage > stationLastPage) setStationPage(stationLastPage);
    }, [stationPage, stationLastPage]);

    /** Mengubah sortir daftar station dan kembali ke halaman pertama. */
    const sortStations = (key) => {
        setStationSort((current) => nextSortState(current, key));
        setStationPage(1);
        setSelectedStationId(null);
        setStationDetailTab('overview');
    };

    /** Mencari dan memfilter direktori Operator berdasarkan identitas, status, dan station tugas. */
    const filteredOperators = useMemo(() => {
        const query = operatorSearch.trim().toLocaleLowerCase('id-ID');
        return (data?.operators ?? []).filter((operator) => {
            const stationNames = (operator.nama_lokasi ?? []).join(' ');
            const searchable = `${operator.nama_lengkap ?? ''} ${operator.email ?? ''} ${operator.nomor_telepon ?? ''} ${stationNames}`.toLocaleLowerCase('id-ID');
            const hasStation = (operator.id_locations ?? []).length > 0;
            const matchesStatus = operatorStatusFilter === 'all' || operator.status_akun === operatorStatusFilter;
            const matchesStation = operatorStationFilter === 'all'
                || (operatorStationFilter === 'unassigned' ? !hasStation : (operator.id_locations ?? []).map(String).includes(operatorStationFilter));
            return searchable.includes(query) && matchesStatus && matchesStation;
        });
    }, [data, operatorSearch, operatorStatusFilter, operatorStationFilter]);

    /** Menyaring station yang tersedia pada dialog jalan pintas penugasan Operator. */
    const filteredOperatorPickerStations = useMemo(() => {
        const query = stationPickerSearch.trim().toLocaleLowerCase('id-ID');
        return (data?.stations ?? []).filter((station) =>
            `${station.kode_station ?? ''} ${station.nama_lokasi ?? ''} ${station.alamat ?? ''}`
                .toLocaleLowerCase('id-ID')
                .includes(query)
        );
    }, [data, stationPickerSearch]);

    /** Menyortir hasil Operator yang sudah difilter sebelum membaginya ke halaman. */
    const sortedOperators = useMemo(() => {
        const compare = new Intl.Collator('id-ID', { sensitivity: 'base', numeric: true });
        const getValue = (operator) => {
            if (operatorSort.key === 'station') return (operator.nama_lokasi ?? []).join(', ') || 'Belum ditugaskan';
            return operator[operatorSort.key] ?? '';
        };

        return [...filteredOperators].sort((left, right) => {
            const result = compare.compare(String(getValue(left)), String(getValue(right)));
            return (operatorSort.direction === 'desc' ? -result : result)
                || compare.compare(String(left.id_user), String(right.id_user));
        });
    }, [filteredOperators, operatorSort]);
    const operatorLastPage = Math.max(1, Math.ceil(sortedOperators.length / ADMIN_TABLE_PAGE_SIZE));
    const visibleOperatorPage = Math.min(operatorPage, operatorLastPage);
    const operatorPageRows = sortedOperators.slice((visibleOperatorPage - 1) * ADMIN_TABLE_PAGE_SIZE, visibleOperatorPage * ADMIN_TABLE_PAGE_SIZE);

    useEffect(() => {
        if (operatorPage > operatorLastPage) setOperatorPage(operatorLastPage);
    }, [operatorPage, operatorLastPage]);

    /** Mengubah sortir direktori Operator dan memulai kembali dari halaman pertama. */
    const sortOperators = (key) => {
        setOperatorSort((current) => nextSortState(current, key));
        setOperatorPage(1);
    };

    /** Mengirim parameter sortir Driver ke backend dan memuat ulang daftar dari halaman pertama. */
    const sortDrivers = (key) => {
        setDriverFilters((current) => ({
            ...current,
            ...nextSortState({ key: current.sort, direction: current.direction }, key, key === 'created_at' ? 'desc' : 'asc'),
            page: 1,
        }));
    };

    /** Mengubah sortir metode pembayaran dan meminta ulang halaman pertama dari backend. */
    const sortPaymentMethods = (key) => {
        const next = nextSortState(paymentSort, key);
        setPaymentSort(next);
        setPaymentPage(1);
        fetchPaymentMethods({ page: 1, sort: next });
    };

    /** Menjaga panel detail mengikuti daftar hasil filter dan station yang dipilih. */
    const selectedStation = useMemo(
        () => sortedStations.find((station) => station.id_location === selectedStationId) ?? sortedStations[(visibleStationPage - 1) * ADMIN_TABLE_PAGE_SIZE] ?? null,
        [sortedStations, selectedStationId, visibleStationPage]
    );

    /** Menyortir charger pada station terpilih tanpa mengubah pengelompokan port per unit. */
    const sortedStationChargers = useMemo(() => {
        const compare = new Intl.Collator('id-ID', { sensitivity: 'base', numeric: true });
        const getValue = (charger) => {
            if (chargerSort.key === 'ports') return charger.status === 'Active' ? (charger.ports ?? []).filter((port) => port.status_port === 'Available').length : 0;
            if (chargerSort.key === 'daya') return Number(charger.kap_tot_kw ?? 0);
            return charger[chargerSort.key] ?? '';
        };

        return [...(selectedStation?.chargers ?? [])].sort((left, right) => {
            const leftValue = getValue(left);
            const rightValue = getValue(right);
            const result = typeof leftValue === 'number' && typeof rightValue === 'number'
                ? leftValue - rightValue
                : compare.compare(String(leftValue), String(rightValue));
            return (chargerSort.direction === 'desc' ? -result : result)
                || compare.compare(String(left.kode_perangkat), String(right.kode_perangkat));
        });
    }, [selectedStation, chargerSort]);

    /** Mengubah sortir tabel charger dan mempertahankan port di bawah charger induknya. */
    const sortStationChargers = (key) => {
        setChargerSort((current) => nextSortState(current, key));
    };

    /** Mendapatkan ID Operator aktif yang saat ini ditugaskan pada station terpilih. */
    const selectedStationOperatorIds = useMemo(
        () => (data?.operators ?? []).filter((operator) => (operator.id_locations ?? []).map(Number).includes(Number(selectedStation?.id_location))).map((operator) => String(operator.id_user)),
        [data, selectedStation]
    );

    /** Menyediakan nama Operator yang akan ditambah atau dilepas untuk pratinjau simpan. */
    const stationOperatorChanges = useMemo(() => {
        const namesById = new Map((data?.operators ?? []).map((operator) => [String(operator.id_user), operator.nama_lengkap]));
        const added = stationOperatorDraft.filter((id) => !selectedStationOperatorIds.includes(id));
        const removed = selectedStationOperatorIds.filter((id) => !stationOperatorDraft.includes(id));
        return { added, removed, addedNames: added.map((id) => namesById.get(id) ?? id), removedNames: removed.map((id) => namesById.get(id) ?? id) };
    }, [data, selectedStationOperatorIds, stationOperatorDraft]);

    /** Menghitung port tersedia hanya dari unit operasional untuk membedakannya dari status unit. */
    const getStationPortSummary = (station) => {
        const chargers = station?.chargers ?? [];
        const ports = chargers.flatMap((charger) => charger.ports ?? []);
        const available = chargers
            .filter((charger) => charger.status === 'Active')
            .flatMap((charger) => charger.ports ?? [])
            .filter((port) => port.status_port === 'Available').length;
        return { available, total: ports.length };
    };

    /** Menghitung operator yang ditugaskan pada station untuk menandai kesiapan aktivasi di tampilan Admin. */
    const getAssignedOperatorCount = (stationId) => (data?.operators ?? [])
        .filter((operator) => operator.status_akun === 'Aktif' && (operator.id_locations ?? []).map(Number).includes(Number(stationId))).length;

    /** Memformat tanggal efektif tarif agar waktu berlaku terbaca sebelum pengguna menyimpan perubahan. */
    const formatTariffDate = (value) => {
        if (!value) return 'Saat perubahan disimpan';
        return new Date(value).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' });
    };

    /** Memilih station yang perlu perhatian Admin untuk ringkasan dashboard. */
    const stationsNeedingAttention = useMemo(() => {
        if (!data || !isAdmin) return [];
        const activeOperatorStationIds = new Set((data.operators ?? [])
            .filter((operator) => operator.status_akun === 'Aktif')
            .flatMap((operator) => operator.id_locations ?? [])
            .map(Number));
        return data.stations.filter((station) => station.status !== 'Aktif'
            || !activeOperatorStationIds.has(Number(station.id_location))
            || station.chargers.some((charger) => charger.status !== 'Active'));
    }, [data, isAdmin]);

    /** Memfilter kategori audit yang sedang dibuka berdasarkan kata pencarian. */
    const filteredAuditEntries = useMemo(() => (auditLogs[auditSubCategory] ?? []).filter((item) => {
        const query = auditSearch.trim().toLowerCase();
        if (!query) return true;
        return [item.id, item.kategori, item.aktor, item.stasiun, item.detail, item.status, item.timestamp]
            .some((value) => String(value ?? '').toLowerCase().includes(query));
    }), [auditLogs, auditSubCategory, auditSearch]);

    /** Membuka formulir edit dengan nilai station yang sedang dipilih. */
    const beginEditStation = () => {
        if (!selectedStation) return;
        setEditStationForm({
            nama_lokasi: selectedStation.nama_lokasi,
            alamat: selectedStation.alamat,
            latitude: selectedStation.latitude,
            longitude: selectedStation.longitude,
            jam_buka: selectedStation.jam_buka,
            jam_tutup: selectedStation.jam_tutup,
            status: selectedStation.status,
            fasilitas: selectedStation.fasilitas ?? '',
            fotoFile: null,
            alasan: '',
        });
        setEditingStation(true);
    };

    /** Mengubah status operasional lokasi station. */
    const saveStationStatus = async (station, status, alasan) => {
        setFeedback('');
        try {
            await updateStation(station.id_location, { status_loc: status, alasan });
            await fetchDashboard();
            setFeedback('Status station berhasil diperbarui.');
            return true;
        } catch (err) {
            setFeedbackError(errorMessage(err, 'Gagal memperbarui status station.'));
            return false;
        }
    };

    /** Membuka halaman wizard dan menyiapkan draft station yang bersih. */
    const startStationCreation = () => {
        resetStationCreation();
        setStationCreationOpen(true);
    };

    /** Mengosongkan draft wizard ketika Admin menutup alur penambahan station. */
    const resetStationCreation = () => {
        setStationCreationOpen(false);
        setStationCreationStep(1);
        setStationCreationOperatorIds([]);
        setStationCreationNewOperatorOpen(false);
        setStationCreationNewOperator({ nama_lengkap: '', email: '', password: '', nomor_telepon: '' });
        setStationCreationOperatorAccount(null);
        setStationCreationTariff({ harga_per_kwh: '', biaya_minimum: '0', biaya_parkir_flat: '' });
        setStationCreationReason('');
        setStationCreationReasonError('');
        setStationCreationFeedback('');
        setStationCreationRecordId(null);
        setStationCreationOperatorDone(false);
        setStationCreationTariffDone(false);
        setStationForm({ nama_lokasi: '', alamat: '', latitude: DEFAULT_MAP_POINT.latitude, longitude: DEFAULT_MAP_POINT.longitude, jam_buka: '06:00', jam_tutup: '22:00' });
    };

    /** Menutup wizard dan menyegarkan daftar agar draft yang sudah tercipta tetap terlihat. */
    const exitStationCreation = async () => {
        resetStationCreation();
        await fetchDashboard();
    };

    /** Menyimpan station, penugasan, tarif awal, dan aktivasi sesuai pilihan Admin secara berurutan. */
    const submitStation = async (e, activate = false) => {
        e?.preventDefault?.();
        const hasNewOperator = stationCreationNewOperatorOpen;
        const hasSelectedOperator = stationCreationOperatorIds.length > 0;
        const newOperatorComplete = Boolean(
            stationCreationNewOperator.nama_lengkap.trim()
                && OPERATOR_EMAIL_LOCAL_PATTERN.test(stationCreationNewOperator.email.trim())
            && OPERATOR_PASSWORD_PATTERN.test(stationCreationNewOperator.password)
            && stationCreationNewOperator.nomor_telepon.trim()
        );
        const hasAnyTariff = Boolean(stationCreationTariff.harga_per_kwh.trim() || stationCreationTariff.biaya_parkir_flat.trim());
        const hasCompleteTariff = Boolean(stationCreationTariff.harga_per_kwh.trim() && stationCreationTariff.biaya_parkir_flat.trim());

        if (hasNewOperator && !newOperatorComplete) {
            setStationCreationFeedback(`Lengkapi nama, nama pengguna email, password, dan nomor telepon Operator. ${OPERATOR_PASSWORD_MESSAGE}`);
            setStationCreationStep(2);
            return;
        }

        if (activate && !hasSelectedOperator && !hasNewOperator) {
            setStationCreationFeedback('Station aktif harus memiliki minimal satu Operator aktif.');
            setStationCreationStep(2);
            return;
        }
        if (!activate && hasAnyTariff && !hasCompleteTariff) {
            setStationCreationFeedback('Lengkapi semua nilai tarif atau kosongkan seluruh kolom untuk menyimpan draft.');
            setStationCreationStep(3);
            return;
        }
        const activationReason = stationCreationReason.trim();
        if (activate && activationReason.length === 0) {
            setStationCreationReasonError('Alasan perubahan wajib diisi.');
            setStationCreationFeedback('');
            setStationCreationStep(4);
            return;
        }
        if (activate && activationReason.length < 4) {
            setStationCreationReasonError('Alasan perubahan minimal 4 karakter.');
            setStationCreationFeedback('');
            setStationCreationStep(4);
            return;
        }
        setStationCreationReasonError('');

        setStationCreationBusy(true);
        setStationCreationFeedback('');
        let stationId = stationCreationRecordId;
        try {
            if (!stationId) {
                const created = await createStation({
                    ...stationForm,
                    status_loc: 'Nonaktif',
                    auto_activate_when_ready: activate,
                    auto_activation_reason: activate ? stationCreationReason.trim() : null,
                    latitude: Number(stationForm.latitude),
                    longitude: Number(stationForm.longitude),
                });
                stationId = created.id_location;
                setStationCreationRecordId(stationId);
            } else {
                await updateStation(stationId, {
                    auto_activate_when_ready: activate,
                    auto_activation_reason: activate ? stationCreationReason.trim() : null,
                    alasan: activate ? stationCreationReason.trim() : 'Station disimpan sebagai draft Nonaktif.',
                });
            }

            if (!stationCreationOperatorDone && (hasNewOperator || hasSelectedOperator)) {
                for (const selectedOperatorId of stationCreationOperatorIds) {
                    const selectedOperator = (data?.operators ?? []).find((operator) => String(operator.id_user) === String(selectedOperatorId));
                    const assignments = (selectedOperator?.id_locations ?? []).map(Number);
                    if (!assignments.includes(Number(stationId))) assignments.push(Number(stationId));
                    await assignOperatorStation(selectedOperatorId, assignments);
                }
                if (hasNewOperator) {
                    const email = buildOperatorEmail(stationCreationNewOperator.email);
                    const createdOperator = await createOperator({ ...stationCreationNewOperator, email, id_locations: [Number(stationId)] });
                    setStationCreationOperatorAccount({
                        nama_lengkap: createdOperator?.profile?.nama_lengkap || stationCreationNewOperator.nama_lengkap.trim(),
                        email: createdOperator?.email || email,
                    });
                }
                setStationCreationOperatorDone(true);
            }

            if (!stationCreationTariffDone && hasCompleteTariff) {
                await createTarif(stationId, {
                    ...Object.fromEntries(Object.entries(stationCreationTariff).map(([key, value]) => [key, Number(value)])),
                    mode: 'immediate',
                });
                setStationCreationTariffDone(true);
            }

            const dashboard = await getOperationsDashboard();
            setData(dashboard);
            setSelectedStationId(stationId);
            setStationDetailTab('overview');
            resetStationCreation();
            const operatorAccount = stationCreationOperatorAccount ?? (hasNewOperator ? {
                nama_lengkap: stationCreationNewOperator.nama_lengkap.trim(),
                email: buildOperatorEmail(stationCreationNewOperator.email),
            } : null);
            const newOperatorFeedback = operatorAccount
                ? ` Akun Operator ${operatorAccount.nama_lengkap} (${operatorAccount.email}) berhasil dibuat dan ditugaskan.`
                : '';
            const selectedOperatorNames = (data?.operators ?? [])
                .filter((operator) => stationCreationOperatorIds.includes(String(operator.id_user)))
                .map((operator) => operator.nama_lengkap);
            const selectedOperatorFeedback = selectedOperatorNames.length
                ? ` Operator yang ditugaskan: ${selectedOperatorNames.join(', ')}.`
                : '';
            const stationIsActive = dashboard.stations?.find((station) => Number(station.id_location) === Number(stationId))?.status === 'Aktif';
            setFeedback(activate
                ? `${stationIsActive ? 'Station berhasil dibuat dan diaktifkan.' : 'Permintaan aktivasi tersimpan. Station akan aktif setelah Operator aktif ditugaskan.'}${selectedOperatorFeedback}${newOperatorFeedback}`
                : `Station berhasil disimpan dengan status Nonaktif.${selectedOperatorFeedback}${newOperatorFeedback}`);
        } catch (err) {
            const message = errorMessage(err, 'Gagal menyimpan station.');
            setStationCreationFeedback(stationId
                ? `${message} Station berstatus Nonaktif sudah dibuat; perbaiki data lalu simpan kembali untuk melanjutkan.`
                : message);
        } finally {
            setStationCreationBusy(false);
        }
    };

    /** Menyimpan perubahan informasi station yang sedang diedit. */
    const submitEditStation = async (e) => {
        e.preventDefault();
        if (!selectedStation || !editStationForm) return;
        setFeedback('');
        try {
        const { status: editStatusLoc, fotoFile, ...editFields } = editStationForm;
        const payload = {
            ...editFields,
            status_loc: editStatusLoc,
            alasan: editStationForm.alasan,
            latitude: Number(editStationForm.latitude),
            longitude: Number(editStationForm.longitude),
        };

        let body = payload;
        if (fotoFile) {
            const formData = new FormData();
            Object.entries(payload).forEach(([key, value]) => {
                if (value != null) formData.append(key, value);
            });
            formData.append('foto', fotoFile);
            body = formData;
        }

        await updateStation(selectedStation.id_location, body);
            await fetchDashboard();
            setSelectedStationId(selectedStation.id_location);
            setEditingStation(false);
            setFeedback('Data station berhasil diperbarui.');
        } catch (err) {
            // Tutup form edit agar pesan gagal terbaca, bukan tertutup formulir yang masih terbuka.
            setEditingStation(false);
            setFeedbackError(errorMessage(err, 'Gagal memperbarui station.'));
        }
    };

    /** Memperbarui status unit charger setelah tindakan admin. */
    const saveChargerStatus = async (charger, status_mesin, alasan) => {
        setFeedback('');
        try {
            await updateCharger(charger.id_charger, { status_mesin, alasan });
            await fetchDashboard();
            setFeedback('Status charger berhasil diperbarui.');
            return true;
        } catch (err) {
            setFeedbackError(errorMessage(err, 'Gagal memperbarui status charger.'));
            return false;
        }
    };

    /** Menyimpan perubahan informasi teknis unit charger dengan alasan audit. */
    const submitChargerDetails = async (e, charger) => {
        e.preventDefault();
        const formData = new FormData(e.currentTarget);
        setFeedback('');
        try {
            await updateCharger(charger.id_charger, {
                kode_perangkat: formData.get('kode_perangkat'),
                merek_model: formData.get('merek_model'),
                kap_tot_kw: Number(formData.get('kap_tot_kw')),
                alasan: formData.get('alasan'),
            });
            setEditingChargerId(null);
            await fetchDashboard();
            setFeedback('Data teknis charger berhasil diperbarui.');
        } catch (err) {
            // Tutup form agar pesan gagal terbaca, bukan tertutup formulir yang masih terbuka.
            setEditingChargerId(null);
            setFeedbackError(errorMessage(err, 'Gagal memperbarui data charger.'));
        }
    };

    /** Menyimpan perubahan tipe, mode, dan daya port beserta alasan wajib. */
    const submitPortDetails = async (e, port) => {
        e.preventDefault();
        const formData = new FormData(e.currentTarget);
        setFeedback('');
        try {
            await updatePort(port.id_port, {
                nomor_port: formData.get('nomor_port'),
                tipe_konektor: formData.get('tipe_konektor'),
                tipe_charging: formData.get('tipe_charging'),
                daya_maks_kw: Number(formData.get('daya_maks_kw')),
                alasan: formData.get('alasan'),
            });
            setEditingPortId(null);
            await fetchDashboard();
            setFeedback('Data teknis port berhasil diperbarui.');
        } catch (err) {
            // Tutup form edit port agar pesan gagal terbaca.
            setEditingPortId(null);
            setFeedbackError(errorMessage(err, 'Gagal memperbarui data port.'));
        }
    };

    /** Membuat charger baru pada station terpilih dan mencatat alasan ke audit. */
    const submitNewCharger = async (e) => {
        e.preventDefault();
        if (!selectedStation) return;
        const values = new FormData(e.currentTarget);
        try {
            await createCharger(selectedStation.id_location, { kode_perangkat: values.get('kode_perangkat'), merek_model: values.get('merek_model'), kap_tot_kw: Number(values.get('kap_tot_kw')), alasan: values.get('alasan') });
            setAddingCharger(false);
            await fetchDashboard();
            setFeedback('Charger berhasil ditambahkan.');
        } catch (err) {
            // Tutup form tambah agar pesan gagal (kode unit sudah dipakai) terlihat.
            setAddingCharger(false);
            setFeedbackError(errorMessage(err, 'Charger tidak dapat ditambahkan.'));
        }
    };

    /** Membuat port baru pada charger terpilih dengan alasan audit wajib. */
    const submitNewPort = async (e, charger) => {
        e.preventDefault();
        const values = new FormData(e.currentTarget);
        try {
            await createPort(charger.id_charger, { tipe_konektor: values.get('tipe_konektor'), tipe_charging: values.get('tipe_charging'), daya_maks_kw: Number(values.get('daya_maks_kw')), alasan: values.get('alasan') });
            setAddingPortFor(null);
            await fetchDashboard();
            setFeedback('Port berhasil ditambahkan.');
        } catch (err) {
            // Tutup form tambah port agar pesan gagal terbaca.
            setAddingPortFor(null);
            setFeedbackError(errorMessage(err, 'Port tidak dapat ditambahkan.'));
        }
    };

    /** Menyimpan perubahan status port setelah pengguna mengisi alasan. */
    const savePortStatus = async (port, status_port, alasan) => {
        try {
            await updatePort(port.id_port, { status_port, alasan });
            await fetchDashboard();
            setFeedback('Status port berhasil diperbarui.');
            return true;
        } catch (err) { setFeedbackError(errorMessage(err, 'Status port tidak dapat diperbarui.')); return false; }
    };

    /** Mengonfirmasi perubahan status dengan alasan sebelum perubahan disimpan. */
    const submitReasonAction = async (e) => {
        e.preventDefault();
        if (!reasonAction || reasonText.trim().length < 5) return;
        let saved;
        if (reasonAction.kind === 'station') {
            saved = await saveStationStatus(reasonAction.item, reasonAction.value, reasonText.trim());
        } else if (reasonAction.kind === 'port') {
            saved = await savePortStatus(reasonAction.item, reasonAction.value, reasonText.trim());
        } else {
            saved = await saveChargerStatus(reasonAction.item, reasonAction.value, reasonText.trim());
        }
        if (!saved) {
            // Dialog ditutup agar pesan gagal perubahan status terlihat sebagai feedback halaman.
            setReasonAction(null);
            setReasonText('');
            return;
        }
        setReasonAction(null);
        setReasonText('');
    };

    /** Membuat periode tarif baru pada station yang dipilih. */
    const submitTarif = async (e) => {
        e.preventDefault();
        if (!selectedStation) return;
        setFeedback('');
        try {
            const tariffPayload = {
                harga_per_kwh: Number(tarifForm.harga_per_kwh),
                biaya_minimum: Number(tarifForm.biaya_minimum),
                biaya_parkir_flat: Number(tarifForm.biaya_parkir_flat),
                mode: tarifForm.mode,
                ...(tarifForm.mode === 'scheduled' ? { effective_at: tarifForm.effective_at } : {}),
            };
            if (editingScheduledTarifId) {
                await updateScheduledTarif(editingScheduledTarifId, tariffPayload);
                setEditingScheduledTarifId(null);
            } else {
                await createTarif(selectedStation.id_location, tariffPayload);
            }
            setTarifForm({ harga_per_kwh: '', biaya_minimum: '0', biaya_parkir_flat: '', mode: 'immediate', effective_at: '' });
            await fetchDashboard();
            setFeedback('Tarif berhasil disimpan.');
        } catch (err) {
            setFeedbackError(errorMessage(err, 'Gagal menyimpan tarif.'));
        }
    };

    /** Menyimpan seluruh perubahan petugas untuk station terpilih dalam satu permintaan. */
    const saveStationOperators = async () => {
        if (!selectedStation || savingStationOperators) return;
        const inactiveSelected = stationOperatorDraft.some((id) => (data?.operators ?? []).some((operator) => String(operator.id_user) === id && operator.status_akun !== 'Aktif'));
        const activeSelectedCount = stationOperatorDraft.filter((id) => (data?.operators ?? []).some((operator) => String(operator.id_user) === id && operator.status_akun === 'Aktif')).length;
        if (inactiveSelected || (selectedStation.status === 'Aktif' && activeSelectedCount === 0)) {
            setFeedbackError(inactiveSelected ? 'Lepas akun Operator nonaktif sebelum menyimpan penugasan.' : 'Station aktif harus memiliki minimal satu Operator aktif.');
            return;
        }
        const after = [...stationOperatorDraft];
        setSavingStationOperators(true);
        setFeedback('');
        try {
            await assignStationOperators(selectedStation.id_location, after);
            await fetchDashboard();
            setStationOperatorDraft(after);
            const addedNames = stationOperatorChanges.addedNames.join(', ');
            const removedNames = stationOperatorChanges.removedNames.join(', ');
            setFeedback(addedNames
                ? `Petugas tersimpan. Ditambahkan: ${addedNames}.${removedNames ? ` Dilepas: ${removedNames}.` : ''}`
                : `Petugas tersimpan.${removedNames ? ` Dilepas: ${removedNames}.` : ''}`);
        } catch (err) {
            setFeedbackError(errorMessage(err, 'Perubahan petugas belum berhasil disimpan.'));
        } finally {
            setSavingStationOperators(false);
        }
    };

    /** Membuka tab Petugas untuk station pilihan, termasuk saat berpindah dari direktori Operator. */
    const openStationPetugas = (stationId) => {
        const targetId = Number(stationId);
        const assignedIds = (data?.operators ?? []).filter((operator) => (operator.id_locations ?? []).map(Number).includes(targetId)).map((operator) => String(operator.id_user));
        setSelectedStationId(targetId);
        setStationSearch('');
        setStationStatusFilter('all');
        setStationOperatorDraft(assignedIds);
        setStationOperatorSearch('');
        setStationDetailTab('operators');
        setActiveTab('stations');
    };

    /** Membuka dialog pemilih station tanpa mengubah penugasan Operator. */
    const openOperatorStationPicker = (operator) => {
        setStationPickerOperator(operator);
        setStationPickerSearch('');
        setStationPickerSelectedId('');
    };

    /** Mengarahkan Admin ke tab Petugas setelah memilih station tujuan. */
    const continueToOperatorStation = () => {
        if (!stationPickerOperator || !stationPickerSelectedId) return;
        openStationPetugas(stationPickerSelectedId);
        setStationPickerOperator(null);
        setStationPickerSearch('');
        setStationPickerSelectedId('');
    };

    /** Membuka atau menutup formulir pembuatan akun dari halaman Daftar Operator. */
    const toggleOperatorForm = () => {
        setOperatorFormOpen((isOpen) => !isOpen);
    };

    /** Membuat akun Operator; penugasannya tetap diatur dari detail station. */
    const submitOperator = async (e) => {
        e.preventDefault();
        setFeedback('');
        setOperatorNotice(null);
        setOperatorSubmitting(true);
        const operatorName = operatorForm.nama_lengkap.trim();
        try {
            const createdOperator = await createOperator({ ...operatorForm, email: buildOperatorEmail(operatorForm.email), id_locations: operatorForm.id_locations.map(Number) });
            const createdOperatorName = createdOperator?.profile?.nama_lengkap?.trim() || operatorName;
            const successMessage = createdOperatorName
                ? `Akun Operator ${createdOperatorName} berhasil dibuat.`
                : 'Akun Operator berhasil dibuat.';
            setOperatorForm({ nama_lengkap: '', email: '', password: '', nomor_telepon: '', id_locations: [] });
            setOperatorFormOpen(false);
            setOperatorNotice({ type: 'success', message: successMessage });

            try {
                const dashboard = await getOperationsDashboard();
                setData(dashboard);
                setSelectedStationId((previous) => previous ?? dashboard.stations?.[0]?.id_location ?? null);
            } catch (refreshError) {
                console.error('Operator berhasil dibuat, tetapi daftar gagal diperbarui:', refreshError);
                setOperatorNotice({
                    type: 'success',
                    message: `${successMessage} Muat ulang halaman untuk memperbarui daftar Operator.`,
                });
            }
        } catch (err) {
            setOperatorNotice({ type: 'error', message: errorMessage(err, 'Gagal membuat operator.') });
        } finally {
            setOperatorSubmitting(false);
        }
    };

    /** Mengisi form edit dari profil Operator; email hanya menyimpan nama sebelum domain resmi. */
    const openOperatorEdit = (operator) => {
        setOperatorEditingId(operator.id_user);
        setOperatorEditForm({
            nama_lengkap: operator.nama_lengkap ?? '',
            email: normalizeOperatorEmailLocalPart(operator.email),
            nomor_telepon: operator.nomor_telepon ?? '',
            alamat: operator.alamat === 'Belum diisi' ? '' : operator.alamat ?? '',
        });
        setOperatorNotice(null);
    };

    /** Menyimpan data profil yang boleh dikelola Admin tanpa mengubah status atau penugasan. */
    const submitOperatorEdit = async (event, operator) => {
        event.preventDefault();
        setOperatorEditSaving(true);
        setOperatorNotice(null);
        try {
            await updateOperatorProfile(operator.id_user, {
                nama_lengkap: operatorEditForm.nama_lengkap.trim(),
                email: buildOperatorEmail(operatorEditForm.email),
                nomor_telepon: normalizeOperatorPhone(operatorEditForm.nomor_telepon),
                alamat: operatorEditForm.alamat.trim() || null,
            });
            const dashboard = await getOperationsDashboard();
            setData(dashboard);
            setOperatorEditingId(null);
            setOperatorNotice({ type: 'success', message: 'Data operator berhasil diperbarui.' });
        } catch (error) {
            setOperatorNotice({ type: 'error', message: errorMessage(error, 'Gagal memperbarui data operator.') });
        } finally {
            setOperatorEditSaving(false);
        }
    };

    if (loading) {
        return <div className="ops-shell"><p className="ops-state">Memuat dashboard operasional...</p></div>;
    }

    if (error) {
        return (
            <div className="ops-shell">
                <p className="ops-state">{error}</p>
                <button className="ops-primary" onClick={fetchDashboard}>Coba lagi</button>
            </div>
        );
    }

    return (
        <div className="ops-shell">
            <header className="ops-header">
                <div>
                    <span className="ops-role">{isAdmin ? 'Admin Sistem' : 'Operator Station'}</span>
                    <h1>{displayName}</h1>
                    <p>{isAdmin ? 'Kontrol operator, station, charger, tarif, dan audit operasional.' : 'Monitoring station, charger, tarif, dan laporan penggunaan.'}</p>
                </div>
                <div className="ops-header-actions">
                    <NotificationsBell />
                    <button className="ops-logout" onClick={onLogout}>Keluar</button>
                </div>
            </header>

            <div className={isAdmin ? 'ops-dashboard-grid' : 'ops-operator-content'}>
            <nav className={`ops-tabs-nav ${isAdmin ? 'ops-admin-nav' : ''}`} aria-label={isAdmin ? 'Navigasi Admin' : 'Navigasi Operasional'}>
                {isAdmin && (
                    <button className={activeTab === 'overview' ? 'active' : ''} onClick={() => setActiveTab('overview')}>
                        <FaHome aria-hidden="true" /> Ringkasan
                    </button>
                )}
                <button className={activeTab === 'stations' ? 'active' : ''} onClick={() => setActiveTab('stations')}>
                    <FaMapMarkerAlt aria-hidden="true" /> Station & Charger
                </button>
                {isAdmin && (
                    <button className={activeTab === 'operators' ? 'active' : ''} onClick={() => setActiveTab('operators')}>
                        <FaUsers aria-hidden="true" /> Kelola Operator
                    </button>
                )}
                {isAdmin && (
                    <button className={activeTab === 'drivers' ? 'active' : ''} onClick={() => setActiveTab('drivers')}>
                        <FaUsers aria-hidden="true" /> Kelola Driver
                    </button>
                )}
                {isAdmin && (
                    <button className={activeTab === 'payment-methods' ? 'active' : ''} onClick={() => { setActiveTab('payment-methods'); fetchPaymentMethods(); }}>
                        <FaTags aria-hidden="true" /> Kelola Metode Bayar
                    </button>
                )}
                <button className={activeTab === 'reports' ? 'active' : ''} onClick={() => { setActiveTab('reports'); fetchReport(); }}>
                    <FaChartBar aria-hidden="true" /> Laporan
                </button>
                {isAdmin && (
                    <button className={activeTab === 'audit' ? 'active' : ''} onClick={() => { setActiveTab('audit'); fetchAudit(); }}>
                        <FaShieldAlt aria-hidden="true" /> Audit
                    </button>
                )}
                {isAdmin && (
                    <button className={activeTab === 'config' ? 'active' : ''} onClick={() => { setActiveTab('config'); fetchConfig(); }}>
                        <FaCog aria-hidden="true" /> Pengaturan
                    </button>
                )}
            </nav>

            <div className="ops-main-content">
            {feedback && <div className={`ops-feedback${feedbackTone === 'error' ? ' ops-feedback-error' : ' ops-feedback-success'}`} role={feedbackTone === 'error' ? 'alert' : 'status'}>{feedback}</div>}

            {!isAdmin && (
                <section className="ops-stats" aria-label="Ringkasan operasional">
                    <div><span>Station</span><strong>{data.summary.total_station}</strong></div>
                    <div><span>Charger</span><strong>{data.summary.total_charger}</strong></div>
                    <div><span>Charger aktif</span><strong>{data.summary.charger_tersedia}</strong></div>
                    <div><span>Gangguan</span><strong>{data.summary.charger_gangguan}</strong></div>
                    <div><span>Sesi aktif</span><strong>{data.summary.sesi_berjalan}</strong></div>
                    <div><span>Pendapatan bulan ini</span><strong>{rupiah(data.summary.pendapatan_bulan_ini)}</strong></div>
                </section>
            )}

            {/* Ringkasan global menampilkan kondisi lintas station dan daftar yang perlu ditangani Admin. */}
            {isAdmin && activeTab === 'overview' && (
                <main className="ops-admin-overview">
                    <div className="ops-page-heading">
                        <div><span className="ops-eyebrow">PUSAT KENDALI</span><h2>Ringkasan Operasional</h2><p>Pantau kondisi seluruh station dan tindak lanjut yang diperlukan.</p></div>
                        <button className="ops-button-primary" onClick={() => { setActiveTab('stations'); startStationCreation(); }}><FaPlus aria-hidden="true" /> Tambah station</button>
                    </div>
                    <section className="ops-overview-metrics" aria-label="Statistik utama">
                        <article><span>Station aktif</span><strong>{data.stations.filter((station) => station.status === 'Aktif').length}<small> / {data.stations.length}</small></strong></article>
                        <article><span>Unit charger aktif</span><strong>{data.summary.charger_tersedia}</strong></article>
                        <article><span>Sesi berjalan</span><strong>{data.summary.sesi_berjalan}</strong></article>
                        <article><span>Pendapatan bulan ini</span><strong>{rupiah(data.summary.pendapatan_bulan_ini)}</strong></article>
                    </section>
                    <div className="ops-overview-columns">
                        <section className="ops-panel">
                            <div className="ops-panel-head"><div><h2>Perlu perhatian</h2><p>{stationsNeedingAttention.length} station perlu ditinjau</p></div><button className="ops-button-secondary" onClick={() => setActiveTab('stations')}>Kelola station</button></div>
                            {stationsNeedingAttention.length ? (
                                <ul className="ops-attention-list">
                                    {stationsNeedingAttention.slice(0, 6).map((station) => {
                                        const hasActiveOperator = (data.operators ?? []).some((operator) => operator.status_akun === 'Aktif' && (operator.id_locations ?? []).map(Number).includes(Number(station.id_location)));
                                        const issues = [station.status !== 'Aktif' ? `Station ${station.status}` : '', !hasActiveOperator ? 'Belum ada Operator aktif' : '', station.chargers.some((charger) => charger.status !== 'Active') ? 'Ada charger perlu ditinjau' : ''].filter(Boolean);
                                        return <li key={station.id_location}><div><strong>{station.nama_lokasi}</strong><span>{issues.join(' · ')}</span></div><button aria-label={`Buka ${station.nama_lokasi}`} onClick={() => { setSelectedStationId(station.id_location); setActiveTab('stations'); }}>Lihat</button></li>;
                                    })}
                                </ul>
                            ) : <div className="ops-empty-state">Semua station aktif dan memiliki Operator.</div>}
                        </section>
                        <section className="ops-panel ops-overview-shortcuts">
                            <h2>Akses cepat</h2>
                            <button onClick={() => setActiveTab('operators')}><FaUsers aria-hidden="true" /><span><strong>Kelola Operator</strong><small>Akun dan penugasan station</small></span></button>
                            <button onClick={() => { setActiveTab('reports'); fetchReport(); }}><FaChartBar aria-hidden="true" /><span><strong>Lihat laporan</strong><small>Pendapatan dan aktivitas</small></span></button>
                            <button onClick={() => { setActiveTab('audit'); fetchAudit(); }}><FaShieldAlt aria-hidden="true" /><span><strong>Audit operasional</strong><small>Telusuri perubahan sistem</small></span></button>
                        </section>
                    </div>
                </main>
            )}

            {/* TAB 1: STASIUN & UNIT CHARGER (FR14-FR18, FR26) */}
            {activeTab === 'stations' && (
                stationCreationOpen ? (
                    <main className="ops-station-create-page">
                        <section className="ops-panel ops-station-wizard">
                            <div className="ops-page-heading">
                                <div><span className="ops-eyebrow">ADMINISTRASI STATION</span><h2>Tambah Station</h2><p>Lengkapi informasi station, penugasan, dan tarif sebelum menyimpan.</p></div>
                                <button className="ops-button-secondary" type="button" onClick={exitStationCreation}>Kembali ke Station</button>
                            </div>
                            <ol className="ops-station-steps" aria-label="Tahapan penambahan station">
                                {['Informasi', 'Operator', 'Tarif awal', 'Tinjau & simpan'].map((label, index) => <li key={label} className={stationCreationStep === index + 1 ? 'active' : stationCreationStep > index + 1 ? 'complete' : ''}><span>{index + 1}</span>{label}</li>)}
                            </ol>
                            {stationCreationFeedback && <div className="ops-inline-error" role="alert">{stationCreationFeedback}</div>}
                            <form className="ops-station-wizard-form" onSubmit={(event) => { event.preventDefault(); setStationCreationFeedback(''); setStationCreationStep((step) => Math.min(4, step + 1)); }}>
                                {stationCreationStep === 1 && <section className="ops-station-step-content">
                                    <div className="ops-form-title"><strong>Informasi lokasi</strong><span>Station baru akan berstatus Nonaktif sampai Admin siap mengaktifkannya.</span></div>
                                    <div className="ops-edit-grid">
                                        <label>Nama lokasi<input required maxLength="255" placeholder="Contoh: De Britto" value={stationForm.nama_lokasi} onChange={(event) => setStationForm((form) => ({ ...form, nama_lokasi: event.target.value }))} /></label>
                                        <label>Alamat<input required placeholder="Alamat lengkap station" value={stationForm.alamat} onChange={(event) => setStationForm((form) => ({ ...form, alamat: event.target.value }))} /></label>
                                        <label>Buka<input required type="time" value={stationForm.jam_buka} onChange={(event) => setStationForm((form) => ({ ...form, jam_buka: event.target.value }))} /></label>
                                        <label>Tutup<input required type="time" value={stationForm.jam_tutup} onChange={(event) => setStationForm((form) => ({ ...form, jam_tutup: event.target.value }))} /></label>
                                    </div>
                                    <StationMapPicker value={stationForm} onChange={(coords) => setStationForm((form) => ({ ...form, ...coords }))} />
                                </section>}

                                {stationCreationStep === 2 && <section className="ops-station-step-content">
                                    <div className="ops-form-title"><strong>Penugasan Operator</strong><span>Station boleh disimpan sebagai Nonaktif tanpa Operator. Operator wajib dipilih untuk aktivasi.</span></div>
                                    {(data.operators ?? []).filter((operator) => operator.status_akun === 'Aktif').length > 0 && <fieldset className="ops-assignment-field"><legend>Pilih satu atau beberapa Operator aktif</legend><div className="ops-checkbox-grid">
                                        {(data.operators ?? []).filter((operator) => operator.status_akun === 'Aktif').map((operator) => <label key={operator.id_user}><input type="checkbox" checked={stationCreationOperatorIds.includes(String(operator.id_user))} onChange={(event) => setStationCreationOperatorIds((ids) => event.target.checked ? [...ids, String(operator.id_user)] : ids.filter((id) => id !== String(operator.id_user)))} />{operator.nama_lengkap} · {operator.email}</label>)}
                                    </div></fieldset>}
                                    {stationCreationOperatorIds.length === 0 && !stationCreationNewOperatorOpen && <div className="ops-station-warning"><strong>Operator wajib dipilih untuk aktivasi.</strong><span>{(data.operators ?? []).some((operator) => operator.status_akun === 'Aktif') ? 'Pilih satu atau beberapa Operator, atau tambahkan Operator baru. Draft tetap dapat disimpan sebagai Nonaktif tanpa penugasan.' : 'Belum ada Operator aktif untuk dipilih. Tambahkan Operator baru atau simpan draft sebagai Nonaktif.'}</span></div>}
                                    <button className="ops-button-secondary" type="button" onClick={() => { setStationCreationNewOperatorOpen((open) => !open); setStationCreationFeedback(''); }}><FaPlus aria-hidden="true" /> {stationCreationNewOperatorOpen ? 'Tutup form Operator baru' : 'Tambah Operator'}</button>
                                    {stationCreationNewOperatorOpen && <div className="ops-new-operator-card">
                                        <div className="ops-form-title"><strong>Akun Operator baru</strong><span>Akun dan penugasannya akan dibuat bersamaan saat station disimpan.</span></div>
                                        <div className="ops-edit-grid">
                                            <label>Nama lengkap<input required autoComplete="off" placeholder="Contoh: Budi Santoso" value={stationCreationNewOperator.nama_lengkap} onChange={(event) => setStationCreationNewOperator((form) => ({ ...form, nama_lengkap: event.target.value }))} /></label>
                                            <label>Email Operator<div className="ops-email-input"><input required type="text" inputMode="email" name="new-operator-email-station" autoComplete="off" autoCapitalize="none" spellCheck={false} maxLength={64} pattern="[a-z0-9][a-z0-9._-]*" title="Gunakan huruf, angka, titik, garis bawah, atau tanda hubung." placeholder="nama.pengguna" value={stationCreationNewOperator.email} onChange={(event) => setStationCreationNewOperator((form) => ({ ...form, email: normalizeOperatorEmailLocalPart(event.target.value) }))} /><span>{OPERATOR_EMAIL_DOMAIN}</span></div></label>
                                            <label>Password awal<input required type="password" name="new-operator-password-station" autoComplete="new-password" minLength="8" pattern="(?=.*[A-Za-z])(?=.*[0-9]).{8,}" title={OPERATOR_PASSWORD_MESSAGE} placeholder="Minimal 8 karakter, huruf dan angka" value={stationCreationNewOperator.password} onChange={(event) => setStationCreationNewOperator((form) => ({ ...form, password: event.target.value }))} /><small>{OPERATOR_PASSWORD_MESSAGE}</small></label>
                                            <label>Nomor telepon<input required type="tel" inputMode="numeric" autoComplete="off" pattern={PHONE_PATTERN} maxLength={PHONE_MAX_DIGITS} title={PHONE_VALIDATION_MESSAGE} placeholder="08xxxxxxxxxx" value={stationCreationNewOperator.nomor_telepon} onChange={(event) => setStationCreationNewOperator((form) => ({ ...form, nomor_telepon: normalizeOperatorPhone(event.target.value) }))} /></label><small>{PHONE_VALIDATION_MESSAGE}</small>
                                        </div>
                                    </div>}
                                </section>}

                                {stationCreationStep === 3 && <section className="ops-station-step-content">
                                    <div className="ops-form-title"><strong>Tarif awal</strong><span>Tarif awal boleh diatur di sini atau ditambahkan setelah station dibuat. Jika mulai mengisi, lengkapi semua nilai.</span></div>
                                    <div className="ops-edit-grid">
                                        <label>Tarif per kWh <span>(minimal Rp1.000)</span><input type="number" min="1000" step="1" placeholder="Contoh: 2500" value={stationCreationTariff.harga_per_kwh} onChange={(event) => setStationCreationTariff((form) => ({ ...form, harga_per_kwh: event.target.value }))} /></label>
                                        <label>Biaya minimum <span>(opsional, default Rp0)</span><input type="number" min="0" step="1" value={stationCreationTariff.biaya_minimum} onChange={(event) => setStationCreationTariff((form) => ({ ...form, biaya_minimum: event.target.value }))} /></label>
                                        <label>Biaya parkir flat per sesi <span>(maksimal Rp100.000)</span><input type="number" min="0" max="100000" step="1" title="Parkir flat maksimal Rp100.000 per sesi." placeholder="Contoh: 2000" value={stationCreationTariff.biaya_parkir_flat} onChange={(event) => setStationCreationTariff((form) => ({ ...form, biaya_parkir_flat: event.target.value }))} /></label>
                                    </div>
                                </section>}

                                {stationCreationStep === 4 && <section className="ops-station-step-content">
                                    <div className="ops-form-title"><strong>Tinjau sebelum disimpan</strong><span>Station dapat langsung diaktifkan setelah sekurangnya satu Operator aktif ditugaskan.</span></div>
                                    <dl className="ops-station-review">
                                        <div><dt>Kode station</dt><dd>Dibuat otomatis saat disimpan<small>Kode pencarian terpisah dari ID database.</small></dd></div>
                                        <div><dt>Station</dt><dd>{stationForm.nama_lokasi || '—'}<small>{stationForm.alamat || 'Alamat belum diisi'}</small></dd></div>
                                        <div><dt>Koordinat</dt><dd>{stationForm.latitude}, {stationForm.longitude}</dd></div>
                                        <div><dt>Jam operasional</dt><dd>{stationForm.jam_buka}–{stationForm.jam_tutup}</dd></div>
                                        <div><dt>Operator</dt><dd>{[
                                            ...(data.operators ?? []).filter((operator) => stationCreationOperatorIds.includes(String(operator.id_user))).map((operator) => operator.nama_lengkap),
                                            ...(stationCreationNewOperatorOpen ? [`${stationCreationNewOperator.nama_lengkap || 'Operator baru'} (akun baru)`] : []),
                                        ].join(', ') || 'Belum ditugaskan'}</dd></div>
                                        <div><dt>Tarif awal</dt><dd>{stationCreationTariff.harga_per_kwh ? `${rupiah(stationCreationTariff.harga_per_kwh)}/kWh · minimum ${rupiah(stationCreationTariff.biaya_minimum)} · parkir flat ${rupiah(stationCreationTariff.biaya_parkir_flat)}` : 'Belum diatur; dapat ditambahkan dari tab Tarif setelah station dibuat.'}</dd></div>
                                    </dl>
                                    <label>Alasan aktivasi <span>(wajib jika memilih Simpan & Aktifkan)</span><textarea minLength="4" rows="3" value={stationCreationReason} aria-invalid={Boolean(stationCreationReasonError)} aria-describedby={stationCreationReasonError ? 'station-creation-reason-error' : undefined} onChange={(event) => { setStationCreationReason(event.target.value); if (stationCreationReasonError) setStationCreationReasonError(''); }} placeholder="Jelaskan alasan station siap diaktifkan" />{stationCreationReasonError && <small id="station-creation-reason-error" className="ops-inline-error" role="alert">{stationCreationReasonError}</small>}</label>
                                </section>}

                                <div className="ops-station-wizard-actions">
                                    <button className="ops-button-secondary" type="button" disabled={stationCreationStep === 1 || stationCreationBusy} onClick={() => { setStationCreationFeedback(''); setStationCreationStep((step) => Math.max(1, step - 1)); }}>Kembali</button>
                                    {stationCreationStep < 4 ? <button className="ops-button-primary" type="submit">Lanjut</button> : <>
                                        <button className="ops-button-secondary" type="button" disabled={stationCreationBusy} onClick={() => submitStation(null, false)}>{stationCreationBusy ? 'Menyimpan…' : 'Simpan sebagai Nonaktif'}</button>
                                        <button className="ops-button-primary" type="button" disabled={stationCreationBusy} onClick={() => submitStation(null, true)}>{stationCreationBusy ? 'Memproses…' : 'Simpan & Aktifkan'}</button>
                                    </>}
                                </div>
                            </form>
                        </section>
                    </main>
                ) : <main className="ops-station-page">
                    <section className="ops-panel ops-station-directory">
                        <div className="ops-panel-head">
                            <div><h2>Daftar Station</h2><p>Cari kode, nama, atau alamat; pilih Detail untuk melihat charger dan port.</p></div>
                            <div className="ops-head-actions"><span>{filteredStations.length} dari {data.stations.length} station</span>{isAdmin && <button type="button" className="ops-button-primary" onClick={startStationCreation}><FaPlus aria-hidden="true" /> Tambah Station</button>}</div>
                        </div>
                        <div className="ops-station-filters">
                            <label className="ops-station-search">Cari station
                                <input type="search" name="station-directory-search" autoComplete="off" value={stationSearch} onChange={(event) => { setStationSearch(event.target.value); setStationPage(1); setSelectedStationId(null); setStationDetailTab('overview'); }} placeholder="Kode SPKLU, nama, atau alamat" />
                            </label>
                            <label>Status station
                                <select value={stationStatusFilter} onChange={(event) => { setStationStatusFilter(event.target.value); setStationPage(1); setSelectedStationId(null); setStationDetailTab('overview'); }}>
                                    <option value="all">Semua status</option>
                                    {STATION_STATUS.map((status) => <option key={status} value={status}>{readableStatus(status)}</option>)}
                                </select>
                            </label>
                        </div>
                        <div className="ops-table-wrap">
                            <table className="ops-table ops-station-table">
                                <thead><tr>
                                    <SortableTableHeader label="Station" sortKey="kode_station" sortState={stationSort} onSort={sortStations} />
                                    <SortableTableHeader label="Status" sortKey="status" sortState={stationSort} onSort={sortStations} />
                                    <SortableTableHeader label="Charger aktif" sortKey="charger" sortState={stationSort} onSort={sortStations} />
                                    <SortableTableHeader label="Port tersedia" sortKey="ports" sortState={stationSort} onSort={sortStations} />
                                    <SortableTableHeader label="Jam operasional" sortKey="hours" sortState={stationSort} onSort={sortStations} />
                                    {isAdmin && <SortableTableHeader label="Operator aktif" sortKey="operators" sortState={stationSort} onSort={sortStations} />}
                                    <th>Aksi</th>
                                </tr></thead>
                                <tbody>
                                    {stationPageRows.length > 0 ? stationPageRows.map((station) => {
                                        const portSummary = getStationPortSummary(station);
                                        const isSelected = selectedStation?.id_location === station.id_location;
                                        return <tr key={station.id_location} className={isSelected ? 'ops-station-row-selected' : ''}>
                                            <td><strong>{station.kode_station}</strong><small>{station.nama_lokasi}</small><small>{station.alamat}</small></td>
                                            <td><span className={`ops-status-pill ops-status-${String(station.status).toLowerCase()}`}>{readableStatus(station.status)}</span></td>
                                            <td>{station.charger_tersedia ?? 0}/{station.charger_total ?? station.chargers?.length ?? 0}</td>
                                            <td>{portSummary.available}/{portSummary.total}</td>
                                            <td>{station.jam_buka}–{station.jam_tutup}</td>
                                            {isAdmin && <td>{getAssignedOperatorCount(station.id_location)}</td>}
                                            <td><button type="button" className="ops-button-secondary ops-compact-button" aria-pressed={isSelected} onClick={() => { setSelectedStationId(station.id_location); setStationDetailTab('overview'); requestAnimationFrame(() => document.getElementById('ops-station-detail-panel')?.scrollIntoView({ behavior: 'smooth', block: 'start' })); }}>Detail</button></td>
                                        </tr>;
                                    }) : <tr><td colSpan={isAdmin ? 7 : 6} className="ops-table-empty">Tidak ada station yang cocok. Ubah pencarian atau filter status.</td></tr>}
                                </tbody>
                            </table>
                        </div>
                        <TablePagination page={visibleStationPage} total={sortedStations.length} pageSize={ADMIN_TABLE_PAGE_SIZE} onPageChange={(page) => { setStationPage(page); setSelectedStationId(null); setStationDetailTab('overview'); }} />
                    </section>

                    <section id="ops-station-detail-panel" className="ops-panel ops-detail">
                        {!selectedStation && <p className="ops-empty-state">Tidak ada station yang cocok. Ubah kata pencarian atau filter status untuk melihat detail station.</p>}
                        {selectedStation && (
                            <>
                                <div className="ops-panel-head">
                                    <div>
                                        <span className="ops-station-code">{selectedStation.kode_station}</span>
                                        <h2>{selectedStation.nama_lokasi}</h2>
                                        <p>{selectedStation.alamat}</p>
                                    </div>
                                    <select aria-label="Ubah status station" value={selectedStation.status} onChange={(e) => { setReasonText(''); setReasonAction({ kind: 'station', item: selectedStation, value: e.target.value }); }}>
                                        {STATION_STATUS.map((status) => <option key={status} value={status}>{readableStatus(status)}</option>)}
                                    </select>
                                </div>

                                <div className="ops-station-summary">
                                    <span className={`ops-status-pill ops-status-${String(selectedStation.status).toLowerCase()}`}>{selectedStation.status}</span>
                                    <span>{selectedStation.chargers.length} unit · {getStationPortSummary(selectedStation).available}/{getStationPortSummary(selectedStation).total} port tersedia</span>
                                    {isAdmin && <button className="ops-button-secondary" type="button" onClick={() => editingStation ? setEditingStation(false) : beginEditStation()}><FaEdit aria-hidden="true" /> {editingStation ? 'Tutup edit' : 'Edit informasi'}</button>}
                                </div>

                                <nav className="ops-station-detail-tabs" aria-label="Bagian detail station">
                                    {[['overview', 'Ringkasan'], ...(isAdmin ? [['operators', 'Petugas']] : []), ['chargers', 'Charger & Port'], ['tariffs', 'Tarif']].map(([tab, label]) => (
                                        <button key={tab} type="button" className={stationDetailTab === tab ? 'active' : ''} aria-current={stationDetailTab === tab ? 'page' : undefined} onClick={() => { if (tab === 'operators' && stationDetailTab !== 'operators') { setStationOperatorDraft([...selectedStationOperatorIds]); setStationOperatorSearch(''); } setStationDetailTab(tab); }}>{label}</button>
                                    ))}
                                </nav>

                                {stationDetailTab === 'overview' && (
                                    <section className="ops-station-overview" aria-label="Ringkasan kondisi station">
                                        <div className="ops-station-metrics">
                                            <article><span>Status lokasi</span><strong>{readableStatus(selectedStation.status)}</strong></article>
                                            <article><span>Unit operasional</span><strong>{selectedStation.charger_tersedia}/{selectedStation.charger_total}</strong></article>
                                            <article><span>Port tersedia</span><strong>{getStationPortSummary(selectedStation).available}/{getStationPortSummary(selectedStation).total}</strong></article>
                                            <article><span>Jam operasional</span><strong>{selectedStation.jam_buka}–{selectedStation.jam_tutup}</strong></article>
                                        </div>
                                        {isAdmin && <p className={`ops-assignment-note ${getAssignedOperatorCount(selectedStation.id_location) === 0 ? 'needs-action' : ''}`}>
                                            {getAssignedOperatorCount(selectedStation.id_location) > 0
                                                ? `${getAssignedOperatorCount(selectedStation.id_location)} operator ditugaskan ke station ini.`
                                                : 'Belum ada Operator aktif ditugaskan. Station harus tetap Nonaktif sampai petugas aktif ditetapkan.'}
                                        </p>}
                                        {selectedStation.fasilitas && <p className="ops-data-note">Fasilitas: {selectedStation.fasilitas}</p>}
                                        {selectedStation.foto && <img src={`http://127.0.0.1:8000${selectedStation.foto}`} alt={selectedStation.nama_lokasi} style={{ maxWidth: '320px', maxHeight: '240px', width: '100%', objectFit: 'cover', borderRadius: '8px', marginTop: '8px' }} />}
                                        <p className="ops-data-note">Status unit diatur manual. Ketersediaan port dihitung dari port berstatus Available pada unit operasional; port yang sedang mengisi mengikuti sesi aktif.</p>
                                    </section>
                                )}

                                {stationDetailTab === 'overview' && isAdmin && editingStation && editStationForm && (
                                    <form className="ops-form ops-edit-station-form" onSubmit={submitEditStation}>
                                        <div className="ops-form-title">
                                            <strong>Edit Station</strong>
                                            <span>Perbarui informasi lokasi dan titik peta station.</span>
                                        </div>
                                        <div className="ops-edit-grid">
                                            <label>
                                                Nama Station
                                                <input value={editStationForm.nama_lokasi} onChange={(e) => setEditStationForm((p) => ({ ...p, nama_lokasi: e.target.value }))} />
                                            </label>
                                            <label>
                                                Alamat
                                                <input value={editStationForm.alamat} onChange={(e) => setEditStationForm((p) => ({ ...p, alamat: e.target.value }))} />
                                            </label>
                                        </div>
                                        <StationMapPicker value={editStationForm} onChange={(coords) => setEditStationForm((p) => ({ ...p, ...coords }))} />
                                        <div className="ops-inline-fields">
                                            <label>
                                                Buka
                                                <input type="time" value={editStationForm.jam_buka} onChange={(e) => setEditStationForm((p) => ({ ...p, jam_buka: e.target.value }))} />
                                            </label>
                                            <label>
                                                Tutup
                                                <input type="time" value={editStationForm.jam_tutup} onChange={(e) => setEditStationForm((p) => ({ ...p, jam_tutup: e.target.value }))} />
                                            </label>
                                            <label>Fasilitas<textarea value={editStationForm.fasilitas} onChange={(e) => setEditStationForm((p) => ({ ...p, fasilitas: e.target.value }))} /></label>
                                            <label>Foto station<input type="file" accept="image/png,image/jpeg" onChange={(e) => setEditStationForm((p) => ({ ...p, fotoFile: e.target.files?.[0] ?? null }))} /></label>
                                        </div>
                                        <label>Alasan perubahan<input required minLength="5" value={editStationForm.alasan} onChange={(e) => setEditStationForm((p) => ({ ...p, alasan: e.target.value }))} placeholder="Jelaskan alasan perubahan data" /></label>
                                        <div className="ops-form-actions"><button type="submit" className="ops-button-primary">Simpan perubahan</button><button type="button" className="ops-button-secondary" onClick={() => setEditingStation(false)}>Batal</button></div>
                                    </form>
                                )}

                                {stationDetailTab === 'operators' && isAdmin && <section className="ops-station-operators" aria-label="Kelola petugas station">
                                    <div className="ops-panel-head"><div><h3>Petugas station ini</h3><p>Pilih Operator aktif yang bertugas di {selectedStation.nama_lokasi}. Penugasan mereka di station lain tetap dipertahankan.</p></div><span>{stationOperatorDraft.length} dipilih</span></div>
                                    <label className="ops-station-search">Cari Operator<input type="search" name="station-operator-search" autoComplete="off" value={stationOperatorSearch} onChange={(event) => setStationOperatorSearch(event.target.value)} placeholder="Nama, email, atau nomor telepon" /></label>
                                    <div className="ops-checkbox-grid ops-station-operator-list">
                                        {(data.operators ?? []).filter((operator) => operator.status_akun === 'Aktif' || stationOperatorDraft.includes(String(operator.id_user))).filter((operator) => `${operator.nama_lengkap} ${operator.email} ${operator.nomor_telepon ?? ''}`.toLocaleLowerCase('id-ID').includes(stationOperatorSearch.trim().toLocaleLowerCase('id-ID'))).map((operator) => {
                                            const selected = stationOperatorDraft.includes(String(operator.id_user));
                                            const assignedHere = selectedStationOperatorIds.includes(String(operator.id_user));
                                            return <label key={operator.id_user} className="ops-station-operator-option"><input type="checkbox" checked={selected} disabled={!selected && operator.status_akun !== 'Aktif'} onChange={(event) => setStationOperatorDraft((ids) => event.target.checked ? [...ids, String(operator.id_user)] : ids.filter((id) => id !== String(operator.id_user)))} /><span><strong>{operator.nama_lengkap}</strong><small>{operator.email} · {operator.nomor_telepon || 'Nomor telepon belum tersedia'}</small></span><em>{assignedHere ? `Ditugaskan · ${operator.status_akun}` : operator.status_akun}</em></label>;
                                        })}
                                        {(data.operators ?? []).filter((operator) => operator.status_akun === 'Aktif' || stationOperatorDraft.includes(String(operator.id_user))).filter((operator) => `${operator.nama_lengkap} ${operator.email} ${operator.nomor_telepon ?? ''}`.toLocaleLowerCase('id-ID').includes(stationOperatorSearch.trim().toLocaleLowerCase('id-ID'))).length === 0 && <p className="ops-empty-state">Tidak ada Operator yang cocok dengan pencarian.</p>}
                                    </div>
                                    {stationOperatorDraft.some((id) => (data.operators ?? []).some((operator) => String(operator.id_user) === id && operator.status_akun !== 'Aktif')) && <div className="ops-station-warning"><strong>Ada akun Operator nonaktif dalam pilihan.</strong><span>Lepas akun nonaktif dari station sebelum menyimpan. Penugasan lain milik akun tersebut tidak berubah.</span></div>}
                                    {selectedStation.status === 'Aktif' && stationOperatorDraft.filter((id) => (data.operators ?? []).some((operator) => String(operator.id_user) === id && operator.status_akun === 'Aktif')).length === 0 && <div className="ops-station-warning"><strong>Station aktif harus memiliki minimal satu Operator aktif.</strong><span>Tambahkan petugas pengganti atau ubah status station menjadi Nonaktif melalui pilihan status di atas sebelum menyimpan.</span></div>}
                                    <div className="ops-assignment-preview"><strong>Perubahan yang akan disimpan</strong><span>{stationOperatorChanges.added.length} Operator ditambahkan · {stationOperatorChanges.removed.length} Operator dilepas</span>{stationOperatorChanges.added.length > 0 && <small>Ditambahkan: {stationOperatorChanges.addedNames.join(', ')}</small>}{stationOperatorChanges.removed.length > 0 && <small>Dilepas: {stationOperatorChanges.removedNames.join(', ')}</small>}</div>
                                    <div className="ops-form-actions"><button type="button" className="ops-button-primary" disabled={savingStationOperators || stationOperatorDraft.some((id) => (data.operators ?? []).some((operator) => String(operator.id_user) === id && operator.status_akun !== 'Aktif')) || (selectedStation.status === 'Aktif' && stationOperatorDraft.filter((id) => (data.operators ?? []).some((operator) => String(operator.id_user) === id && operator.status_akun === 'Aktif')).length === 0) || (stationOperatorDraft.length === selectedStationOperatorIds.length && stationOperatorDraft.every((id) => selectedStationOperatorIds.includes(id)))} onClick={saveStationOperators}>{savingStationOperators ? 'Menyimpan…' : 'Simpan perubahan petugas'}</button><button type="button" className="ops-button-secondary" disabled={savingStationOperators} onClick={() => setStationOperatorDraft([...selectedStationOperatorIds])}>Batalkan perubahan</button></div>
                                </section>}

                                {stationDetailTab === 'tariffs' && <>
                                <div className="ops-tarif-row">
                                    <div><span>Tarif/kWh saat ini</span><strong>{selectedStation.tarif ? rupiah(selectedStation.tarif.harga_per_kwh) : 'Belum diatur'}</strong></div>
                                    <div><span>Biaya minimum (opsional)</span><strong>{selectedStation.tarif ? rupiah(selectedStation.tarif.biaya_minimum) : 'Belum diatur'}</strong></div>
                                    <div><span>Parkir flat per sesi</span><strong>{selectedStation.tarif ? rupiah(selectedStation.tarif.biaya_parkir_flat) : 'Belum diatur'}</strong></div>
                                </div>

                                <form className="ops-form ops-tarif-form" onSubmit={submitTarif}>
                                    <label>Tarif/kWh <span>(minimal Rp1.000)</span><input min="1000" required placeholder="Tarif/kWh" type="number" value={tarifForm.harga_per_kwh} onChange={(e) => setTarifForm((p) => ({ ...p, harga_per_kwh: e.target.value }))} /></label>
                                    <label>Biaya minimum <span>(opsional, default Rp0)</span><input min="0" type="number" value={tarifForm.biaya_minimum} onChange={(e) => setTarifForm((p) => ({ ...p, biaya_minimum: e.target.value }))} /></label>
                                    <label>Parkir flat per sesi <span>(maksimal Rp100.000)</span><input min="0" max="100000" title="Parkir flat maksimal Rp100.000 per sesi." required placeholder="Parkir" type="number" value={tarifForm.biaya_parkir_flat} onChange={(e) => setTarifForm((p) => ({ ...p, biaya_parkir_flat: e.target.value }))} /></label>
                                    <label>Waktu berlaku<select value={tarifForm.mode} onChange={(e) => setTarifForm((p) => ({ ...p, mode: e.target.value }))}><option value="immediate">Langsung</option><option value="scheduled">Terjadwal</option></select></label>
                                    {tarifForm.mode === 'scheduled' && <label>Mulai berlaku<input type="datetime-local" required value={tarifForm.effective_at} onChange={(e) => setTarifForm((p) => ({ ...p, effective_at: e.target.value }))} /></label>}
                                    <button type="submit" className="ops-button-primary">{editingScheduledTarifId ? 'Simpan Jadwal' : tarifForm.mode === 'scheduled' ? 'Jadwalkan Tarif' : 'Terapkan Tarif'}</button>
                                    {editingScheduledTarifId && <button type="button" className="ops-button-secondary" onClick={() => { setEditingScheduledTarifId(null); setTarifForm({ harga_per_kwh: '', biaya_minimum: '0', biaya_parkir_flat: '', mode: 'immediate', effective_at: '' }); }}>Batal edit</button>}
                                </form>
                                <div className="ops-tariff-preview" aria-live="polite">
                                    <strong>Ringkasan perubahan tarif</strong>
                                    <span>Tarif sekarang: {selectedStation.tarif ? `${rupiah(selectedStation.tarif.harga_per_kwh)}/kWh · minimum ${rupiah(selectedStation.tarif.biaya_minimum)} · parkir flat ${rupiah(selectedStation.tarif.biaya_parkir_flat)}` : 'Belum ada tarif berjalan.'}</span>
                                    <span>Tarif baru: {tarifForm.harga_per_kwh ? rupiah(tarifForm.harga_per_kwh) : '—'}/kWh · minimum {tarifForm.biaya_minimum ? rupiah(tarifForm.biaya_minimum) : '—'} · parkir flat {tarifForm.biaya_parkir_flat ? rupiah(tarifForm.biaya_parkir_flat) : '—'}</span>
                                    <span>Mulai berlaku: {tarifForm.mode === 'scheduled' ? formatTariffDate(tarifForm.effective_at) : 'Setelah perubahan disimpan'}. Sesi yang sudah berjalan tetap memakai tarif saat sesi dimulai.</span>
                                </div>
                                {selectedStation.tarif_terjadwal?.length > 0 && <section className="ops-scheduled-tariffs"><h3>Jadwal tarif</h3>{selectedStation.tarif_terjadwal.map((tarif) => <article key={tarif.id_tarif}><div><strong>{new Date(tarif.periode_mulai).toLocaleString('id-ID')}</strong><span>{rupiah(tarif.harga_per_kwh)}/kWh · minimum {rupiah(tarif.biaya_minimum)} · parkir flat {rupiah(tarif.biaya_parkir_flat)}</span></div><div><button type="button" onClick={() => { const date = new Date(tarif.periode_mulai); date.setMinutes(date.getMinutes() - date.getTimezoneOffset()); setEditingScheduledTarifId(tarif.id_tarif); setTarifForm({ harga_per_kwh: String(tarif.harga_per_kwh), biaya_minimum: String(tarif.biaya_minimum), biaya_parkir_flat: String(tarif.biaya_parkir_flat), mode: 'scheduled', effective_at: date.toISOString().slice(0, 16) }); }}>Ubah</button><button type="button" onClick={async () => { try { await cancelScheduledTarif(tarif.id_tarif); await fetchDashboard(); setFeedback('Jadwal tarif dibatalkan.'); } catch (err) { setFeedbackError(errorMessage(err, 'Jadwal tarif tidak dapat dibatalkan.')); } }}>Batalkan</button></div></article>)}</section>}
                                </>}

                                {stationDetailTab === 'chargers' && <>
                                    <div className="ops-panel-head ops-charger-table-head">
                                        <div><h3>Daftar Charger</h3><p>Port tetap dikelompokkan di bawah charger induknya.</p></div>
                                        <button className="ops-button-primary" type="button" onClick={() => setAddingCharger((open) => !open)}><FaPlus aria-hidden="true" /> {addingCharger ? 'Tutup form' : 'Tambah Charger'}</button>
                                    </div>
                                    {addingCharger && <form className="ops-technical-form" onSubmit={submitNewCharger}><strong>Charger baru · {selectedStation.nama_lokasi}</strong><label>Kode unit<input name="kode_perangkat" required maxLength={12} placeholder="Contoh: CHG-001" /></label><label>Merek / model<input name="merek_model" required placeholder="Contoh: ABB Terra 184" /></label><label>Daya total (kW)<input name="kap_tot_kw" type="number" min="1" required placeholder="Contoh: 180" /></label><label>Alasan penambahan<input name="alasan" minLength={5} maxLength={500} required placeholder="Contoh: Penambahan charger awal untuk station baru" /></label><div className="ops-form-actions"><button className="ops-button-primary" type="submit">Simpan Charger</button><button className="ops-button-secondary" type="button" onClick={() => setAddingCharger(false)}>Batal</button></div></form>}
                                    {sortedStationChargers.length > 0 ? <div className="ops-table-wrap">
                                        <table className="ops-table ops-charger-table">
                                            <thead><tr>
                                                <SortableTableHeader label="Charger" sortKey="kode_perangkat" sortState={chargerSort} onSort={sortStationChargers} />
                                                <SortableTableHeader label="Daya" sortKey="daya" sortState={chargerSort} onSort={sortStationChargers} />
                                                <SortableTableHeader label="Status" sortKey="status" sortState={chargerSort} onSort={sortStationChargers} />
                                                <SortableTableHeader label="Port tersedia" sortKey="ports" sortState={chargerSort} onSort={sortStationChargers} />
                                                <th>Aksi</th>
                                            </tr></thead>
                                            <tbody>{sortedStationChargers.map((charger) => {
                                                const ports = charger.ports ?? [];
                                                const availablePorts = charger.status === 'Active' ? ports.filter((port) => port.status_port === 'Available').length : 0;
                                                const isExpanded = expandedChargerId === charger.id_charger;
                                                const editedPort = ports.find((port) => port.id_port === editingPortId);
                                                return <Fragment key={charger.id_charger}>
                                                    <tr>
                                                        <td><strong>{charger.kode_perangkat}</strong><small>{charger.merek_model}</small></td>
                                                        <td>{charger.kap_tot_kw} kW</td>
                                                        <td><select aria-label={`Status ${charger.kode_perangkat}`} value={charger.status} onChange={(e) => { setReasonText(''); setReasonAction({ kind: 'charger', item: charger, value: e.target.value }); }}>{CHARGER_STATUS.map((status) => <option key={status} value={status}>{readableStatus(status)}</option>)}</select></td>
                                                        <td>{availablePorts}/{ports.length}</td>
                                                        <td><div className="ops-form-actions ops-charger-table-actions">
                                                            <button className="ops-button-secondary ops-compact-button" type="button" onClick={() => { setExpandedChargerId(charger.id_charger); setEditingChargerId((current) => current === charger.id_charger ? null : charger.id_charger); }}>{editingChargerId === charger.id_charger ? 'Tutup edit' : 'Data unit'}</button>
                                                            <button className="ops-button-secondary ops-compact-button" type="button" aria-expanded={isExpanded} onClick={() => setExpandedChargerId((current) => current === charger.id_charger ? null : charger.id_charger)}>{isExpanded ? 'Tutup port' : `Lihat ${ports.length} port`}</button>
                                                        </div></td>
                                                    </tr>
                                                    {isExpanded && <tr className="ops-charger-expanded-row"><td colSpan="5"><div className="ops-charger-expanded">
                                                        {editingChargerId === charger.id_charger && <form className="ops-technical-form" onSubmit={(e) => submitChargerDetails(e, charger)}>
                                                            <label>Kode unit<input name="kode_perangkat" required defaultValue={charger.kode_perangkat} /></label>
                                                            <label>Merek / model<input name="merek_model" required defaultValue={charger.merek_model} /></label>
                                                            <label>Daya total (kW)<input name="kap_tot_kw" type="number" min="1" required defaultValue={charger.kap_tot_kw} /></label>
                                                            <label>Alasan perubahan<input name="alasan" minLength="5" required placeholder="Jelaskan alasan perubahan data" /></label>
                                                            <div className="ops-form-actions"><button className="ops-button-primary" type="submit">Simpan data unit</button><button className="ops-button-secondary" type="button" onClick={() => setEditingChargerId(null)}>Batal</button></div>
                                                        </form>}
                                                        <div className="ops-panel-head ops-port-table-head"><div><h4>Port dan konektor</h4><p>{ports.length} port · {availablePorts} tersedia</p></div><button className="ops-button-secondary" type="button" onClick={() => setAddingPortFor((current) => current === charger.id_charger ? null : charger.id_charger)}><FaPlus aria-hidden="true" /> {addingPortFor === charger.id_charger ? 'Tutup form' : 'Tambah Port'}</button></div>
                                                        {addingPortFor === charger.id_charger && <form className="ops-technical-form" onSubmit={(e) => submitNewPort(e, charger)}><label>Nomor port <span>(otomatis)</span><input value={nextPortNumber(ports)} readOnly aria-readonly="true" /></label><label>Tipe konektor<select name="tipe_konektor"><option value="ccs2">CCS2</option><option value="type_2">Type 2</option><option value="chademo">CHAdeMO</option><option value="gbt">GB/T</option></select></label><label>Mode<select name="tipe_charging"><option value="DC">DC</option><option value="AC">AC</option></select></label><label>Daya maksimum (kW)<input name="daya_maks_kw" type="number" min="1" step="0.1" required /></label><label>Alasan penambahan<input name="alasan" minLength={5} maxLength={500} required placeholder="Alasan pencatatan port baru" /></label><div className="ops-form-actions"><button className="ops-button-primary" type="submit">Simpan Port</button><button className="ops-button-secondary" type="button" onClick={() => setAddingPortFor(null)}>Batal</button></div></form>}
                                                        {ports.length > 0 ? <div className="ops-table-wrap ops-port-table-wrap"><table className="ops-table ops-port-table"><thead><tr><th>Port</th><th>Konektor</th><th>Mode</th><th>Daya</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
                                                            {ports.map((port) => <tr key={port.id_port}>
                                                                <td><strong>{port.nomor_port}</strong></td><td>{readableStatus(port.tipe_konektor)}</td><td>{port.tipe_charging}</td><td>{port.daya_maks_kw} kW</td>
                                                                <td>{['Charging', 'Reserved'].includes(port.status_port) ? <span className="ops-status-pill">{readableStatus(port.status_port)} · sistem</span> : <select aria-label={`Status port ${port.nomor_port}`} value={port.status_port} onChange={(e) => { setReasonText(''); setReasonAction({ kind: 'port', item: port, value: e.target.value }); }}><option value="Available">Tersedia</option><option value="Out of Order">Gangguan</option><option value="Maintenance">Perawatan</option></select>}</td>
                                                                <td><button className="ops-button-secondary ops-compact-button" type="button" onClick={() => setEditingPortId((current) => current === port.id_port ? null : port.id_port)}>{editingPortId === port.id_port ? 'Tutup edit' : 'Edit'}</button></td>
                                                            </tr>)}
                                                        </tbody></table></div> : <p className="ops-empty-state">Belum ada port pada charger ini.</p>}
                                                        {editedPort && <form className="ops-technical-form" onSubmit={(e) => submitPortDetails(e, editedPort)}>
                                                            <label>Nomor port<input name="nomor_port" required defaultValue={editedPort.nomor_port} /></label>
                                                            <label>Tipe konektor<select name="tipe_konektor" defaultValue={editedPort.tipe_konektor}><option value="ccs2">CCS2</option><option value="type_2">Type 2</option><option value="chademo">CHAdeMO</option><option value="gbt">GB/T</option></select></label>
                                                            <label>Mode<select name="tipe_charging" defaultValue={editedPort.tipe_charging}><option value="AC">AC</option><option value="DC">DC</option></select></label>
                                                            <label>Daya port (kW)<input name="daya_maks_kw" type="number" step="0.1" min="1" required defaultValue={editedPort.daya_maks_kw} /></label>
                                                            <label>Alasan perubahan<input name="alasan" minLength="5" required placeholder="Jelaskan alasan perubahan data" /></label>
                                                            <div className="ops-form-actions"><button className="ops-button-primary" type="submit">Simpan data port</button><button className="ops-button-secondary" type="button" onClick={() => setEditingPortId(null)}>Batal</button></div>
                                                        </form>}
                                                    </div></td></tr>}
                                                </Fragment>;
                                            })}</tbody>
                                        </table>
                                    </div> : <p className="ops-empty-state">Belum ada charger di station ini.</p>}
                                </>}
                            </>
                        )}
                    </section>
                </main>
            )}

            {/* TAB 2: LAPORAN & UTILISASI (FR39, FR40, FR41) */}
            {activeTab === 'reports' && (
                <section className="ops-panel">
                    <div className="ops-page-heading"><div><span className="ops-eyebrow">ANALISIS OPERASIONAL</span><h2>Laporan</h2><p>Ringkasan pendapatan dan utilisasi, laporan gangguan, serta riwayat transaksi charging berdasarkan station dan periode.</p></div>{reportView !== 'history' && <button type="button" className="ops-button-primary" onClick={downloadReportPdf} disabled={reportLoading || !reportData}><FaDownload aria-hidden="true" /> Unduh PDF</button>}</div>
                    <div className="ops-report-views" role="tablist" aria-label="Jenis laporan">
                        <button type="button" role="tab" aria-selected={reportView === 'summary'} className={reportView === 'summary' ? 'active' : ''} onClick={() => { setReportView('summary'); fetchReport(); }}>Ringkasan Pendapatan &amp; Utilisasi</button>
                        <button type="button" role="tab" aria-selected={reportView === 'history'} className={reportView === 'history' ? 'active' : ''} onClick={() => { setReportView('history'); fetchReportTransactions(1); }}>Riwayat Transaksi</button>
                        <button type="button" role="tab" aria-selected={reportView === 'malfunctions'} className={reportView === 'malfunctions' ? 'active' : ''} onClick={() => { setReportView('malfunctions'); fetchReport(); }}>Laporan Gangguan ({reportData?.summary?.malfunctions?.total ?? 0})</button>
                    </div>
                    <form className="ops-report-filters" onSubmit={(e) => { e.preventDefault(); setReportTransactionsPage(1); fetchReport(); if (reportView === 'history') fetchReportTransactions(1); }}>
                        <label>Dari tanggal<input type="date" value={reportFilters.from} max={reportFilters.to} onChange={(e) => setReportFilters((filters) => ({ ...filters, from: e.target.value }))} /></label>
                        <label>Sampai tanggal<input type="date" value={reportFilters.to} min={reportFilters.from} onChange={(e) => setReportFilters((filters) => ({ ...filters, to: e.target.value }))} /></label>
                        <label>Station<select value={reportFilters.id_location} onChange={(e) => setReportFilters((filters) => ({ ...filters, id_location: e.target.value, id_charger: '' }))}><option value="">Semua station</option>{data.stations.map((station) => <option key={station.id_location} value={station.id_location}>{station.nama_lokasi}</option>)}</select></label>
                        <label>Charger<select value={reportFilters.id_charger} onChange={(e) => setReportFilters((filters) => ({ ...filters, id_charger: e.target.value }))}><option value="">Semua charger</option>{data.stations.filter((station) => !reportFilters.id_location || String(station.id_location) === reportFilters.id_location).flatMap((station) => station.chargers.map((charger) => <option key={charger.id_charger} value={charger.id_charger}>{station.nama_lokasi} · {charger.kode_perangkat}</option>))}</select></label>
                        <label>Status sesi<select value={reportFilters.status_sesi} onChange={(e) => setReportFilters((filters) => ({ ...filters, status_sesi: e.target.value }))}><option value="">Semua status</option><option value="Pending">Menunggu</option><option value="Berlangsung">Berlangsung</option><option value="Selesai">Selesai</option><option value="Gagal">Gagal</option><option value="Dibatalkan">Dibatalkan</option></select></label>
                        <button className="ops-button-primary" type="submit">Perbarui laporan</button>
                    </form>
                    {reportView !== 'history' && reportError && <div className="ops-inline-error" role="alert">{reportError}</div>}
                    {reportView === 'history' ? <section className="ops-report-table-section"><div className="ops-panel-head"><div><h3>Riwayat transaksi charging</h3><p>Transaksi tersimpan sesuai periode dan filter station/charger. Maksimal 25 transaksi per halaman.</p></div></div>
                        {reportTransactionsError && <div className="ops-inline-error" role="alert">{reportTransactionsError}</div>}
                        {reportTransactionsLoading ? <div className="ops-empty-state">Memuat riwayat transaksi…</div> : <><div className="ops-table-wrap"><table className="ops-table"><thead><tr><th>ID transaksi</th><th>Waktu</th><th>Driver</th><th>Station</th><th>Charger / Port</th><th>Status</th><th>Energi</th><th>Total</th></tr></thead><tbody>
                            {reportTransactions?.data?.length ? reportTransactions.data.map((transaction) => <tr key={transaction.id_payment}><td>{transaction.id_payment}</td><td>{formatDateTime(transaction.waktu)}</td><td>{transaction.nama_driver}</td><td>{transaction.station}</td><td>{transaction.charger} / {transaction.port}</td><td>{transaction.status_sesi} · {transaction.status_pembayaran}</td><td>{transaction.energi_kwh} kWh</td><td>{rupiah(transaction.total_bayar)}</td></tr>) : <tr><td colSpan="8" className="ops-table-empty">Tidak ada transaksi charging pada filter ini.</td></tr>}
                        </tbody></table></div><div className="ops-form-actions"><button type="button" className="ops-button-secondary" disabled={!reportTransactions || reportTransactions.current_page <= 1 || reportTransactionsLoading} onClick={() => fetchReportTransactions(reportTransactions.current_page - 1)}>Sebelumnya</button><span>Halaman {reportTransactions?.current_page ?? 1} dari {reportTransactions?.last_page ?? 1} · {reportTransactions?.total ?? 0} transaksi</span><button type="button" className="ops-button-secondary" disabled={!reportTransactions || reportTransactions.current_page >= reportTransactions.last_page || reportTransactionsLoading} onClick={() => fetchReportTransactions(reportTransactions.current_page + 1)}>Berikutnya</button></div></>}
                    </section> : reportLoading ? <div className="ops-empty-state">Memuat laporan…</div> : reportData && (reportView === 'summary' ? <>
                        <div className="ops-report-grid">
                            <article><span>Pendapatan charging</span><strong>{rupiah(reportData.summary.pendapatan)}</strong></article>
                            <article><span>Sesi selesai</span><strong>{reportData.summary.sesi_selesai}</strong></article>
                            <article><span>Sesi terhenti</span><strong>{reportData.summary.sesi_terhenti}</strong></article>
                            <article><span>Energi terjual</span><strong>{reportData.summary.energi_kwh} kWh</strong></article>
                        </div>
                        <div className="ops-report-table-section"><div className="ops-panel-head"><div><h3>Ringkasan per station</h3><p>Volume sesi dan energi pada periode terpilih</p></div></div>
                            <div className="ops-table-wrap"><table className="ops-table"><thead><tr><th>Station</th><th>Status</th><th>Jumlah charger</th><th>Jumlah port</th><th>Port tersedia</th><th>Sesi selesai</th><th>Energi</th><th>Pendapatan</th></tr></thead><tbody>
                                {reportData.stations.length ? reportData.stations.map((station) => <tr key={station.id_location}><td><strong>{station.nama_lokasi}</strong></td><td><span className={`ops-status-pill ops-status-${String(station.status).toLowerCase()}`}>{station.status}</span></td><td>{station.jumlah_charger}</td><td>{station.jumlah_port}</td><td>{station.port_tersedia}</td><td>{station.sesi_selesai}</td><td>{station.energi_kwh} kWh</td><td>{rupiah(station.pendapatan)}</td></tr>) : <tr><td colSpan="8" className="ops-table-empty">Tidak ada data pada filter ini.</td></tr>}
                            </tbody></table></div>
                        </div>
                    </> : <>
                        <div className="ops-report-grid">
                            <article><span>Total laporan</span><strong>{reportData.summary.malfunctions?.total ?? 0}</strong></article>
                            <article><span>Menunggu</span><strong>{reportData.summary.malfunctions?.pending ?? 0}</strong></article>
                            <article><span>Sedang ditangani</span><strong>{reportData.summary.malfunctions?.in_progress ?? 0}</strong></article>
                            <article><span>Selesai</span><strong>{reportData.summary.malfunctions?.resolved ?? 0}</strong></article>
                        </div>
                        <div className="ops-report-table-section"><div className="ops-panel-head"><div><h3>Laporan gangguan perangkat</h3><p>Riwayat error log charger pada periode terpilih</p></div></div>
                            <div className="ops-table-wrap"><table className="ops-table"><thead><tr><th>Waktu</th><th>Charger / Station</th><th>Jenis Gangguan</th><th>Pelapor</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
                                {reportData.malfunctions?.length ? reportData.malfunctions.map((log) => <tr key={log.id_log}><td>{formatDateTime(log.waktu_terjadi)}</td><td><strong>{log.kode_perangkat || '-'}</strong><small>{log.nama_lokasi || '-'}</small></td><td><strong>{log.jenis_error || 'Gangguan perangkat'}</strong><small>{log.deskripsi || 'Tidak ada deskripsi'}</small></td><td>{log.nama_pelapor || 'Sistem / Sensor'}</td><td><span className={`ops-status-pill ${log.status_tanganan === 'Selesai' ? 'ops-status-selesai' : log.status_tanganan === 'Sedang Ditangani' ? 'ops-status-ditangani' : 'ops-status-menunggu'}`}>{log.status_tanganan || 'Menunggu'}</span></td><td><button type="button" className="ops-button-secondary ops-compact-button" onClick={() => setMalfunctionDetail(log)}>Detail</button></td></tr>) : <tr><td colSpan="6" className="ops-table-empty">Tidak ada laporan gangguan pada filter ini.</td></tr>}
                            </tbody></table></div>
                        </div>
                    </>)}
                </section>
            )}

            {/* TAB 3: KELOLA OPERATOR & HAK AKSES (FR45, FR46, FR47) */}
            {activeTab === 'operators' && isAdmin && (
                <section className="ops-panel">
                    {/* Daftar Operator memakai tabel agar pola pengelolaan akun konsisten dengan Kelola Driver. */}
                    <section className="ops-operator-directory">
                        <div className="ops-panel-head ops-operator-directory-head">
                            <div><h2>Daftar Operator</h2><p>Cari akun berdasarkan nama, kontak, status, atau station tugas.</p></div>
                            <div className="ops-head-actions">
                                <span>{filteredOperators.length} dari {data.operators.length} Operator</span>
                                <button type="button" className="ops-button-primary" onClick={toggleOperatorForm} aria-expanded={operatorFormOpen}>
                                    <FaPlus aria-hidden="true" /> {operatorFormOpen ? 'Tutup formulir' : 'Tambah Operator'}
                                </button>
                            </div>
                        </div>
                        {operatorNotice && <div className={`ops-operator-notice ops-operator-notice--dismissible is-${operatorNotice.type}`} role={operatorNotice.type === 'error' ? 'alert' : 'status'}><span>{operatorNotice.message}</span><button type="button" className="ops-notice-close" aria-label="Tutup pemberitahuan akun Operator" onClick={() => setOperatorNotice(null)}><FaTimes aria-hidden="true" /></button></div>}
                        {operatorFormOpen && <form id="ops-create-operator-form" className="ops-form ops-operator-form" autoComplete="off" onSubmit={submitOperator}>
                            <div className="ops-form-title"><strong>Buat akun Operator</strong><span>Setelah akun dibuat, tetapkan petugas dari Detail Station → Petugas.</span></div>
                            <div className="ops-operator-fields">
                                <label>Nama lengkap<input placeholder="Nama Operator" value={operatorForm.nama_lengkap} onChange={(e) => setOperatorForm((p) => ({ ...p, nama_lengkap: e.target.value }))} required /></label>
                                <label>Email Operator<div className="ops-email-input"><input required type="text" inputMode="email" name="new-operator-email-admin" autoComplete="off" autoCapitalize="none" spellCheck={false} maxLength={64} pattern="[a-z0-9][a-z0-9._-]*" title="Gunakan huruf, angka, titik, garis bawah, atau tanda hubung." placeholder="nama.pengguna" value={operatorForm.email} onChange={(e) => setOperatorForm((p) => ({ ...p, email: e.target.value }))} /><span>{OPERATOR_EMAIL_DOMAIN}</span></div><small>Gunakan huruf, angka, titik, garis bawah, atau tanda hubung.</small></label>
                                <label>Password awal<input placeholder="Minimal 8 karakter, huruf dan angka" type="password" name="new-operator-password-admin" autoComplete="new-password" minLength="8" pattern="(?=.*[A-Za-z])(?=.*[0-9]).{8,}" title={OPERATOR_PASSWORD_MESSAGE} value={operatorForm.password} onChange={(e) => setOperatorForm((p) => ({ ...p, password: e.target.value }))} required /><small>{OPERATOR_PASSWORD_MESSAGE}</small></label>
                                <label>Nomor telepon<input type="tel" inputMode="numeric" pattern={PHONE_PATTERN} maxLength={PHONE_MAX_DIGITS} title={PHONE_VALIDATION_MESSAGE} placeholder="08xxxxxxxxxx" value={operatorForm.nomor_telepon} onChange={(e) => setOperatorForm((p) => ({ ...p, nomor_telepon: normalizeOperatorPhone(e.target.value) }))} required /><small>{PHONE_VALIDATION_MESSAGE}</small></label>
                            </div>
                            <div className="ops-form-actions">
                                <button type="button" className="ops-button-secondary" disabled={operatorSubmitting} onClick={() => setOperatorFormOpen(false)}>Batal</button>
                                <button type="submit" className="ops-button-primary" disabled={operatorSubmitting}>{operatorSubmitting ? 'Membuat akun...' : 'Buat akun Operator'}</button>
                            </div>
                        </form>}
                        <div className="ops-operator-directory-tools">
                            <label className="ops-operator-search"><span>Cari Operator</span><div><FaSearch aria-hidden="true" /><input type="search" name="operator-directory-search" autoComplete="off" value={operatorSearch} onChange={(event) => { setOperatorSearch(event.target.value); setOperatorPage(1); }} placeholder="Nama, email, atau nomor telepon" aria-label="Cari Operator" /></div></label>
                            <label>Status akun<select value={operatorStatusFilter} onChange={(event) => { setOperatorStatusFilter(event.target.value); setOperatorPage(1); }}><option value="all">Semua status</option><option value="Aktif">Aktif</option><option value="Nonaktif">Nonaktif</option></select></label>
                            <label>Station tugas<select value={operatorStationFilter} onChange={(event) => { setOperatorStationFilter(event.target.value); setOperatorPage(1); }}><option value="all">Semua station</option><option value="unassigned">Belum ditugaskan</option>{data.stations.map((station) => <option key={station.id_location} value={String(station.id_location)}>{station.kode_station} · {station.nama_lokasi}</option>)}</select></label>
                        </div>
                        <div className="ops-table-wrap">
                            <table className="ops-table">
                                <thead><tr>
                                    <SortableTableHeader label="Operator" sortKey="nama_lengkap" sortState={operatorSort} onSort={sortOperators} />
                                    <SortableTableHeader label="Kontak" sortKey="email" sortState={operatorSort} onSort={sortOperators} />
                                    <SortableTableHeader label="Station tugas" sortKey="station" sortState={operatorSort} onSort={sortOperators} />
                                    <SortableTableHeader label="Status" sortKey="status_akun" sortState={operatorSort} onSort={sortOperators} />
                                    <th>Aksi</th>
                                </tr></thead>
                                <tbody>
                                    {operatorPageRows.length > 0 ? operatorPageRows.map((operator) => (
                                        <Fragment key={operator.id_user}>
                                            <tr>
                                                <td><strong>{operator.nama_lengkap || 'Nama belum diisi'}</strong><small>{operator.id_user}</small></td>
                                                <td>{operator.email}<small>{operator.nomor_telepon || 'Nomor telepon belum tersedia'}</small></td>
                                                <td>{operator.nama_lokasi?.length ? operator.nama_lokasi.join(', ') : <span className="ops-status-pill ops-unassigned-pill">Belum ditugaskan</span>}</td>
                                                <td><span className={`ops-status-pill ops-status-${String(operator.status_akun).toLowerCase()}`}>{operator.status_akun}</span></td>
                                                <td><div className="ops-form-actions ops-operator-table-actions">
                                                    <button type="button" className="ops-button-secondary ops-compact-button" onClick={() => operatorEditingId === operator.id_user ? setOperatorEditingId(null) : openOperatorEdit(operator)}>{operatorEditingId === operator.id_user ? 'Tutup edit' : 'Edit profil'}</button>
                                                    <button type="button" className="ops-button-secondary ops-compact-button" disabled={!data.stations.length} onClick={() => openOperatorStationPicker(operator)}>Atur station</button>
                                                    <button type="button" className="ops-button-secondary ops-compact-button" onClick={() => toggleOperatorStatus(operator)}>{operator.status_akun === 'Aktif' ? 'Nonaktifkan' : 'Aktifkan'}</button>
                                                </div></td>
                                            </tr>
                                            {operatorEditingId === operator.id_user && <tr className="ops-operator-edit-row"><td colSpan="5"><form className="ops-form ops-operator-edit-form" autoComplete="off" onSubmit={(event) => submitOperatorEdit(event, operator)}>
                                                <label>Nama lengkap<input required maxLength={255} value={operatorEditForm.nama_lengkap} onChange={(event) => setOperatorEditForm((form) => ({ ...form, nama_lengkap: event.target.value }))} /></label>
                                                <label>Email Operator<div className="ops-email-input"><input required type="text" inputMode="email" name={`edit-operator-email-${operator.id_user}`} autoComplete="off" autoCapitalize="none" spellCheck={false} maxLength={64} pattern="[a-z0-9][a-z0-9._-]*" title="Gunakan huruf, angka, titik, garis bawah, atau tanda hubung." value={operatorEditForm.email} onChange={(event) => setOperatorEditForm((form) => ({ ...form, email: normalizeOperatorEmailLocalPart(event.target.value) }))} /><span>{OPERATOR_EMAIL_DOMAIN}</span></div><small>Perubahan email akan mengubah alamat untuk login.</small></label>
                                                <label>Nomor telepon<input required type="tel" inputMode="numeric" pattern={PHONE_PATTERN} maxLength={PHONE_MAX_DIGITS} title={PHONE_VALIDATION_MESSAGE} value={operatorEditForm.nomor_telepon} onChange={(event) => setOperatorEditForm((form) => ({ ...form, nomor_telepon: normalizeOperatorPhone(event.target.value) }))} /><small>{PHONE_VALIDATION_MESSAGE}</small></label>
                                                <label className="ops-operator-address-edit"><span className="ops-operator-field-label">Alamat <small>(opsional)</small></span><textarea rows="2" maxLength={255} value={operatorEditForm.alamat} onChange={(event) => setOperatorEditForm((form) => ({ ...form, alamat: event.target.value }))} placeholder="Alamat Operator atau kosongkan bila belum tersedia" /></label>
                                                <div className="ops-form-actions"><button type="submit" className="ops-button-primary" disabled={operatorEditSaving}>{operatorEditSaving ? 'Menyimpan…' : 'Simpan perubahan'}</button><button type="button" className="ops-button-secondary" disabled={operatorEditSaving} onClick={() => setOperatorEditingId(null)}>Batal</button></div>
                                            </form></td></tr>}
                                        </Fragment>
                                    )) : <tr><td colSpan="5" className="ops-table-empty">Operator tidak ditemukan. Ubah kata pencarian atau filter untuk melihat akun lain.</td></tr>}
                                </tbody>
                            </table>
                        </div>
                        <TablePagination page={visibleOperatorPage} total={sortedOperators.length} pageSize={ADMIN_TABLE_PAGE_SIZE} onPageChange={setOperatorPage} />
                    </section>
                </section>
            )}

            {/* TAB 3: KELOLA DRIVER (FR57) */}
            {activeTab === 'drivers' && isAdmin && (
                <section className="ops-panel">
                    <div className="ops-panel-head">
                        <div>
                            <h2>Kelola Driver</h2>
                            <p>Cari akun pengemudi, tinjau profil dan dompet, lalu atur status akunnya.</p>
                        </div>
                        <span>{driversData?.meta?.total ?? 0} Driver terdaftar</span>
                    </div>

                    <div className="ops-operator-directory-tools ops-driver-filters">
                        <label className="ops-operator-search"><span>Cari Driver</span><div><FaSearch aria-hidden="true" /><input type="search" name="driver-directory-search" autoComplete="off" value={driverFilters.search} onChange={(event) => setDriverFilters((filters) => ({ ...filters, search: event.target.value, page: 1 }))} placeholder="Nama, email, atau nomor telepon" aria-label="Cari Driver" /></div></label>
                        <label>Status akun<select value={driverFilters.status} onChange={(event) => setDriverFilters((filters) => ({ ...filters, status: event.target.value, page: 1 }))}><option value="all">Semua status</option><option value="Aktif">Aktif</option><option value="Nonaktif">Nonaktif</option></select></label>
                    </div>

                    {driversError && <p className="ops-inline-error">{driversError}</p>}

                    {driversLoading && !driversData ? (
                        <div className="ops-empty-state">Memuat daftar Driver...</div>
                    ) : (
                        <>
                            <div className="ops-table-wrap">
                                <table className="ops-table">
                                    <thead><tr>
                                        <SortableTableHeader label="Driver" sortKey="nama_lengkap" sortState={{ key: driverFilters.sort, direction: driverFilters.direction }} onSort={sortDrivers} />
                                        <SortableTableHeader label="Kontak" sortKey="email" sortState={{ key: driverFilters.sort, direction: driverFilters.direction }} onSort={sortDrivers} />
                                        <SortableTableHeader label="Terdaftar" sortKey="created_at" sortState={{ key: driverFilters.sort, direction: driverFilters.direction }} onSort={sortDrivers} />
                                        <SortableTableHeader label="Status" sortKey="status_akun" sortState={{ key: driverFilters.sort, direction: driverFilters.direction }} onSort={sortDrivers} />
                                        <th>Aksi</th>
                                    </tr></thead>
                                    <tbody>
                                        {(driversData?.data ?? []).length > 0 ? driversData.data.map((driver) => (
                                            <tr key={driver.id_user}>
                                                <td><strong>{driver.nama_lengkap || 'Nama belum diisi'}</strong><br /><small>{driver.id_user}</small></td>
                                                <td>{driver.email}<br /><small>{driver.nomor_telepon || 'Nomor telepon belum tersedia'}</small></td>
                                                <td>{formatDateTime(driver.created_at)}</td>
                                                <td><span className={`ops-status-pill ops-status-${String(driver.status_akun).toLowerCase()}`}>{driver.status_akun}</span></td>
                                                <td><div className="ops-form-actions"><button type="button" className="ops-button-secondary ops-compact-button" onClick={() => openDriverDetail(driver.id_user)}>Lihat detail</button><button type="button" className="ops-button-secondary ops-compact-button" onClick={() => requestDriverStatus(driver, driver.status_akun === 'Aktif' ? 'Nonaktif' : 'Aktif')}>{driver.status_akun === 'Aktif' ? 'Nonaktifkan' : 'Aktifkan'}</button></div></td>
                                            </tr>
                                        )) : <tr><td colSpan="5" className="ops-table-empty">Tidak ada Driver yang cocok dengan pencarian atau filter ini.</td></tr>}
                                    </tbody>
                                </table>
                            </div>

                            <TablePagination
                                page={driversData?.meta?.current_page ?? 1}
                                total={driversData?.meta?.total ?? 0}
                                pageSize={driversData?.meta?.per_page ?? ADMIN_TABLE_PAGE_SIZE}
                                disabled={driversLoading}
                                onPageChange={(page) => {
                                    setDriverFilters((filters) => ({ ...filters, page }));
                                    fetchDrivers({ page, sort: driverFilters.sort, direction: driverFilters.direction });
                                }}
                            />
                        </>
                    )}

                    {selectedDriverId && (
                        <section className="ops-driver-detail" aria-label="Detail Driver">
                            <div className="ops-panel-head">
                                <div>
                                    <span className="ops-eyebrow">DETAIL DRIVER</span>
                                    <h3>{driverDetail?.profile?.nama_lengkap || driverDetail?.email || 'Memuat Driver...'}</h3>
                                    <p>{driverDetail?.email || 'Menyiapkan data profil, dompet, kendaraan, dan riwayat transaksi.'}</p>
                                </div>
                                <button type="button" className="ops-button-secondary ops-compact-button" onClick={() => { setSelectedDriverId(null); setDriverDetail(null); setDriverDetailError(''); }}>Tutup</button>
                            </div>

                            {driverDetailLoading ? (
                                <div className="ops-empty-state">Memuat detail Driver...</div>
                            ) : driverDetailError ? (
                                <p className="ops-inline-error">{driverDetailError}</p>
                            ) : driverDetail && (
                                <>
                                    <div className="ops-driver-summary-grid">
                                        <article><span>Saldo dompet</span><strong>{rupiah(driverDetail.wallet?.saldo)}</strong><small>Hold {rupiah(driverDetail.wallet?.saldo_hold)} · Tersedia {rupiah(driverDetail.wallet?.saldo_tersedia)}</small></article>
                                        <article><span>Status akun</span><strong>{driverDetail.status_akun}</strong><small>Status dompet: {driverDetail.wallet?.status_dompet || 'Belum ada dompet'}</small></article>
                                        <article><span>Kendaraan</span><strong>{driverDetail.vehicles?.length ?? 0}</strong><small>{driverDetail.recent_sessions?.length ?? 0} sesi terakhir · {driverDetail.recent_topups?.length ?? 0} top up terakhir</small></article>
                                    </div>

                                    <div className="ops-driver-columns">
                                        <section>
                                            <h4>Profil & Kendaraan</h4>
                                            <dl className="ops-driver-facts">
                                                <div><dt>Email</dt><dd>{driverDetail.email}</dd></div>
                                                <div><dt>Nomor telepon</dt><dd>{driverDetail.profile?.nomor_telepon || '-'}</dd></div>
                                                <div><dt>Alamat</dt><dd>{driverDetail.profile?.alamat || '-'}</dd></div>
                                                <div><dt>Tanggal lahir</dt><dd>{driverDetail.profile?.tanggal_lahir || '-'}</dd></div>
                                            </dl>
                                            <div className="ops-driver-vehicles">
                                                {(driverDetail.vehicles ?? []).length > 0 ? driverDetail.vehicles.map((vehicle) => (
                                                    <article key={vehicle.id_vehicle}><strong>{vehicle.merek} {vehicle.model}</strong><span>{vehicle.nomor_polisi} · {vehicle.tipe_konektor}</span></article>
                                                )) : <div className="ops-empty-state">Driver belum menambahkan kendaraan.</div>}
                                            </div>
                                        </section>
                                        <section>
                                            <h4>Ringkasan Dompet</h4>
                                            <dl className="ops-driver-facts">
                                                <div><dt>Saldo</dt><dd>{rupiah(driverDetail.wallet?.saldo)}</dd></div>
                                                <div><dt>Dana ditahan</dt><dd>{rupiah(driverDetail.wallet?.saldo_hold)}</dd></div>
                                                <div><dt>Saldo tersedia</dt><dd>{rupiah(driverDetail.wallet?.saldo_tersedia)}</dd></div>
                                                <div><dt>Status dompet</dt><dd>{driverDetail.wallet?.status_dompet || '-'}</dd></div>
                                            </dl>
                                        </section>
                                    </div>

                                    <div className="ops-driver-history">
                                        <div className="ops-panel-head"><div><h4>Riwayat sesi terakhir</h4><p>Maksimal 10 sesi terbaru milik Driver.</p></div></div>
                                        <div className="ops-table-wrap"><table className="ops-table"><thead><tr><th>ID Sesi</th><th>Status</th><th>Energi</th><th>Total</th><th>Waktu mulai</th></tr></thead><tbody>
                                            {(driverDetail.recent_sessions ?? []).length > 0 ? driverDetail.recent_sessions.map((session) => <tr key={session.id_session}><td>#{session.id_session}</td><td><span className={`ops-status-pill ops-status-${String(session.status).toLowerCase()}`}>{session.status}</span></td><td>{session.energi_kwh} kWh</td><td>{rupiah(session.total)}</td><td>{formatDateTime(session.waktu_mulai)}</td></tr>) : <tr><td colSpan="5" className="ops-table-empty">Belum ada riwayat sesi charging.</td></tr>}
                                        </tbody></table></div>
                                    </div>

                                    <div className="ops-driver-history">
                                        <div className="ops-panel-head"><div><h4>Riwayat Top Up terakhir</h4><p>Maksimal 10 permintaan Top Up terbaru.</p></div></div>
                                        <div className="ops-table-wrap"><table className="ops-table"><thead><tr><th>Referensi</th><th>Metode</th><th>Nominal</th><th>Biaya</th><th>Total</th><th>Status</th><th>Waktu</th></tr></thead><tbody>
                                            {(driverDetail.recent_topups ?? []).length > 0 ? driverDetail.recent_topups.map((topup) => <tr key={topup.id_topup}><td><code>{topup.referensi}</code></td><td>{topup.nama_metode || '-'}</td><td>{rupiah(topup.nominal)}</td><td>{rupiah(topup.biaya_layanan)}</td><td>{rupiah(topup.total)}</td><td>{topup.status_topup}</td><td>{formatDateTime(topup.waktu_topup)}</td></tr>) : <tr><td colSpan="7" className="ops-table-empty">Belum ada riwayat Top Up.</td></tr>}
                                        </tbody></table></div>
                                    </div>

                                    <div className="ops-form-actions ops-driver-detail-actions">
                                        <button type="button" className="ops-button-primary" onClick={() => requestDriverStatus(driverDetail, driverDetail.status_akun === 'Aktif' ? 'Nonaktif' : 'Aktif')}>{driverDetail.status_akun === 'Aktif' ? 'Nonaktifkan Driver' : 'Aktifkan Driver'}</button>
                                    </div>
                                </>
                            )}
                        </section>
                    )}
                </section>
            )}

            {/* TAB 4: KELOLA METODE BAYAR (FR58) */}
            {activeTab === 'payment-methods' && isAdmin && (
                <section className="ops-panel">
                    <div className="ops-panel-head">
                        <div>
                            <h2>Kelola Metode Bayar</h2>
                            <p>Metode ini hanya dipakai untuk Top Up Dompet Digital, bukan pembayaran charging.</p>
                        </div>
                        <div className="ops-head-actions"><span>{paymentMethodsData?.meta?.total ?? 0} metode</span><button type="button" className="ops-button-primary" onClick={openPaymentCreate}><FaPlus aria-hidden="true" /> Tambah metode</button></div>
                    </div>

                    {paymentFormNotice && <div className={`ops-operator-notice ops-operator-notice--dismissible is-${paymentFormNotice.type}`} role={paymentFormNotice.type === 'error' ? 'alert' : 'status'}><span>{paymentFormNotice.message}</span><button type="button" className="ops-notice-close" aria-label="Tutup pemberitahuan metode pembayaran" onClick={() => setPaymentFormNotice(null)}><FaTimes aria-hidden="true" /></button></div>}

                    {paymentFormOpen && (
                        <form className="ops-form ops-operator-form ops-payment-form" onSubmit={submitPaymentMethod}>
                            <div className="ops-form-title"><strong>{paymentEditingId ? 'Ubah metode pembayaran' : 'Tambah metode pembayaran'}</strong><span>Perubahan biaya layanan hanya berlaku untuk Top Up baru; transaksi lama memakai snapshot biaya saat dibuat.</span></div>
                            <div className="ops-inline-fields">
                                <label>Nama metode<input value={paymentForm.nama_metode} onChange={(event) => setPaymentForm((form) => ({ ...form, nama_metode: event.target.value }))} maxLength={50} placeholder="Contoh: GoPay, DANA, VA BRI" required /></label>
                                <label>Tipe metode<select value={paymentForm.tipe_metode} onChange={(event) => setPaymentForm((form) => ({ ...form, tipe_metode: event.target.value }))}><option value="ewallet">E-Wallet</option><option value="va">Virtual Account</option></select></label>
                                <label>Biaya layanan (Rp)<input type="number" inputMode="numeric" min="0" max="100000" step="1" value={paymentForm.biaya_layanan} onChange={(event) => setPaymentForm((form) => ({ ...form, biaya_layanan: event.target.value }))} required /></label>
                                {paymentEditingId && <label>Alasan perubahan (opsional)<input value={paymentForm.alasan} onChange={(event) => setPaymentForm((form) => ({ ...form, alasan: event.target.value }))} minLength={5} maxLength={500} placeholder="Kosongkan jika tidak perlu" /></label>}
                            </div>
                            <div className="ops-form-actions"><button type="submit" className="ops-button-primary" disabled={paymentSaving}>{paymentSaving ? 'Menyimpan...' : paymentEditingId ? 'Simpan perubahan' : 'Tambah metode'}</button><button type="button" className="ops-button-secondary" disabled={paymentSaving} onClick={closePaymentForm}>Batal</button></div>
                        </form>
                    )}

                    {paymentError && <p className="ops-inline-error">{paymentError}</p>}

                    {paymentLoading && !paymentMethodsData ? (
                        <div className="ops-empty-state">Memuat metode pembayaran...</div>
                    ) : (
                        <div className="ops-table-wrap">
                            <table className="ops-table">
                                <thead><tr>
                                    <SortableTableHeader label="Metode" sortKey="nama_metode" sortState={paymentSort} onSort={sortPaymentMethods} />
                                    <SortableTableHeader label="Tipe" sortKey="tipe_metode" sortState={paymentSort} onSort={sortPaymentMethods} />
                                    <SortableTableHeader label="Biaya layanan" sortKey="biaya_layanan" sortState={paymentSort} onSort={sortPaymentMethods} />
                                    <SortableTableHeader label="Status" sortKey="status_metode" sortState={paymentSort} onSort={sortPaymentMethods} />
                                    <th>Aksi</th>
                                </tr></thead>
                                <tbody>
                                    {(paymentMethodsData?.data ?? []).length > 0 ? paymentMethodsData.data.map((method) => (
                                        <tr key={method.id_metode}>
                                            <td><strong>{method.nama_metode}</strong><br /><small>{method.id_metode}</small></td>
                                            <td>{paymentTypeLabel(method.tipe_metode)}</td>
                                            <td>{rupiah(method.biaya_layanan)}</td>
                                            <td><span className={`ops-status-pill ops-status-${String(method.status_metode).toLowerCase()}`}>{method.status_metode}</span></td>
                                            <td><div className="ops-form-actions"><button type="button" className="ops-button-secondary ops-compact-button" onClick={() => openPaymentEdit(method)}><FaEdit aria-hidden="true" /> Ubah</button><button type="button" className="ops-button-secondary ops-compact-button" onClick={() => requestPaymentStatus(method, method.status_metode === 'Aktif' ? 'Nonaktif' : 'Aktif')}>{method.status_metode === 'Aktif' ? 'Nonaktifkan' : 'Aktifkan'}</button></div></td>
                                        </tr>
                                    )) : <tr><td colSpan="5" className="ops-table-empty">Belum ada metode pembayaran. Tambahkan metode pertama untuk Top Up Driver.</td></tr>}
                                </tbody>
                            </table>
                        </div>
                    )}
                    <TablePagination
                        page={paymentMethodsData?.meta?.current_page ?? paymentPage}
                        total={paymentMethodsData?.meta?.total ?? 0}
                        pageSize={paymentMethodsData?.meta?.per_page ?? ADMIN_TABLE_PAGE_SIZE}
                        disabled={paymentLoading}
                        onPageChange={(page) => {
                            setPaymentPage(page);
                            fetchPaymentMethods({ page });
                        }}
                    />
                    <p className="ops-data-note">Metode nonaktif tidak muncul pada pilihan Top Up Driver. Transaksi pending yang sudah dibuat tetap dapat diselesaikan atau kedaluwarsa secara normal.</p>
                </section>
            )}

            {activeTab === 'config' && isAdmin && (
                <section className="ops-panel">
                    <div className="ops-panel-head">
                        <h2>Konfigurasi Sistem EVChargeHub</h2>
                        <span>Parameter operasional platform SPKLU</span>
                    </div>
                    {configLoading ? (
                        <p style={{ padding: '16px' }}>Memuat konfigurasi...</p>
                    ) : (
                        <form onSubmit={handleSaveConfig} style={{ marginTop: '12px' }}>
                            <div className="ops-config-grid">
                                <h3 className="ops-config-group-title">Pengaturan operasional</h3>
                                <div className="ops-config-item">
                                    <label>Radius Kedatangan Pengemudi (Meter)</label>
                                    <span>Jarak batas maksimum GPS pengemudi dari stasiun sebelum diizinkan memulai pengisian.</span>
                                    <input 
                                        type="number" 
                                        value={configData.arrival_radius_m} 
                                        onChange={(e) => setConfigData({ ...configData, arrival_radius_m: parseInt(e.target.value) || 1000 })}
                                        min="10"
                                        max="5000"
                                        required 
                                    />
                                </div>

                                <div className="ops-config-item">
                                    <label>Verifikasi Kedatangan Fisik (Arrival Check)</label>
                                    <span>Aktifkan jika driver wajib berada di titik lokasi stasiun sebelum kabel dapat dialiri daya.</span>
                                    <select 
                                        value={configData.require_arrival ? '1' : '0'} 
                                        onChange={(e) => setConfigData({ ...configData, require_arrival: e.target.value === '1' })}
                                    >
                                        <option value="1">Aktif (Wajib di Radius SPKLU)</option>
                                        <option value="0">Nonaktif (Mode Uji Coba Jarak Jauh)</option>
                                    </select>
                                </div>

                                <h3 className="ops-config-group-title">Parameter simulasi</h3>
                                <div className="ops-config-item">
                                    <label>Kapasitas Default Baterai Kendaraan (kWh)</label>
                                    <span>Kapasitas acuan jika data kendaraan belum memiliki nilai kapasitas baterai spesifik.</span>
                                    <input 
                                        type="number" 
                                        step="0.5"
                                        value={configData.default_battery_kwh} 
                                        onChange={(e) => setConfigData({ ...configData, default_battery_kwh: parseFloat(e.target.value) || 50 })}
                                        min="10"
                                        max="200"
                                        required 
                                    />
                                </div>

                                <div className="ops-config-item">
                                    <label>Kecepatan Simulasi Pengisian Daya</label>
                                    <span>Faktor pengali pengisian (60 = 1 menit nyata setara 1 jam charging; 1 = waktu nyata).</span>
                                    <input 
                                        type="number" 
                                        step="1"
                                        value={configData.simulation_speed} 
                                        onChange={(e) => setConfigData({ ...configData, simulation_speed: e.target.value })}
                                        required 
                                    />
                                    <small>Masukkan nilai 1 sampai 3600. Nilai di luar batas akan ditolak saat disimpan.</small>
                                </div>
                            </div>
                            <div style={{ marginTop: '16px', display: 'flex', justifyContent: 'flex-end' }}>
                                <button type="submit" className="ops-button-primary">
                                    Simpan Perubahan Konfigurasi
                                </button>
                            </div>
                        </form>
                    )}
                </section>
            )}

            {/* TAB 5: AUDIT OPERASIONAL (FR49) */}
            {activeTab === 'audit' && isAdmin && (
                <section className="ops-panel">
                    <div className="ops-panel-head">
                        <h2>Audit Operasional & Riwayat Aktivitas</h2>
                        <span>Pencatatan transaksi, perubahan tarif, dan status perangkat</span>
                    </div>

                    <div className="ops-audit-categories">
                        <button 
                            type="button"
                            className={`ops-primary ${auditSubCategory === 'transaksi' ? 'active' : ''}`}
                            onClick={() => setAuditSubCategory('transaksi')}
                        >
                            <FaBolt aria-hidden="true" /> Log Transaksi Pengisian ({auditLogs.transaksi?.length || 0})
                        </button>
                        <button 
                            type="button"
                            className={`ops-primary ${auditSubCategory === 'tarif' ? 'active' : ''}`}
                            onClick={() => setAuditSubCategory('tarif')}
                        >
                            <FaTags aria-hidden="true" /> Log Perubahan Tarif ({auditLogs.tarif?.length || 0})
                        </button>
                        <button 
                            type="button"
                            className={`ops-primary ${auditSubCategory === 'gangguan' ? 'active' : ''}`}
                            onClick={() => setAuditSubCategory('gangguan')}
                        >
                            <FaExclamationTriangle aria-hidden="true" /> Log Gangguan Perangkat ({auditLogs.gangguan?.length || 0})
                        </button>
                        <button
                            type="button"
                            className={`ops-primary ${auditSubCategory === 'perubahan' ? 'active' : ''}`}
                            onClick={() => setAuditSubCategory('perubahan')}
                        >
                            <FaShieldAlt aria-hidden="true" /> Perubahan oleh staf ({auditLogs.perubahan?.length || 0})
                        </button>
                    </div>

                    <form className="ops-report-filters ops-audit-filters" onSubmit={(event) => { event.preventDefault(); fetchAudit(); }}>
                        <label className="ops-audit-search">Cari aktivitas<input type="search" name="audit-log-search" autoComplete="off" value={auditSearch} onChange={(e) => setAuditSearch(e.target.value)} placeholder="Aktor, station, kategori, atau detail" /></label>
                        <label>Dari tanggal<input type="date" value={auditFilters.from} max={auditFilters.to || undefined} onChange={(event) => setAuditFilters((filters) => ({ ...filters, from: event.target.value }))} /></label>
                        <label>Sampai tanggal<input type="date" value={auditFilters.to} min={auditFilters.from || undefined} onChange={(event) => setAuditFilters((filters) => ({ ...filters, to: event.target.value }))} /></label>
                        <button type="submit" className="ops-button-primary" disabled={auditLoading}>{auditLoading ? 'Memuat…' : 'Terapkan filter'}</button>
                    </form>
                    <p className="ops-data-note">Kata kunci menyaring kategori yang dipilih. Periode diterapkan ke catatan di server.</p>
                    {auditError && <div className="ops-inline-error" role="alert">{auditError}</div>}

                    {auditLoading ? (
                        <p style={{ padding: '16px' }}>Memuat catatan audit...</p>
                    ) : (
                        <div className="ops-table-wrap">
                            <table className="ops-table">
                                <thead>
                                    <tr>
                                        <th>ID Audit</th>
                                        <th>Kategori</th>
                                        <th>Aktor / Pelapor</th>
                                        <th>Lokasi Stasiun</th>
                                        <th>Detail Aktivitas</th>
                                        <th>Status / Nilai</th>
                                        <th>Waktu Transaksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {filteredAuditEntries.length > 0 ? (
                                        filteredAuditEntries.map((item) => (
                                            <tr key={item.id}>
                                                <td><code>{item.id}</code></td>
                                                <td>{item.kategori}</td>
                                                <td><strong>{item.aktor}</strong></td>
                                                <td>{item.stasiun}</td>
                                                <td style={{ whiteSpace: 'pre-line' }}>{item.detail}</td>
                                                <td>
                                                    <span className={`ops-badge-status ops-badge-${(item.status || 'sukses').toLowerCase()}`}>
                                                        {item.status}
                                                    </span>
                                                </td>
                                                <td>{item.timestamp}</td>
                                            </tr>
                                        ))
                                    ) : (
                                        <tr>
                                            <td colSpan="7" style={{ textAlign: 'center', padding: '20px', color: '#888' }}>
                                                {auditSearch ? 'Tidak ada catatan yang cocok dengan pencarian.' : 'Belum ada catatan aktivitas pada kategori ini.'}
                                            </td>
                                        </tr>
                                    )}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
            )}
            </div>
            </div>
            {/* Dialog ini hanya memilih tujuan navigasi; penugasan disimpan pada tab Petugas station. */}
            {stationPickerOperator && (
                <div className="ops-modal-backdrop" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget) setStationPickerOperator(null); }}>
                    <section className="ops-reason-modal ops-station-picker-modal" role="dialog" aria-modal="true" aria-labelledby="ops-station-picker-title">
                        <button type="button" className="ops-modal-close" aria-label="Tutup pemilih station" onClick={() => setStationPickerOperator(null)}><FaTimes aria-hidden="true" /></button>
                        <span className="ops-eyebrow">PENUGASAN OPERATOR</span>
                        <h2 id="ops-station-picker-title">Pilih Station</h2>
                        <p>Pilih station untuk membuka tab Petugas. Perubahan penugasan dilakukan dan disimpan dari halaman station.</p>
                        <div className="ops-station-picker-operator"><span>Operator</span><strong>{stationPickerOperator.nama_lengkap || stationPickerOperator.email}</strong></div>
                        <label className="ops-station-picker-search">Cari station
                            <div><FaSearch aria-hidden="true" /><input type="search" value={stationPickerSearch} onChange={(event) => setStationPickerSearch(event.target.value)} placeholder="Kode atau nama station" aria-label="Cari station berdasarkan kode atau nama" /></div>
                        </label>
                        <div className="ops-station-picker-list" role="group" aria-label="Daftar station">
                            {filteredOperatorPickerStations.length ? filteredOperatorPickerStations.map((station) => {
                                const isAssigned = (stationPickerOperator.id_locations ?? []).map(Number).includes(Number(station.id_location));
                                const isSelected = String(stationPickerSelectedId) === String(station.id_location);
                                return <button key={station.id_location} type="button" className={`ops-station-picker-option${isSelected ? ' is-selected' : ''}`} aria-pressed={isSelected} onClick={() => setStationPickerSelectedId(String(station.id_location))}>
                                    <span className="ops-station-picker-option-copy"><strong>{station.kode_station || `Station ${station.id_location}`}</strong><span>{station.nama_lokasi}</span></span>
                                    <span className="ops-station-picker-option-status">
                                        <span className={`ops-status-pill ${isAssigned ? 'ops-status-aktif' : 'ops-unassigned-pill'}`}>{isAssigned ? 'Sudah ditugaskan' : 'Belum ditugaskan'}</span>
                                        <small>{readableStatus(station.status)}</small>
                                    </span>
                                </button>;
                            }) : <p className="ops-empty-state">Tidak ada station yang cocok dengan pencarian.</p>}
                        </div>
                        <div className="ops-form-actions"><button type="button" className="ops-button-secondary" onClick={() => setStationPickerOperator(null)}>Batal</button><button type="button" className="ops-button-primary" disabled={!stationPickerSelectedId} onClick={continueToOperatorStation}>Buka Petugas Station</button></div>
                    </section>
                </div>
            )}
            {driverStatusAction && (
                <div className="ops-modal-backdrop" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget) setDriverStatusAction(null); }}>
                    <form className="ops-reason-modal" role="dialog" aria-modal="true" aria-labelledby="ops-driver-status-title" onSubmit={submitDriverStatus}>
                        <button type="button" className="ops-modal-close" aria-label="Tutup" onClick={() => setDriverStatusAction(null)}><FaTimes aria-hidden="true" /></button>
                        <span className="ops-eyebrow">KONFIRMASI STATUS DRIVER</span>
                        <h2 id="ops-driver-status-title">{driverStatusAction.nextStatus === 'Nonaktif' ? 'Nonaktifkan' : 'Aktifkan'} Driver?</h2>
                        <p><strong>{driverStatusAction.driver.profile?.nama_lengkap || driverStatusAction.driver.nama_lengkap || driverStatusAction.driver.email}</strong> akan diubah menjadi <strong>{driverStatusAction.nextStatus}</strong>. {driverStatusAction.nextStatus === 'Nonaktif' ? 'Sesi charging yang sedang berjalan akan diselesaikan otomatis, dana hold disesuaikan, dan token akses Driver dicabut.' : 'Driver dapat kembali login dan memakai layanan setelah akun aktif.'}</p>
                        {driverStatusError && <div className="ops-operator-notice is-error" role="alert">{driverStatusError}</div>}
                        <label>Alasan perubahan (opsional)<textarea rows="3" minLength={5} maxLength={500} value={driverStatusReason} onChange={(event) => setDriverStatusReason(event.target.value)} placeholder="Kosongkan jika tidak perlu dicatat" /></label>
                        <div className="ops-form-actions"><button type="button" className="ops-button-secondary" disabled={driverStatusSaving} onClick={() => setDriverStatusAction(null)}>Batal</button><button type="submit" className="ops-button-primary" disabled={driverStatusSaving}>{driverStatusSaving ? 'Menyimpan...' : 'Konfirmasi status'}</button></div>
                    </form>
                </div>
            )}

            {paymentStatusAction && (
                <div className="ops-modal-backdrop" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget) setPaymentStatusAction(null); }}>
                    <form className="ops-reason-modal" role="dialog" aria-modal="true" aria-labelledby="ops-payment-status-title" onSubmit={submitPaymentStatus}>
                        <button type="button" className="ops-modal-close" aria-label="Tutup" onClick={() => setPaymentStatusAction(null)}><FaTimes aria-hidden="true" /></button>
                        <span className="ops-eyebrow">KONFIRMASI METODE BAYAR</span>
                        <h2 id="ops-payment-status-title">{paymentStatusAction.nextStatus === 'Nonaktif' ? 'Nonaktifkan' : 'Aktifkan'} metode?</h2>
                        <p>Metode <strong>{paymentStatusAction.method.nama_metode}</strong> akan diubah menjadi <strong>{paymentStatusAction.nextStatus}</strong>. {paymentStatusAction.nextStatus === 'Nonaktif' ? 'Metode tidak lagi muncul pada pilihan Top Up Driver, tetapi transaksi pending yang sudah ada tetap dapat diselesaikan atau kedaluwarsa.' : 'Metode akan kembali tersedia untuk pembuatan Top Up baru.'}</p>
                        {paymentStatusError && <div className="ops-operator-notice is-error" role="alert">{paymentStatusError}</div>}
                        <label>Alasan perubahan (opsional)<textarea rows="3" minLength={5} maxLength={500} value={paymentStatusReason} onChange={(event) => setPaymentStatusReason(event.target.value)} placeholder="Kosongkan jika tidak perlu dicatat" /></label>
                        <div className="ops-form-actions"><button type="button" className="ops-button-secondary" disabled={paymentStatusSaving} onClick={() => setPaymentStatusAction(null)}>Batal</button><button type="submit" className="ops-button-primary" disabled={paymentStatusSaving}>{paymentStatusSaving ? 'Menyimpan...' : 'Konfirmasi status'}</button></div>
                    </form>
                </div>
            )}

            {reasonAction && (
                <div className="ops-modal-backdrop" role="presentation" onMouseDown={(e) => { if (e.target === e.currentTarget) setReasonAction(null); }}>
                    <form className="ops-reason-modal" role="dialog" aria-modal="true" aria-labelledby="ops-reason-title" onSubmit={submitReasonAction}>
                        <button type="button" className="ops-modal-close" aria-label="Tutup" onClick={() => setReasonAction(null)}><FaTimes aria-hidden="true" /></button>
                        <span className="ops-eyebrow">KONFIRMASI PERUBAHAN</span>
                        <h2 id="ops-reason-title">Ubah status {reasonAction.kind === 'station' ? 'station' : reasonAction.kind}?</h2>
                        <p>Status akan diubah menjadi <strong>{readableStatus(reasonAction.value)}</strong>. Perubahan ini dicatat dalam audit. Perangkat yang sedang dipakai tidak dapat diubah sebelum sesi selesai.</p>
                        <label>Alasan perubahan<textarea minLength="5" required value={reasonText} onChange={(e) => setReasonText(e.target.value)} placeholder="Jelaskan alasan perubahan status" rows="3" /></label>
                        <div className="ops-form-actions"><button type="button" className="ops-button-secondary" onClick={() => setReasonAction(null)}>Batal</button><button type="submit" className="ops-button-primary">Simpan status</button></div>
                    </form>
                </div>
            )}

            {malfunctionDetail && <MalfunctionReportModal log={malfunctionDetail} onClose={() => setMalfunctionDetail(null)} />}
        </div>
    );
}
