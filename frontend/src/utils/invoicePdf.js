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

function date(value) {
  if (!value) return 'Tidak tersedia';
  const parsed = new Date(value);
  return Number.isNaN(parsed.getTime())
    ? String(value)
    : parsed.toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' });
}

function amount(value) {
  return value == null ? 'Tidak tersedia' : `Rp ${Number(value).toLocaleString('id-ID')}`;
}

function duration(invoice) {
  if (!invoice?.waktu_mulai || !invoice?.waktu_selesai) return 'Tidak tersedia';
  const seconds = Math.max(0, Math.floor((new Date(invoice.waktu_selesai) - new Date(invoice.waktu_mulai)) / 1000));
  return `${Math.floor(seconds / 3600)} jam ${Math.floor((seconds % 3600) / 60)} menit`;
}

function drawHeader(commands, invoiceNumber, status, isTopup) {
  commands.push(pdfRect(0, 0, PDF_PAGE_WIDTH, 120, PDF_COLORS.green));
  commands.push(pdfRect(0, 117, PDF_PAGE_WIDTH, 3, PDF_COLORS.lime));
  commands.push(pdfText(MARGIN, 18, 'EVCHARGE HUB', 10, PDF_COLORS.lime, true));
  commands.push(pdfText(MARGIN, 39, 'NOTA TRANSAKSI', 21, PDF_COLORS.white, true));
  commands.push(pdfText(MARGIN, 72, isTopup ? 'Top Up Dompet Digital' : 'Pengisian daya kendaraan', 10, [0.86, 0.92, 0.86]));
  commands.push(pdfText(MARGIN, 98, `NO. INVOICE  ${invoiceNumber}`, 10, PDF_COLORS.white, true));
  const statusColor = String(status).toLowerCase() === 'sukses' ? PDF_COLORS.lime : [1, 0.84, 0.55];
  commands.push(pdfRect(PDF_PAGE_WIDTH - 148, 26, 102, 28, null, statusColor));
  commands.push(pdfText(PDF_PAGE_WIDTH - 136, 34, String(status || 'Tidak tersedia').toUpperCase(), 8, statusColor, true));
}

function drawMetaCards(commands, invoice, top) {
  const gap = 12;
  const width = (CONTENT_WIDTH - gap) / 2;
  [
    ['TANGGAL PEMBAYARAN', date(invoice?.waktu_pembayaran)],
    ['METODE PEMBAYARAN', invoice?.metode_pembayaran || 'Tidak tersedia'],
  ].forEach(([label, value], index) => {
    const x = MARGIN + index * (width + gap);
    commands.push(pdfRect(x, top, width, 57, PDF_COLORS.greenSoft, PDF_COLORS.line));
    commands.push(pdfText(x + 12, top + 10, label, 7, PDF_COLORS.muted, true));
    wrapPdfText(value, 42).slice(0, 2).forEach((line, lineIndex) => {
      commands.push(pdfText(x + 12, top + 26 + lineIndex * 12, line, 9, PDF_COLORS.ink, true));
    });
  });
}

function drawSection(commands, title, rows, startTop) {
  let top = startTop;
  commands.push(pdfText(MARGIN, top, title.toUpperCase(), 8, PDF_COLORS.green, true));
  top += 18;
  commands.push(pdfLine(MARGIN, top, PDF_PAGE_WIDTH - MARGIN, top, PDF_COLORS.line, 0.8));
  top += 9;

  rows.forEach(([label, value]) => {
    const lines = wrapPdfText(value, 55).slice(0, 3);
    const rowHeight = Math.max(22, lines.length * 12 + 9);
    commands.push(pdfText(MARGIN + 2, top + 4, label, 8.5, PDF_COLORS.muted));
    lines.forEach((line, index) => {
      commands.push(pdfText(190, top + 4 + index * 12, line, 8.5, PDF_COLORS.ink, index === 0));
    });
    top += rowHeight;
    commands.push(pdfLine(MARGIN, top, PDF_PAGE_WIDTH - MARGIN, top, [0.91, 0.93, 0.90], 0.45));
  });
  return top + 12;
}

