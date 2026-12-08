import { useEffect, useState } from 'react';
import { FaBuilding, FaTimes, FaUser } from 'react-icons/fa';
import api from './api/client';
import LoadingButton from './components/LoadingButton';
import { updateStoredUser } from './api/auth';
import OperatorStationPicker from './OperatorStationPicker';
import { PHONE_MAX_DIGITS, PHONE_PATTERN, PHONE_VALIDATION_MESSAGE, normalizePhone } from './utils/phone';
import './operatorSettingsModal.css';

/**
 * Satu sumber pengaturan Operator.
 * Menyatukan profil, station aktif, preferensi operasional, dan aksi keluar
 * supaya ikon gear memiliki perilaku yang sama di setiap modul.
 */
export default function OperatorSettingsModal({ user, onClose, refreshInterval, onRefreshIntervalChange, onStationChange }) {
    const [profile, setProfile] = useState(null);
    const [form, setForm] = useState({ nama_lengkap: '', email: '', nomor_telepon: '', alamat: '' });
    const [loadingProfile, setLoadingProfile] = useState(true);
    const [saving, setSaving] = useState(false);
    const [notice, setNotice] = useState('');
    const [noticeTone, setNoticeTone] = useState('success');
    const assignment = profile?.assignment;
    const operatorStatus = profile?.user?.status_akun === 'Aktif'
        ? (assignment?.id_location ? 'Bertugas' : 'Belum ditugaskan')
        : (profile?.user?.status_akun || 'Tidak diketahui');
    const isPhoneChanged = normalizePhone(form.nomor_telepon) !== normalizePhone(profile?.profile?.nomor_telepon || '');

    /** Menampilkan pesan dengan nada sesuai hasil aksi: hijau untuk sukses, merah untuk gagal. */
    const showNotice = (message, tone = 'success') => { setNoticeTone(tone); setNotice(message); };

    useEffect(() => {
        let mounted = true;
        api.get('/operator/profile').then(({ data }) => {
            if (!mounted) return;
            const result = data.data || null;
            setProfile(result);
            setForm({
                nama_lengkap: result?.profile?.nama_lengkap || result?.user?.name || '',
                email: result?.user?.email || '',
                nomor_telepon: result?.profile?.nomor_telepon || '',
                alamat: result?.profile?.alamat || '',
            });
        }).catch(() => {
            if (mounted) showNotice('Data profil akun gagal dimuat. Tutup lalu buka kembali pengaturan untuk mencoba lagi.', 'error');
        }).finally(() => {
            if (mounted) setLoadingProfile(false);
        });
        return () => { mounted = false; };
    }, [user]);
    /** Menyimpan profil operator yang boleh diubah sendiri oleh operator. */
    const saveProfile = async event => {
        event.preventDefault(); setSaving(true); setNotice('');
        try {
            const { data } = await api.put('/operator/profile', form);
            const nextProfile = { ...(profile?.profile || {}), nama_lengkap: form.nama_lengkap, nomor_telepon: form.nomor_telepon, alamat: form.alamat };
            const nextUser = { ...(profile?.user || user || {}), email: form.email, profile: nextProfile };
            setProfile(previous => ({ ...(previous || {}), user: nextUser, profile: nextProfile }));
            updateStoredUser(nextUser);
            showNotice(data.message);
        } catch (error) { showNotice(error.response?.data?.message || 'Informasi akun tidak dapat disimpan.', 'error'); }
        finally { setSaving(false); }
    };

    return <div className="os-modal-backdrop" onClick={onClose}>
        <section className="os-modal" role="dialog" aria-modal="true" aria-label="Pengaturan" onClick={event => event.stopPropagation()}>
            <header><div><p>PENGATURAN</p><h2>Pengaturan</h2></div><button aria-label="Tutup pengaturan" onClick={onClose}><FaTimes /></button></header>
            <form className="os-section os-account-form" onSubmit={saveProfile}>
                <h3><FaUser />Akun operator</h3>
                {loadingProfile ? (
                    <p className="os-loading" role="status" aria-live="polite">Memuat data profil akun operator...</p>
                ) : (
                    <>
                        <label>Nama lengkap<input value={form.nama_lengkap} maxLength={255} autoComplete="name" onChange={event => setForm({ ...form, nama_lengkap: event.target.value })} required /></label>
                        <label>Nomor telepon<input type="tel" inputMode="numeric" pattern={PHONE_PATTERN} autoComplete="tel" value={form.nomor_telepon} maxLength={PHONE_MAX_DIGITS} title={PHONE_VALIDATION_MESSAGE} onChange={event => setForm({ ...form, nomor_telepon: normalizePhone(event.target.value) })} required /></label>
                        {isPhoneChanged && <small>{PHONE_VALIDATION_MESSAGE}</small>}
                        <label>Alamat<input value={form.alamat} maxLength={1000} onChange={event => setForm({ ...form, alamat: event.target.value })} placeholder="Alamat domisili operator" /></label>
                        <label>Email akun<input type="email" autoComplete="email" value={form.email} maxLength={255} onChange={event => setForm({ ...form, email: event.target.value })} required /></label>
                        <label>Status bertugas<input value={operatorStatus} readOnly /></label>
                        <LoadingButton type="submit" className="os-save" loading={saving} loadingText="Menyimpan…">Simpan perubahan</LoadingButton>
                    </>
                )}
                {!loadingProfile && notice && <span className={`os-notice${noticeTone === 'error' ? ' os-notice-error' : ''}`} role={noticeTone === 'error' ? 'alert' : 'status'}>{notice}</span>}
            </form>
            <div className="os-section"><h3><FaBuilding />Lokasi kerja</h3><OperatorStationPicker onStationChange={onStationChange} /><span>{assignment?.alamat || 'Lokasi kerja belum ditetapkan oleh admin.'}</span></div>
            <div className="os-section os-preference"><div><h3>Pembaruan otomatis</h3><span>Sinkronisasi data untuk halaman yang sedang dibuka.</span></div><select value={refreshInterval} onChange={event => onRefreshIntervalChange(Number(event.target.value))}><option value={15}>15 detik</option><option value={30}>30 detik</option><option value={60}>1 menit</option></select></div>
        </section>
    </div>;
}
