import { useState } from 'react';
import { resetPin } from './api/wallet';
import LoadingButton from './components/LoadingButton';
import { isWeakPin } from './utils/pin';
import './PinResetPrompt.css';

const errorMessage = (error) => error?.response?.data?.message
  || Object.values(error?.response?.data?.errors || {})[0]?.[0]
  || 'PIN gagal diatur ulang. Periksa data lalu coba lagi.';

/** Form reset PIN yang dapat dibuka langsung dari konfirmasi transaksi. */
export default function PinResetPrompt({ idPrefix, onCancel, onSuccess }) {
  const [password, setPassword] = useState('');
  const [pin, setPin] = useState('');
  const [confirmation, setConfirmation] = useState('');
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(false);

  const submit = async (event) => {
    event.preventDefault();
    setError('');
    if (!password) return setError('Password akun wajib diisi.');
    if (!/^\d{6}$/.test(pin)) return setError('PIN baru harus terdiri dari 6 digit angka.');
    if (isWeakPin(pin)) return setError('PIN tidak boleh seluruhnya sama atau berupa urutan naik/turun.');
    if (pin !== confirmation) return setError('Konfirmasi PIN baru tidak sama.');

    setLoading(true);
    try {
      await resetPin(password, pin, confirmation);
      onSuccess?.();
    } catch (requestError) {
      setError(errorMessage(requestError));
    } finally {
      setLoading(false);
    }
  };

  return (
    <form className="pin-reset-prompt" onSubmit={submit} noValidate>
      <h3 className="pin-reset-title">Atur ulang PIN</h3>
      <p className="pin-reset-description">Verifikasi dengan password akun, lalu buat PIN baru.</p>
      <label className="pin-reset-label" htmlFor={`${idPrefix}-password`}>Password akun</label>
      <input
        id={`${idPrefix}-password`}
        className="pin-reset-input"
        type="password"
        autoComplete="current-password"
        value={password}
        onChange={(event) => setPassword(event.target.value)}
        autoFocus
        disabled={loading}
      />
      <label className="pin-reset-label" htmlFor={`${idPrefix}-new`}>PIN baru</label>
      <input
        id={`${idPrefix}-new`}
        className="pin-reset-input"
        type="password"
        inputMode="numeric"
        autoComplete="new-password"
        maxLength={6}
        value={pin}
        onChange={(event) => setPin(event.target.value.replace(/\D/g, '').slice(0, 6))}
        disabled={loading}
      />
      <label className="pin-reset-label" htmlFor={`${idPrefix}-confirmation`}>Ulangi PIN baru</label>
      <input
        id={`${idPrefix}-confirmation`}
        className="pin-reset-input"
        type="password"
        inputMode="numeric"
        autoComplete="new-password"
        maxLength={6}
        value={confirmation}
        onChange={(event) => setConfirmation(event.target.value.replace(/\D/g, '').slice(0, 6))}
        disabled={loading}
      />
      {error && <p className="pin-reset-error" role="alert">{error}</p>}
      <div className="pin-reset-actions">
        <button type="button" className="pin-reset-cancel" onClick={onCancel} disabled={loading}>Kembali</button>
        <LoadingButton type="submit" className="pin-reset-submit" loading={loading} loadingText="Menyimpan…">
          Atur ulang PIN
        </LoadingButton>
      </div>
    </form>
  );
}