function drawTotal(commands, label, value, top) {
  commands.push(pdfRect(MARGIN, top, CONTENT_WIDTH, 57, PDF_COLORS.green));
  commands.push(pdfText(MARGIN + 15, top + 11, label.toUpperCase(), 8, [0.84, 0.91, 0.83], true));
  commands.push(pdfText(MARGIN + 15, top + 27, value, 16, PDF_COLORS.white, true));
}

/** Membuat nota transaksi PDF dengan detail terkelompok dan total pembayaran yang menonjol. */
export function createInvoicePdf(invoice) {
  const isTopup = invoice?.jenis_pembayaran === 'topup';
  const transactionId = invoice?.id_payment ?? invoice?.id_session ?? '-';
  const invoiceNumber = `INV-${String(transactionId).padStart(6, '0')}`;
  const commands = [];
  drawHeader(commands, invoiceNumber, invoice?.status || 'Tidak tersedia', isTopup);
  drawMetaCards(commands, invoice, 137);

  let top = 214;
  if (isTopup) {
    top = drawSection(commands, 'Rincian pembayaran', [
      ['Jenis transaksi', 'Top Up Dompet Digital'],
      ['Referensi pembayaran', invoice?.referensi_gateway || 'Tidak tersedia'],
    ], top);
  } else {
    top = drawSection(commands, 'Lokasi dan kendaraan', [
      ['Station', `${invoice?.nama_lokasi || 'Tidak tersedia'}${invoice?.kode_station ? ` (${invoice.kode_station})` : ''}`],
      ['Alamat', invoice?.alamat || 'Tidak tersedia'],
      ['Charger dan port', `${invoice?.kode_charger || 'Tidak tersedia'} - Port ${invoice?.nomor_port ?? 'Tidak tersedia'} (${invoice?.tipe_konektor_port || 'konektor tidak tersedia'})`],
      ['Kendaraan', `${invoice?.kendaraan?.nama || 'Tidak tersedia'} - ${invoice?.kendaraan?.nomor_polisi || 'Tidak tersedia'}`],
    ], top);

    top = drawSection(commands, 'Rincian sesi charging', [
      ['Waktu mulai', date(invoice?.waktu_mulai)],
      ['Waktu selesai', date(invoice?.waktu_selesai)],
      ['Durasi dan energi', `${duration(invoice)} - ${invoice?.energi_kwh == null ? 'Tidak tersedia' : `${invoice.energi_kwh} kWh`}`],
      ['Tarif energi', invoice?.tarif_per_kwh == null ? 'Tidak tersedia' : `${amount(invoice.tarif_per_kwh)} / kWh`],
    ], top);

    top = drawSection(commands, 'Rincian biaya', [
      ['Biaya charging', amount(invoice?.biaya_charging)],
      ['Biaya parkir', amount(invoice?.biaya_parkir)],
      ['Dana ditahan', amount(invoice?.jumlah_hold)],
      ['Saldo dikembalikan', amount(invoice?.selisih_dikembalikan)],
    ], top);
  }

  const totalTop = Math.min(top, PDF_PAGE_HEIGHT - 128);
  drawTotal(commands, isTopup ? 'Total top up' : 'Total dibayar', amount(invoice?.biaya_aktual), totalTop);
  const footerTop = Math.min(totalTop + 74, PDF_PAGE_HEIGHT - 32);
  commands.push(pdfText(MARGIN, footerTop, 'Terima kasih telah menggunakan EVCharge Hub.', 8, PDF_COLORS.muted));
  commands.push(pdfText(PDF_PAGE_WIDTH - 145, footerTop, `Invoice ${invoiceNumber}`, 7, PDF_COLORS.muted));
  return createPdfBlob([commands]);
}

/** Menghasilkan nama file nota yang aman untuk diunduh atau dibagikan. */
export function invoicePdfName(invoice) {
  const transactionId = invoice?.id_payment ?? invoice?.id_session ?? 'transaksi';
  return `invoice-evcharge-${String(transactionId).replace(/[^a-zA-Z0-9_-]/g, '')}.pdf`;
}
