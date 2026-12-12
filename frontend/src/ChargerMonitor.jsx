import { useCallback, useEffect, useMemo, useState } from 'react';
import { FaBolt, FaChargingStation, FaCog, FaEdit, FaExclamationTriangle, FaFileAlt, FaFilter, FaPlus, FaPlug, FaSearch, FaSignOutAlt, FaStop, FaSyncAlt, FaTachometerAlt, FaTimes, FaTrash, FaWrench, FaPlay } from 'react-icons/fa';
import api from './api/client';
import OperatorStationPicker from './OperatorStationPicker';
import OperatorSettingsModal from './OperatorSettingsModal';
import NotificationsBell from './NotificationsBell';
import LoadingButton from './components/LoadingButton';
import './chargerMonitor.css';
import logoECH from './assets/Gemini_Generated_Image_8581rg8581rg8581.jfif.jpeg';
import { createCharger, updateCharger } from './api/operations';
import { isNoStationAssignmentError, operatorErrorDetail, operatorErrorTitle } from './utils/operatorError';

const EMPTY_FORM = { kode_perangkat: '', merek_model: '', kap_tot_kw: 60, status_mesin: 'Active', alasan: '' };
const labelStatus = { Active: 'Aktif', Maintenance: 'Perawatan', Offline: 'Gangguan' };

/** Memformat nominal tarif agar mudah dipindai pada daftar jadwal. */
function rupiah(value) {
    return `Rp ${Number(value || 0).toLocaleString('id-ID')}`;
}

/** Memformat masa berlaku tarif sesuai zona waktu perangkat operator. */
function tanggalWaktu(value) {
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) {
        return '—';
    }

    return new Intl.DateTimeFormat('id-ID', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(date);
}

