import { useState } from 'react';
import './registrasi.css';
import { login } from './api/auth';
import LoadingButton from './components/LoadingButton';

export default function Login({ onBackToWelcome, onLoginSuccess }) {
    const [formData, setFormData] = useState({ email: '', password: '' });
    const [errors, setErrors] = useState({});
    const [loading, setLoading] = useState(false);
    const [serverMessage, setServerMessage] = useState('');

    const handleChange = (e) => {
        setFormData({ ...formData, [e.target.name]: e.target.value });
    };

    const handleSubmit = async (e) => {
        e.preventDefault();
        setLoading(true);
        setErrors({});
        setServerMessage('');

        try {
            const user = await login(formData.email, formData.password);
            onLoginSuccess(user);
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
                <h2>Masuk Akun</h2>
                <p className="subtitle">Masuk untuk mengakses dompet & sesi charging kamu</p>

                {serverMessage && <div className="alert alert-error">{serverMessage}</div>}

                <form onSubmit={handleSubmit}>
                    <div className="form-group">
                        <label>Email</label>
                        <input
                            type="email"
                            name="email"
                            autoComplete="email"
                            value={formData.email}
                            onChange={handleChange}
                            required
                            placeholder="nama@email.com"
                        />
                        {errors.email && <span className="error-text">{errors.email[0]}</span>}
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
                        />
                        {errors.password && <span className="error-text">{errors.password[0]}</span>}
                    </div>

                    <LoadingButton
                        type="submit"
                        loading={loading}
                        loadingText="Memproses..."
                        className="btn-submit"
                    >
                        Masuk
                    </LoadingButton>
                </form>
            </div>
        </div>
    );
}
