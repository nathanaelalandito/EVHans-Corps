import { useState, useEffect } from 'react';
import './registrasi.css';
import { login } from './api/auth';
import LoadingButton from './components/LoadingButton';
import { loginEmailError } from './utils/loginEmail';

export default function Login({ onBackToWelcome, onLoginSuccess }) {
    const [formData, setFormData] = useState({ email: '', password: '' });
    const [errors, setErrors] = useState({});
    const [loading, setLoading] = useState(false);
    const [serverMessage, setServerMessage] = useState('');
    const [lockoutSeconds, setLockoutSeconds] = useState(0);

    useEffect(() => {
        if (!serverMessage) return undefined;
        const timer = window.setTimeout(() => setServerMessage(''), 5000);
        return () => window.clearTimeout(timer);
    }, [serverMessage]);

    useEffect(() => {
        if (Object.keys(errors).length === 0) return undefined;
        const timer = window.setTimeout(() => setErrors({}), 5000);
        return () => window.clearTimeout(timer);
    }, [errors]);

    /** Hitung mundur waktu tunggu saat terkena rate limit (lockout). */
    useEffect(() => {
        if (lockoutSeconds <= 0) return;
        const timer = window.setInterval(() => {
            setLockoutSeconds((prev) => (prev > 1 ? prev - 1 : 0));
        }, 1000);
        return () => window.clearInterval(timer);
    }, [lockoutSeconds]);

    const handleChange = (e) => {
        setFormData({ ...formData, [e.target.name]: e.target.value });
        if (e.target.name === 'email' && errors.email) {
            setErrors((previous) => {
                const remaining = { ...previous };
                delete remaining.email;
                return remaining;
            });
        }
    };

    const handleEmailBlur = () => {
        const emailError = loginEmailError(formData.email);
        if (emailError) setErrors((previous) => ({ ...previous, email: [emailError] }));
    };

    const handleSubmit = async (e) => {
        e.preventDefault();
        setErrors({});
        setServerMessage('');
        const emailError = loginEmailError(formData.email);
        if (emailError) {
            setErrors({ email: [emailError] });
            return;
        }
        setLoading(true);

        try {
            const user = await login(formData.email, formData.password);
            onLoginSuccess(user);
        } catch (error) {
            console.error("DETAIL ERROR ASLI:", error);

            if (error.response && error.response.status === 422) {
                setErrors(error.response.data.errors);
            } else if (error.response && error.response.status === 401) {
                setErrors({ password: [error.response.data?.message || 'Email atau password salah.'] });
            } else if (error.response && error.response.status === 429) {
                // Rate limit: tampilkan pesan Indonesia + hitung mundur dari header Retry-After.
                const retryAfter = error.response?.headers?.['retry-after'];
                const seconds = retryAfter ? Math.max(0, Number(retryAfter)) : 30;
                setLockoutSeconds(seconds);
                setServerMessage('');
            } else {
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
                <h2>Masuk Akun</h2>
                <p className="subtitle">Masuk untuk mengakses dompet & sesi charging kamu</p>

                {lockoutSeconds > 0 ? (
                    <div className="alert alert-error">
                        Login Terkunci, Tunggu 30 Detik Untuk Dapat Login. Coba lagi dalam{' '}
                        <strong>{lockoutSeconds} detik</strong>.
                    </div>
                ) : serverMessage && <div className="alert alert-error">{serverMessage}</div>}

                <form onSubmit={handleSubmit}>
                    <div className="form-group">
                        <label>Email</label>
                        <input
                            type="email"
                            name="email"
                            autoComplete="email"
                            value={formData.email}
                            onChange={handleChange}
                            onBlur={handleEmailBlur}
                            required
                            placeholder="nama@email.com"
                            disabled={lockoutSeconds > 0}
                            aria-invalid={Boolean(errors.email)}
                            aria-describedby={errors.email ? 'login-email-error' : undefined}
                        />
                        {errors.email && <span id="login-email-error" className="error-text">{errors.email[0]}</span>}
                    </div>

                    <div className="form-group">
                        <label>Password</label>
                        <input
                            type="password"
                            name="password"
                            autoComplete="current-password"
                            value={formData.password}
                            onChange={handleChange}
                            required
                            placeholder="Password akun kamu"
                            disabled={lockoutSeconds > 0}
                            aria-invalid={Boolean(errors.password)}
                            aria-describedby={errors.password ? 'login-password-error' : undefined}
                        />
                        {errors.password && <span id="login-password-error" className="error-text">{errors.password[0]}</span>}
                    </div>

                    <LoadingButton
                        type="submit"
                        loading={loading}
                        loadingText="Memproses..."
                        className="btn-submit"
                        disabled={lockoutSeconds > 0}
                    >
                        Masuk
                    </LoadingButton>
                </form>
            </div>
        </div>
    );
}