export default function ChargerMonitor({ user, onLogout, onNavigateToOpsDash, onNavigateToOpsReport, onNavigateToDetail }) {
    const [chargers, setChargers] = useState([]);
    const [alerts, setAlerts] = useState([]);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const [errorUnassigned, setErrorUnassigned] = useState(false);
    const [lastUpdated, setLastUpdated] = useState(null);
    const [statusFilter, setStatusFilter] = useState('ALL');
    const [query, setQuery] = useState('');
    const [refreshInterval, setRefreshInterval] = useState(30);
    const [modal, setModal] = useState(null);
    const [form, setForm] = useState(EMPTY_FORM);
    const [editingId, setEditingId] = useState(null);
    const [pendingAction, setPendingAction] = useState(null);
    const [actionReason, setActionReason] = useState('');
    const [submitting, setSubmitting] = useState(false);
    const [notice, setNotice] = useState('');
    const [noticeTone, setNoticeTone] = useState('success');
    const [noticeDuration, setNoticeDuration] = useState(4000);
    const [tarif, setTarif] = useState(null);
    const [tarifSchedules, setTarifSchedules] = useState([]);
    const [editingTarifId, setEditingTarifId] = useState(null);
    const [tarifForm, setTarifForm] = useState({ harga_per_kwh: '', biaya_minimum: '', biaya_parkir_flat: '', mode: 'immediate', effective_at: '' });
    const nowForTariffInput = new Date();
    nowForTariffInput.setMinutes(nowForTariffInput.getMinutes() - nowForTariffInput.getTimezoneOffset());
    const minimumTariffScheduleTime = nowForTariffInput.toISOString().slice(0, 16);
    const name = user?.profile?.nama_lengkap || user?.name || user?.email || '';

    /** Menampilkan toast dengan nada sesuai hasil aksi: hijau untuk sukses, merah untuk gagal. */
    const showNotice = (message, tone = 'success', duration = 4000) => { setNoticeTone(tone); setNoticeDuration(duration); setNotice(message); };

    const load = useCallback(async (silent = false) => {
        if (!silent) setLoading(true);
        setError('');
        setErrorUnassigned(false);
        try {
            const [chargerResponse, dashboardResponse, tarifResponse] = await Promise.all([
                api.get('/operator/chargers'),
                api.get('/operator/dashboard'),
                api.get('/operator/tarif'),
            ]);
            setChargers(chargerResponse.data.data || []);
            setAlerts(dashboardResponse.data.data?.criticalAlerts || []);
            setTarif(tarifResponse.data.data?.active || null);
            setTarifSchedules(tarifResponse.data.data?.scheduled || []);
            setLastUpdated(new Date());
        } catch (err) {
            setError(err.response?.data?.message || 'Daftar charger belum dapat dimuat. Periksa koneksi lalu coba lagi.');
            setErrorUnassigned(isNoStationAssignmentError(err));
        } finally { if (!silent) setLoading(false); }
    }, []);
    useEffect(() => { const timer = window.setTimeout(() => load(), 0); return () => window.clearTimeout(timer); }, [load]);
    useEffect(() => { const timer = window.setInterval(() => load(true), refreshInterval * 1000); return () => window.clearInterval(timer); }, [load, refreshInterval]);
    useEffect(() => { if (!notice) return undefined; const timer = window.setTimeout(() => setNotice(''), noticeDuration); return () => window.clearTimeout(timer); }, [notice, noticeDuration]);

    const filteredChargers = useMemo(() => chargers.filter(charger => {
        const byStatus = statusFilter === 'ALL' || charger.status_mesin === statusFilter;
        const text = `${charger.kode_perangkat || ''} ${charger.merek_model || ''}`.toLowerCase();
        return byStatus && text.includes(query.trim().toLowerCase());
    }), [chargers, statusFilter, query]);
    const counts = useMemo(() => chargers.reduce((acc, item) => ({ ...acc, [item.status_mesin]: (acc[item.status_mesin] || 0) + 1 }), {}), [chargers]);

    /** Form ini hanya mengubah identitas teknis; status dikelola lewat aksi operasional. */
    const openForm = (charger = null) => {
        setEditingId(charger?.id_charger || null);
        setForm(charger ? { kode_perangkat: charger.kode_perangkat || '', merek_model: charger.merek_model || '', kap_tot_kw: charger.kap_tot_kw || 60, status_mesin: charger.status_mesin || 'Active', alasan: '' } : EMPTY_FORM);
        setModal('form');
    };
    const saveForm = async event => {
        event.preventDefault(); setSubmitting(true);
        try {
            const payload = { ...form, alasan: form.alasan.trim() };
            if (editingId) await updateCharger(editingId, payload);
            else await createCharger(localStorage.getItem('ev_active_station_id'), payload);
            showNotice(editingId ? 'Data charger berhasil diperbarui.' : 'Charger baru berhasil ditambahkan.');
            setModal(null); await load(true);
        } catch (err) {
            // Form ditutup agar pesan gagal (mis. kode_perangkat sudah dipakai) terlihat sebagai toast.
            showNotice(err.response?.data?.message || 'Data charger tidak dapat disimpan.', 'error');
            setModal(null);
            setEditingId(null);
        } finally { setSubmitting(false); }
    };
    const runAction = async () => {
        if (!pendingAction) return; setSubmitting(true);
        try {
            const url = pendingAction.type === 'delete'
                ? `/operator/delchargers/${pendingAction.id}`
                : pendingAction.type === 'maintenance'
                    ? `/operator/charger/${pendingAction.id}/maintenance`
                    : `/operator/charger/${pendingAction.id}/${pendingAction.type}`;
            const payload = pendingAction.reasonRequired ? { alasan: actionReason.trim() } : {};
            const response = pendingAction.type === 'delete' ? await api.delete(url) : await api.post(url, payload);
            showNotice(response.data.message || 'Perintah berhasil dikirim.'); setPendingAction(null); setActionReason(''); await load(true);
        } catch (err) {
            // Dialog ditutup agar pesan gagal penghapusan terlihat sebagai toast merah.
            showNotice(err.response?.data?.message || 'Perintah tidak dapat dijalankan.', 'error');
            setPendingAction(null);
            setActionReason('');
        } finally { setSubmitting(false); }
    };
    /** Meminta alasan sebelum tindakan yang menghentikan atau merawat unit. */
    const requestAction = (type, charger) => {
        setActionReason('');
        setPendingAction({ type, id: charger.id_charger, target: charger.kode_perangkat, reasonRequired: type !== 'delete', label: type === 'delete' ? 'Hapus unit charger' : type === 'stop' ? 'Nonaktifkan charger' : type === 'start' ? 'Aktifkan charger' : 'Kelola maintenance' });
    };
    /** Tarif selalu dikelola per station aktif, bukan per unit charger. */
    /** Mengisi formulir tarif dengan nilai aktif dan mode perubahan langsung. */
    const openTarif = () => { setEditingTarifId(null); setTarifForm({ harga_per_kwh: tarif?.harga_per_kwh || '', biaya_minimum: tarif?.biaya_minimum || '', biaya_parkir_flat: tarif?.biaya_parkir_flat || '', mode: 'immediate', effective_at: '' }); setModal('tarif'); };
    /** Menyimpan tarif langsung atau jadwal tarif dan menyegarkan data station. */
    const saveTarif = async event => { event.preventDefault(); setSubmitting(true); try { const payload = { harga_per_kwh: Number(tarifForm.harga_per_kwh), biaya_minimum: Number(tarifForm.biaya_minimum), biaya_parkir_flat: Number(tarifForm.biaya_parkir_flat), mode: tarifForm.mode, ...(tarifForm.mode === 'scheduled' ? { effective_at: tarifForm.effective_at } : {}) }; const response = editingTarifId ? await api.put(`/operator/tarif/${editingTarifId}`, { ...payload, mode: undefined }) : await api.post('/operator/tarif', payload); showNotice(response.data.message); setModal(null); setEditingTarifId(null); await load(true); } catch (err) { showNotice(err.response?.data?.message || 'Tarif tidak dapat disimpan.', 'error'); setModal(null); setEditingTarifId(null); } finally { setSubmitting(false); } };
    /** Memuat jadwal terpilih agar Operator dapat mengubah nilai atau waktunya. */
    const editTariffSchedule = tariff => { const date = new Date(tariff.periode_mulai); date.setMinutes(date.getMinutes() - date.getTimezoneOffset()); setEditingTarifId(tariff.id_tarif); setTarifForm({ harga_per_kwh: String(tariff.harga_per_kwh), biaya_minimum: String(tariff.biaya_minimum), biaya_parkir_flat: String(tariff.biaya_parkir_flat), mode: 'scheduled', effective_at: date.toISOString().slice(0, 16) }); setModal('tarif'); };
    /** Membatalkan jadwal tarif yang belum berlaku. */
    const cancelTariffSchedule = async id => { setSubmitting(true); try { const response = await api.delete(`/operator/tarif/${id}`); setModal(null); setEditingTarifId(null); await load(true); showNotice(response.data.message || 'Jadwal tarif berhasil dibatalkan.', 'success', 8000); } catch (err) { showNotice(err.response?.data?.message || 'Jadwal tarif tidak dapat dibatalkan.', 'error'); } finally { setSubmitting(false); } };

    return <div className="cm-layout-container">
        <header className="cm-header"><div className="cm-header-left"><img className="cm-logo" src={logoECH} alt="EV Charge Hub" /><div><p className="cm-eyebrow">PANEL OPERATOR</p><h2>Kelola charger{ name ? `, ${name.split(' ')[0]}` : ''}</h2></div></div><div className="cm-header-right"><OperatorStationPicker onStationChange={() => load()} /><NotificationsBell toastOnNew /><button className="cm-icon-btn" aria-label="Pengaturan" onClick={() => setModal('settings')}><FaCog /></button></div></header>
        <div className="cm-body-wrapper"><aside className="cm-sidebar" aria-label="Navigasi Operator"><nav><button className="cm-menu-item" onClick={onNavigateToOpsDash}><FaTachometerAlt /><span>Dashboard</span></button><button className="cm-menu-item active" aria-current="page"><FaChargingStation /><span>Kelola charger</span></button><button className="cm-menu-item" onClick={onNavigateToOpsReport}><FaFileAlt /><span>Laporan transaksi</span></button><div className="cm-sidebar-exit"><button className="cm-logout-btn" onClick={onLogout}><FaSignOutAlt /><span>Keluar</span></button></div></nav></aside>
            <main className="cm-main-content"><div className="cm-container">
                <section className="cm-page-head"><div><p className="cm-eyebrow">INVENTARIS PERANGKAT</p><h1>Kelola charger</h1><p>Kelola status, kapasitas, dan konfigurasi setiap unit di stasiun Anda.</p></div><div className="cm-head-actions"><span>Disinkronkan {lastUpdated ? new Intl.DateTimeFormat('id-ID', { hour: '2-digit', minute: '2-digit' }).format(lastUpdated) : '—'}</span><button className="cm-refresh-btn" onClick={() => load()} disabled={loading}><FaSyncAlt className={loading ? 'fa-spin' : ''} />Segarkan</button><button className="cm-refresh-btn" onClick={openTarif}>Kelola tarif</button><button className="cm-add-btn" onClick={() => openForm()}><FaPlus />Tambah Charger</button></div></section>
                {error && <div className="cm-inline-state"><FaExclamationTriangle /><div><strong>{operatorErrorTitle(errorUnassigned)}</strong><p>{operatorErrorDetail(errorUnassigned, error)}</p></div><LoadingButton type="button" loading={loading} loadingText="Memuat…" onClick={() => load()}>Coba lagi</LoadingButton></div>}
                {notice && <div className={`cm-toast${noticeTone === 'error' ? ' cm-toast-error' : ''}`} role={noticeTone === 'error' ? 'alert' : 'status'}>{notice}</div>}
                {alerts.length > 0 && <section className="cm-attention"><div><FaWrench /><span><strong>{alerts.length} gangguan perangkat perlu ditinjau</strong><small>Pastikan unit terkait sebelum mengubah statusnya.</small></span></div><button onClick={onNavigateToOpsReport}>Buka laporan gangguan</button></section>}
                <section className="cm-summary" aria-label="Ringkasan status unit"><button className={statusFilter === 'ALL' ? 'active' : ''} onClick={() => setStatusFilter('ALL')}><span>Semua unit</span><strong>{chargers.length}</strong></button><button className={statusFilter === 'Active' ? 'active ready' : 'ready'} onClick={() => setStatusFilter('Active')}><span>Aktif</span><strong>{counts.Active || 0}</strong></button><button className={statusFilter === 'Maintenance' ? 'active warning' : 'warning'} onClick={() => setStatusFilter('Maintenance')}><span>Perawatan</span><strong>{counts.Maintenance || 0}</strong></button><button className={statusFilter === 'Offline' ? 'active danger' : 'danger'} onClick={() => setStatusFilter('Offline')}><span>Gangguan</span><strong>{counts.Offline || 0}</strong></button></section>
                <section className="cm-toolbar"><label className="cm-search"><FaSearch /><input name="charger-directory-search" autoComplete="off" value={query} onChange={event => setQuery(event.target.value)} placeholder="Cari kode atau model charger" aria-label="Cari charger" /></label><label className="cm-filter"><FaFilter /><select value={statusFilter} onChange={event => setStatusFilter(event.target.value)}><option value="ALL">Semua status</option><option value="Active">Aktif</option><option value="Maintenance">Perawatan</option><option value="Offline">Gangguan</option></select></label><span>{filteredChargers.length} unit ditampilkan</span></section>
                <section className="cm-grid">{loading && !lastUpdated ? <div className="cm-empty-state" aria-busy="true"><span className="ev-spinner" aria-hidden="true" />Memuat daftar charger…</div> : filteredChargers.length ? filteredChargers.map(charger => { const status = charger.status_mesin || 'Offline'; return <article key={charger.id_charger} className={`cm-charger-card ${status.toLowerCase()}`}><header><div><span className={`cm-status-badge ${status.toLowerCase()}`}>{labelStatus[status] || status}</span><h2>{charger.kode_perangkat}</h2><p>{charger.merek_model || 'Model belum diisi'}</p></div><div className="cm-card-menu"><button aria-label={`Ubah ${charger.kode_perangkat}`} onClick={() => openForm(charger)}><FaEdit /></button><button className="delete" aria-label={`Hapus ${charger.kode_perangkat}`} onClick={() => requestAction('delete', charger)}><FaTrash /></button></div></header><div className="cm-card-specs"><span><FaBolt /><small>Kapasitas</small><strong>{charger.kap_tot_kw} kW</strong></span><span><FaPlug /><small>Port terdaftar</small><strong>{charger.total_ports ?? 0} port</strong></span></div><footer><button className="cm-detail-btn" onClick={() => onNavigateToDetail?.(charger)}><FaPlug />Lihat detail</button>{status === 'Active' ? <button className="cm-danger-btn" onClick={() => requestAction('stop', charger)}><FaStop />Nonaktifkan</button> : <button className="cm-primary-btn" onClick={() => requestAction('start', charger)}><FaPlay />Aktifkan</button>} <button className="cm-icon-action" aria-label={`Kelola maintenance ${charger.kode_perangkat}`} onClick={() => requestAction('maintenance', charger)}><FaWrench /></button></footer></article>; }) : <div className="cm-empty-state"><FaChargingStation /><strong>Tidak ada unit yang cocok</strong><p>Ubah pencarian atau filter status untuk melihat unit lain.</p></div>}</section>
            </div></main></div>
        <nav className="cm-mobile-nav" aria-label="Navigasi Operator"><button onClick={onNavigateToOpsDash}><FaTachometerAlt /><span>Dashboard</span></button><button className="active" aria-current="page"><FaChargingStation /><span>Charger</span></button><button onClick={onNavigateToOpsReport}><FaFileAlt /><span>Laporan</span></button></nav>
        {modal === 'form' && <div className="cm-modal-backdrop" onClick={() => setModal(null)}><section className="cm-modal-card" role="dialog" aria-modal="true" onClick={e => e.stopPropagation()}><header className="cm-modal-head"><div><p className="cm-eyebrow">INFORMASI TEKNIS</p><h2>{editingId ? 'Ubah informasi charger' : 'Tambah charger'}</h2></div><button aria-label="Tutup" onClick={() => setModal(null)}><FaTimes /></button></header><form className="cm-form" onSubmit={saveForm}><p className="cm-tarif-note">Alasan wajib dicatat untuk penambahan atau perubahan spesifikasi. Status operasional diubah melalui aksi pada kartu.</p><label>Kode perangkat<input maxLength="12" value={form.kode_perangkat} onChange={e => setForm({ ...form, kode_perangkat: e.target.value })} placeholder="Contoh: CHG-001" required /></label><label>Merek dan model<input value={form.merek_model} onChange={e => setForm({ ...form, merek_model: e.target.value })} placeholder="Contoh: ABB Terra 184" required /></label><label>Kapasitas total (kW)<input type="number" min="1" value={form.kap_tot_kw} onChange={e => setForm({ ...form, kap_tot_kw: Number(e.target.value) })} placeholder="Contoh: 180" required /></label><label>Alasan<input value={form.alasan} onChange={e => setForm({ ...form, alasan: e.target.value })} minLength={5} maxLength={500} required placeholder="Alasan pencatatan atau perubahan data" /></label><footer><button type="button" className="cm-cancel-btn" onClick={() => setModal(null)}>Batal</button><LoadingButton className="cm-primary-btn" type="submit" loading={submitting} loadingText="Menyimpan…" disabled={form.alasan.trim().length < 5}>Simpan informasi</LoadingButton></footer></form></section></div>}
        {modal === 'tarif' && <div className="cm-modal-backdrop" onClick={() => !submitting && setModal(null)}>
            <section className="cm-modal-card" role="dialog" aria-modal="true" onClick={e => e.stopPropagation()}>
                <header className="cm-modal-head">
                    <div><p className="cm-eyebrow">TARIF STATION AKTIF</p><h2>{editingTarifId ? 'Ubah jadwal tarif' : 'Kelola tarif'}</h2></div>
                    <button aria-label="Tutup" onClick={() => setModal(null)}><FaTimes /></button>
                </header>
                {tarif ? <section className="cm-active-tarif" aria-label="Ringkasan tarif aktif">
                    <div className="cm-active-tarif-head"><h3>Tarif yang sedang berlaku</h3><span>Aktif</span></div>
                    <dl className="cm-active-tarif-grid">
                        <div><dt>Harga per kWh</dt><dd>{rupiah(tarif.harga_per_kwh)}</dd></div>
                        <div><dt>Biaya minimum</dt><dd>{rupiah(tarif.biaya_minimum)}</dd></div>
                        <div><dt>Biaya parkir flat per sesi</dt><dd>{rupiah(tarif.biaya_parkir_flat)}</dd></div>
                    </dl>
                    <p>Berlaku {tanggalWaktu(tarif.periode_mulai)} sampai {tanggalWaktu(tarif.periode_berakhir)}</p>
                </section> : <div className="cm-active-tarif-empty" role="status">
                    {error ? 'Tarif aktif belum dapat dimuat. Segarkan data lalu coba lagi.' : lastUpdated ? 'Belum ada tarif aktif untuk station ini.' : 'Memuat tarif aktif…'}
                </div>}
                <form className="cm-form" onSubmit={saveTarif}>
                    <p className="cm-tarif-note">Tarif baru berlaku untuk sesi yang dimulai setelah waktu berlakunya. Sesi aktif tetap memakai tarif saat dimulai.</p>
                    <label>Harga per kWh (Rp) <span>(minimal Rp1.000)</span><input type="number" min="1000" value={tarifForm.harga_per_kwh} onChange={e => setTarifForm({ ...tarifForm, harga_per_kwh: e.target.value })} required /></label>
                    <label>Biaya minimum (opsional, default Rp0)<input type="number" min="0" value={tarifForm.biaya_minimum} onChange={e => setTarifForm({ ...tarifForm, biaya_minimum: e.target.value })} /></label>
                    <label>Biaya parkir flat per sesi (Rp)<input type="number" min="0" value={tarifForm.biaya_parkir_flat} onChange={e => setTarifForm({ ...tarifForm, biaya_parkir_flat: e.target.value })} required /></label>
                    {!editingTarifId && <label>Waktu berlaku<select value={tarifForm.mode} onChange={e => setTarifForm({ ...tarifForm, mode: e.target.value })}><option value="immediate">Langsung</option><option value="scheduled">Terjadwal</option></select></label>}
                    {tarifForm.mode === 'scheduled' && <label>Mulai berlaku<input type="datetime-local" min={minimumTariffScheduleTime} value={tarifForm.effective_at} onChange={e => setTarifForm({ ...tarifForm, effective_at: e.target.value })} required /><small>Jadwal harus ditetapkan setelah waktu sekarang.</small></label>}
                    <footer><button type="button" className="cm-cancel-btn" onClick={() => { setModal(null); setEditingTarifId(null); }}>Batal</button><LoadingButton className="cm-primary-btn" type="submit" loading={submitting} loadingText="Menyimpan…">{editingTarifId ? 'Simpan jadwal' : 'Simpan tarif'}</LoadingButton></footer>
                </form>
                {tarifSchedules.length > 0 && <div className="cm-scheduled-tariffs">
                    <h3>Jadwal berikutnya</h3>
                    {tarifSchedules.map(item => <article key={item.id_tarif}>
                        <span>{tanggalWaktu(item.periode_mulai)} · {rupiah(item.harga_per_kwh)}/kWh · parkir flat {rupiah(item.biaya_parkir_flat)}</span>
                        <div><button type="button" onClick={() => editTariffSchedule(item)}>Ubah</button><LoadingButton type="button" loading={submitting} loadingText="Membatalkan…" onClick={() => cancelTariffSchedule(item.id_tarif)}>Batalkan</LoadingButton></div>
                    </article>)}
                </div>}
            </section>
        </div>}
        {modal === 'settings' && <OperatorSettingsModal user={user} onClose={() => setModal(null)} onLogout={onLogout} refreshInterval={refreshInterval} onRefreshIntervalChange={setRefreshInterval} onStationChange={() => load()} />}
        {pendingAction && <div className="cm-modal-backdrop"><section className="cm-confirm-card" role="alertdialog" aria-modal="true"><span><FaExclamationTriangle /></span><h2>{pendingAction.label}?</h2><p>Anda akan menjalankan tindakan pada <strong>{pendingAction.target}</strong>. Pastikan perangkat yang dipilih sudah benar.</p>{pendingAction.reasonRequired && <label className="cm-reason-field">Alasan tindakan<textarea value={actionReason} onChange={event => setActionReason(event.target.value)} minLength={5} maxLength={500} required placeholder="Jelaskan alasan unit perlu dihentikan atau dirawat" /></label>}<footer><button className="cm-cancel-btn" disabled={submitting} onClick={() => setPendingAction(null)}>Batal</button><LoadingButton className="cm-danger-btn" type="button" loading={submitting} loadingText="Memproses…" disabled={pendingAction.reasonRequired && actionReason.trim().length < 5} onClick={runAction}>Ya, lanjutkan</LoadingButton></footer></section></div>}
    </div>;
}
