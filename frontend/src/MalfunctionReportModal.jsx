import { useState } from 'react';
import { createPortal } from 'react-dom';
import {
    FaCheckCircle,
    FaChargingStation,
    FaClipboardCheck,
    FaPlay,
    FaPrint,
    FaShareAlt,
    FaTimes,
    FaWrench,
} from 'react-icons/fa';
import LoadingButton from './components/LoadingButton';
import { createMalfunctionPdf, malfunctionPdfName } from './utils/malfunctionPdf';
import './malfunctionReportModal.css';

/** Memformat waktu laporan ke tanggal dan jam bahasa Indonesia. */
function formatDate(value) {
    if (!value) return 'Tidak tersedia';
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return String(value);
    return new Intl.DateTimeFormat('id-ID', {
        dateStyle: 'long',
        timeStyle: 'short',
    }).format(date);
}

/** Menentukan warna badge sesuai status penanganan gangguan. */
function statusClass(status) {
    if (status === 'Selesai') return 'is-resolved';
    if (status === 'Sedang Ditangani') return 'is-progress';
    return 'is-pending';
}

/** Modal rincian satu laporan gangguan dengan aksi cetak dan bagikan PDF. */
export default function MalfunctionReportModal({ log, onClose, onSetHandling }) {
    const [message, setMessage] = useState('');
    const [messageTone, setMessageTone] = useState('success');
    const [reason, setReason] = useState('');

    /** Menampilkan pesan dengan nada sesuai hasil aksi: hijau untuk sukses, merah untuk gagal. */
    const showMessage = (text, tone = 'success') => { setMessageTone(tone); setMessage(text); };
    const [handlingAction, setHandlingAction] = useState(null);
    const [sharing, setSharing] = useState(false);
    const savingStatus = handlingAction !== null;

    if (!log) return null;

    const reportNumber = `LPG-${String(log.id_log ?? '-').padStart(6, '0')}`;
    const status = log.status_tanganan || 'Menunggu';

    const handlePrint = () => {
        setMessage('');
        window.print();
    };

    const updateHandling = async (nextStatus) => {
        if (!onSetHandling) return;
        if (reason.trim().length < 5) {
            showMessage('Alasan tindak lanjut minimal 5 karakter.', 'error');
            return;
        }
        setHandlingAction(nextStatus);
        setMessage('');
        try {
            await onSetHandling(nextStatus, reason.trim());
        } catch (error) {
            showMessage(error?.message || 'Status laporan tidak dapat diperbarui.', 'error');
        } finally {
            setHandlingAction(null);
        }
    };

    const handleShare = async () => {
        setSharing(true);
        setMessage('');
        try {
            const file = new File([createMalfunctionPdf(log)], malfunctionPdfName(log), {
                type: 'application/pdf',
            });

            if (navigator.share && navigator.canShare?.({ files: [file] })) {
                await navigator.share({
                    files: [file],
                    title: `Laporan Gangguan ${reportNumber}`,
                    text: `Laporan gangguan ${log.kode_perangkat || 'perangkat'} di ${log.nama_lokasi || 'station'}`,
                });
                showMessage('PDF laporan siap dibagikan.');
                return;
            }

            const downloadUrl = URL.createObjectURL(file);
            const downloadLink = document.createElement('a');
            downloadLink.href = downloadUrl;
            downloadLink.download = file.name;
            document.body.appendChild(downloadLink);
            downloadLink.click();
            downloadLink.remove();
            window.setTimeout(() => URL.revokeObjectURL(downloadUrl), 60000);
            showMessage('PDF diunduh karena fitur berbagi file tidak tersedia di browser ini.');
        } catch (error) {
            if (error?.name === 'AbortError') return;
            showMessage('PDF belum dapat dibagikan. Coba gunakan tombol Cetak / Simpan PDF.', 'error');
        } finally {
            setSharing(false);
        }
    };

    return createPortal((
        <div className="malfunction-modal-backdrop" role="presentation" onClick={onClose}>
            <section
                className="malfunction-modal-card"
                role="dialog"
                aria-modal="true"
                aria-labelledby="malfunction-modal-title"
                onClick={(event) => event.stopPropagation()}
            >
                <header className="malfunction-modal-head">
                    <div>
                        <p className="malfunction-modal-eyebrow">DETAIL LAPORAN GANGGUAN</p>
                        <h2 id="malfunction-modal-title">{reportNumber}</h2>
                        <p>{formatDate(log.waktu_terjadi)}</p>
                    </div>
                    <button type="button" className="malfunction-modal-close" aria-label="Tutup detail laporan" onClick={onClose}>
                        <FaTimes aria-hidden="true" />
                    </button>
                </header>

                <div className="malfunction-modal-body">
                    <div className="malfunction-modal-hero">
                        <span className={`malfunction-modal-status ${statusClass(status)}`}>{status}</span>
                        <span className="malfunction-modal-hero-title"><FaWrench aria-hidden="true" /> {log.jenis_error || 'Gangguan perangkat'}</span>
                    </div>

                    <dl className="malfunction-modal-grid">
                        <div><dt>Charger</dt><dd>{log.kode_perangkat || 'Tidak tersedia'}{log.merek_model ? ` (${log.merek_model})` : ''}</dd></div>
                        <div><dt>Station</dt><dd>{log.nama_lokasi || 'Tidak tersedia'}</dd></div>
                        <div><dt>Alamat station</dt><dd>{log.alamat || 'Tidak tersedia'}</dd></div>
                        <div><dt>Sesi terkait</dt><dd>{log.id_session ? `SES-${log.id_session}` : 'Tidak tersedia'}</dd></div>
                        <div><dt>Pelapor</dt><dd>{log.nama_pelapor || 'Sistem / Sensor'}{log.email_pelapor ? <small>{log.email_pelapor}</small> : null}</dd></div>
                        <div><dt>Waktu kejadian</dt><dd>{formatDate(log.waktu_terjadi)}</dd></div>
                        <div><dt>Dibuat</dt><dd>{formatDate(log.created_at)}</dd></div>
                        <div><dt>Terakhir diperbarui</dt><dd>{formatDate(log.updated_at)}</dd></div>
                    </dl>

                    <section className="malfunction-modal-description">
                        <h3><FaChargingStation aria-hidden="true" /> Deskripsi gangguan</h3>
                        <p>{log.deskripsi || 'Tidak ada deskripsi yang dicatat untuk laporan ini.'}</p>
                    </section>
                </div>

                {onSetHandling && status !== 'Selesai' && (
                    <section className="malfunction-modal-handling" aria-label="Tindak lanjut Operator">
                        <h3><FaClipboardCheck aria-hidden="true" /> Tindak lanjut Operator</h3>
                        <label className="malfunction-modal-field" htmlFor="malfunction-handling-reason">
                            <span>Alasan perubahan status</span>
                            <textarea
                                id="malfunction-handling-reason"
                                value={reason}
                                onChange={(event) => setReason(event.target.value)}
                                minLength={5}
                                maxLength={500}
                                rows={3}
                                placeholder="Contoh: Teknisi sudah dijadwalkan ke lokasi."
                            />
                            <small className={reason.trim().length > 0 && reason.trim().length < 5 ? 'is-invalid' : ''}>
                                {reason.trim().length}/500 karakter · minimal 5
                            </small>
                        </label>
                        <div className="malfunction-modal-handling-actions">
                            {status === 'Menunggu' && (
                                <LoadingButton
                                    type="button"
                                    className="malfunction-modal-button is-warning"
                                    loading={handlingAction === 'Sedang Ditangani'}
                                    loadingText="Memproses…"
                                    disabled={savingStatus || reason.trim().length < 5}
                                    onClick={() => updateHandling('Sedang Ditangani')}
                                >
                                    <FaPlay aria-hidden="true" /> Mulai penanganan
                                </LoadingButton>
                            )}
                            <LoadingButton
                                type="button"
                                className="malfunction-modal-button is-primary"
                                loading={handlingAction === 'Selesai'}
                                loadingText="Menyimpan…"
                                disabled={savingStatus || reason.trim().length < 5}
                                onClick={() => updateHandling('Selesai')}
                            >
                                <FaCheckCircle aria-hidden="true" /> Tandai selesai
                            </LoadingButton>
                        </div>
                    </section>
                )}

                <footer className="malfunction-modal-actions">
                    <button type="button" className="malfunction-modal-button is-secondary" onClick={onClose}>Tutup</button>
                    <button type="button" className="malfunction-modal-button is-primary" onClick={handlePrint}>
                        <FaPrint aria-hidden="true" /> Cetak / Simpan PDF
                    </button>
                    <LoadingButton
                        type="button"
                        className="malfunction-modal-button is-primary"
                        loading={sharing}
                        loadingText="Menyiapkan PDF…"
                        onClick={handleShare}
                    >
                        <FaShareAlt aria-hidden="true" /> Bagikan PDF
                    </LoadingButton>
                </footer>
                {message && <p className={`malfunction-modal-message${messageTone === 'error' ? ' is-error' : ''}`} role={messageTone === 'error' ? 'alert' : 'status'}>{message}</p>}
            </section>
        </div>
    ), document.body);
}
