import { FiLoader } from 'react-icons/fi';

/**
 * Tombol aksi async dengan indikator spinner, label proses, dan status nonaktif.
 * Dipakai di seluruh aplikasi agar setiap aksi yang menunggu server selalu
 * memberi umpan balik visual dan tidak bisa diklik dua kali.
 */
export default function LoadingButton({
    loading = false,
    loadingText,
    className = '',
    disabled = false,
    children,
    ...props
}) {
    return (
        <button
            className={`ev-loading-button${className ? ` ${className}` : ''}`}
            disabled={disabled || loading}
            aria-busy={loading}
            {...props}
        >
            {loading && <FiLoader className="ev-spinner" aria-hidden="true" />}
            {loading ? loadingText ?? children : children}
        </button>
    );
}
