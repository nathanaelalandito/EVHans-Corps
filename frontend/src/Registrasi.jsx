import { useState } from 'react';
import './registrasi.css';
import { register } from './api/auth';
import LoadingButton from './components/LoadingButton';
import { PHONE_MAX_DIGITS, PHONE_PATTERN, PHONE_VALIDATION_MESSAGE, normalizePhone } from './utils/phone';

/** Form pembuatan akun pengemudi dan data kendaraan awal. */
export default function Registrasi({ onBackToWelcome, onRegistrationComplete }) {
    const [formData, setFormData] = useState({
        name: '',
        email: '',
        password: '',
        nomor_telepon: '',
        alamat: '',
        tanggal_lahir: '',
    });

    const [errors, setErrors] = useState({});
    const [loading, setLoading] = useState(false);
    const [serverMessage, setServerMessage] = useState('');

    /** Memperbarui nilai field registrasi berdasarkan input pengguna. */
    const handleChange = (e) => {
        setFormData({
            ...formData,
            [e.target.name]: e.target.value,
        });
    };

    /** Memvalidasi form lalu mengirim permintaan registrasi ke backend. */
    const handleSubmit = async (e) => {
        e.preventDefault();
        setLoading(true);
        setErrors({});
        setServerMessage('');

        try {
            await register(formData);
            onRegistrationComplete();
        } catch (error) {
            console.error("DETAIL ERROR ASLI:", error); // Cek ini di F12 -> Console
        
            if (error.response && error.response.status === 422) {
                setErrors(error.response.data.errors);
            } else {
                // Tampilkan pesan error asli dari Laravel jika ada
                const pesanAsli = error.response?.data?.message || error.message;
                setServerMessage(`Error: ${pesanAsli}`);
            }
        } finally {
            setLoading(false);
        }
    };

    return (
        <div className="register-container">
            <div className="register-card">
                <button type="button" onClick={onBackToWelcome} className="btn-back">
                    ← Kembali ke Beranda
                </button>
                <h2>Buat Akun Baru</h2>
                <p className="subtitle">Masukkan data diri kamu dengan lengkap</p>

                {serverMessage && (
                    <div className={`alert ${serverMessage.includes('berhasil') ? 'alert-success' : 'alert-error'}`}>
                        {serverMessage}
                    </div>
                )}

                <form onSubmit={handleSubmit}>
                    <div className="form-group">
                        <label>Nama Panjang</label>
                        <input
                            type="text"
                            name="name"
                            value={formData.name}
                            onChange={handleChange}
                            required
                            placeholder="Nama Lengkap Kamu"
                            aria-invalid={Boolean(errors.name)}
                            aria-describedby={errors.name ? 'register-name-error' : undefined}
                        />
                        {errors.name && <span id="register-name-error" className="error-text">{errors.name[0]}</span>}
                    </div>

                    <div className="form-group">
                        <label>Email</label>
                        <input
                            type="email"
                            name="email"
                            value={formData.email}
                            onChange={handleChange}
                            required
                            autoComplete="email"
                            placeholder="nama@email.com"
                            aria-invalid={Boolean(errors.email)}
                            aria-describedby={errors.email ? 'register-email-error' : undefined}
                        />
                        {errors.email && <span id="register-email-error" className="error-text">{errors.email[0]}</span>}
                    </div>

                    <div className="form-group">
                        <label>Password</label>
                        <input
                            type="password"
                            name="password"
                            autoComplete="new-password"
                            value={formData.password}
                            onChange={handleChange}
                            required
                            placeholder="Minimal 6 karakter"
                            aria-invalid={Boolean(errors.password)}
                            aria-describedby={errors.password ? 'register-password-error' : undefined}
                        />
                        {errors.password && <span id="register-password-error" className="error-text">{errors.password[0]}</span>}
                    </div>

                    <div className="form-group">
                        <label>Nomor Telepon</label>
                        <input
                            type="tel"
                            inputMode="numeric"
                            autoComplete="tel"
                            name="nomor_telepon"
                            value={formData.nomor_telepon}
                            onChange={(e) => setFormData({ ...formData, nomor_telepon: normalizePhone(e.target.value) })}
                            maxLength={PHONE_MAX_DIGITS}
                            pattern={PHONE_PATTERN}
                            title={PHONE_VALIDATION_MESSAGE}
                            required
                            placeholder="08123456789"
                            aria-invalid={Boolean(errors.nomor_telepon)}
                            aria-describedby={errors.nomor_telepon ? 'register-phone-error' : undefined}
                        />
                        <small>{PHONE_VALIDATION_MESSAGE}</small>
                        {errors.nomor_telepon && <span id="register-phone-error" className="error-text">{errors.nomor_telepon[0]}</span>}
                    </div>

                    <div className="form-group">
                        <label>Alamat</label>
                        <textarea
                            name="alamat"
                            value={formData.alamat}
                            onChange={handleChange}
                            required
                            rows="2"
                            placeholder="Alamat domisili saat ini"
                            aria-invalid={Boolean(errors.alamat)}
                            aria-describedby={errors.alamat ? 'register-alamat-error' : undefined}
                        />
                        {errors.alamat && <span id="register-alamat-error" className="error-text">{errors.alamat[0]}</span>}
                    </div>

                    <div className="form-group">
                        <label>Tanggal Lahir</label>
                        <input
                            type="date"
                            name="tanggal_lahir"
                            value={formData.tanggal_lahir}
                            onChange={handleChange}
                            required
                            aria-invalid={Boolean(errors.tanggal_lahir)}
                            aria-describedby={errors.tanggal_lahir ? 'register-tanggal-lahir-error' : undefined}
                        />
                        {errors.tanggal_lahir && <span id="register-tanggal-lahir-error" className="error-text">{errors.tanggal_lahir[0]}</span>}
                    </div>

                    <LoadingButton
                        type="submit"
                        loading={loading}
                        loadingText="Memproses..."
                        className="btn-submit"
                    >
                        Daftar Sekarang
                    </LoadingButton>
                </form>

                {onRegistrationComplete && (
                    <p className="subtitle" style={{ marginTop: '1rem' }}>
                        Sudah punya akun?{' '}
                        <button type="button" onClick={onRegistrationComplete} className="btn-back" style={{ display: 'inline' }}>
                            Masuk di sini
                        </button>
                    </p>
                )}
            </div>
        </div>
    );
}
