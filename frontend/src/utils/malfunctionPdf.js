import {
  createPdfBlob,
  PDF_COLORS,
  PDF_PAGE_HEIGHT,
  PDF_PAGE_WIDTH,
  pdfLine,
  pdfRect,
  pdfText,
  wrapPdfText,
} from './pdfLayout';

const MARGIN = 46;
const CONTENT_WIDTH = PDF_PAGE_WIDTH - MARGIN * 2;
const CONTENT_BOTTOM = PDF_PAGE_HEIGHT - 72;

function formatDate(value) {
  if (!value) return 'Tidak tersedia';
  const parsed = new Date(value);
  return Number.isNaN(parsed.getTime())
    ? String(value)
    : parsed.toLocaleString('id-ID', { dateStyle: 'long', timeStyle: 'short' });
}

function drawPageHeader(commands, reportNumber, status, continuation) {
  commands.push(pdfRect(0, 0, PDF_PAGE_WIDTH, 116, PDF_COLORS.green));
  commands.push(pdfRect(0, 113, PDF_PAGE_WIDTH, 3, PDF_COLORS.lime));
  commands.push(pdfText(MARGIN, 17, 'EVCHARGE HUB', 10, PDF_COLORS.lime, true));
  commands.push(pdfText(MARGIN, 40, continuation ? 'LAPORAN GANGGUAN (LANJUTAN)' : 'LAPORAN GANGGUAN PERANGKAT', 17, PDF_COLORS.white, true));
  commands.push(pdfText(MARGIN, 77, `NOMOR LAPORAN  ${reportNumber}`, 10, PDF_COLORS.white, true));
  const statusColor = status === 'Selesai' ? PDF_COLORS.lime : [1, 0.84, 0.55];
  commands.push(pdfRect(PDF_PAGE_WIDTH - 156, 25, 110, 28, null, statusColor));
  commands.push(pdfText(PDF_PAGE_WIDTH - 145, 33, status.toUpperCase(), 8, statusColor, true));
}

/** Membuat PDF laporan gangguan dengan informasi terkelompok dan deskripsi berpaginasi. */
export function createMalfunctionPdf(log) {
  const reportNumber = `LPG-${String(log?.id_log ?? '-').padStart(6, '0')}`;
  const status = log?.status_tanganan || 'Menunggu';
  const pages = [];
  let commands = [];
  let top = 132;

  const startPage = (continuation = false) => {
    commands = [];
    drawPageHeader(commands, reportNumber, status, continuation);
    pages.push(commands);
    top = 132;
  };

  const section = (title) => {
    if (top > CONTENT_BOTTOM - 38) startPage(true);
    commands.push(pdfText(MARGIN, top, title.toUpperCase(), 8, PDF_COLORS.green, true));
    top += 18;
    commands.push(pdfLine(MARGIN, top, PDF_PAGE_WIDTH - MARGIN, top, PDF_COLORS.line, 0.8));
    top += 9;
  };

  const row = (label, value) => {
    const lines = wrapPdfText(value, 58);
    const height = Math.max(25, lines.length * 12 + 11);
    if (top + height > CONTENT_BOTTOM) {
      startPage(true);
      section('Detail laporan (lanjutan)');
    }
    commands.push(pdfText(MARGIN + 2, top + 5, label, 8, PDF_COLORS.muted));
    lines.forEach((line, index) => commands.push(pdfText(187, top + 5 + index * 12, line, 8.5, PDF_COLORS.ink, index === 0)));
    top += height;
    commands.push(pdfLine(MARGIN, top, PDF_PAGE_WIDTH - MARGIN, top, [0.91, 0.93, 0.90], 0.45));
  };

  startPage();
  commands.push(pdfRect(MARGIN, top, CONTENT_WIDTH, 55, PDF_COLORS.greenSoft, PDF_COLORS.line));
  commands.push(pdfText(MARGIN + 13, top + 9, 'JENIS GANGGUAN', 7, PDF_COLORS.muted, true));
  wrapPdfText(log?.jenis_error || 'Gangguan perangkat', 65).slice(0, 2)
    .forEach((line, index) => commands.push(pdfText(MARGIN + 13, top + 24 + index * 12, line, 10, PDF_COLORS.ink, true)));
  top += 70;

  section('Informasi kejadian');
  row('Waktu kejadian', formatDate(log?.waktu_terjadi));
  row('Status penanganan', status);
  row('Station', log?.nama_lokasi || 'Tidak tersedia');
  row('Alamat station', log?.alamat || 'Tidak tersedia');
  row('Charger', `${log?.kode_perangkat || 'Tidak tersedia'}${log?.merek_model ? ` (${log.merek_model})` : ''}`);
  row('Sesi terkait', log?.id_session ? `SES-${log.id_session}` : 'Tidak tersedia');

  section('Informasi pelapor');
  row('Nama pelapor', log?.nama_pelapor || 'Sistem / Sensor');
  if (log?.email_pelapor) row('Email pelapor', log.email_pelapor);

  section('Deskripsi gangguan');
  const descriptionLines = wrapPdfText(log?.deskripsi || 'Tidak ada deskripsi yang dicatat untuk laporan ini.', 78);
  descriptionLines.forEach((line) => {
    if (top + 25 > CONTENT_BOTTOM) {
      startPage(true);
      section('Deskripsi gangguan (lanjutan)');
    }
    commands.push(pdfRect(MARGIN, top, CONTENT_WIDTH, 22, PDF_COLORS.greenSoft));
    commands.push(pdfText(MARGIN + 10, top + 6, line, 8.5, PDF_COLORS.ink));
    top += 25;
  });

  section('Riwayat dokumen');
  row('Laporan dibuat', formatDate(log?.created_at));
  row('Terakhir diperbarui', formatDate(log?.updated_at));

  pages.forEach((page, index) => {
    page.push(pdfLine(MARGIN, PDF_PAGE_HEIGHT - 47, PDF_PAGE_WIDTH - MARGIN, PDF_PAGE_HEIGHT - 47, PDF_COLORS.line, 0.7));
    page.push(pdfText(MARGIN, PDF_PAGE_HEIGHT - 36, 'EVCharge Hub  |  Laporan gangguan perangkat', 7, PDF_COLORS.muted));
    page.push(pdfText(PDF_PAGE_WIDTH - 105, PDF_PAGE_HEIGHT - 36, `Halaman ${index + 1} dari ${pages.length}`, 7, PDF_COLORS.muted));
  });

  return createPdfBlob(pages);
}

/** Menghasilkan nama file PDF laporan yang aman untuk dibagikan. */
export function malfunctionPdfName(log) {
  return `laporan-gangguan-${String(log?.id_log ?? 'perangkat').replace(/[^a-zA-Z0-9_-]/g, '')}.pdf`;
}
