function toPdfText(value) {
    return String(value ?? '-')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[–—]/g, '-')
        .replace(/[^\x20-\x7E]/g, '?');
}

function wrapPdfLine(value, maximumLength = 82) {
    if (!String(value ?? '').trim()) return [''];
    const words = toPdfText(value).split(/\s+/);
    const wrappedLines = [];
    let currentLine = '';

    words.forEach((word) => {
        const nextLine = currentLine ? `${currentLine} ${word}` : word;
        if (nextLine.length > maximumLength && currentLine) {
            wrappedLines.push(currentLine);
            currentLine = word;
        } else {
            currentLine = nextLine;
        }
    });

    if (currentLine) wrappedLines.push(currentLine);
    return wrappedLines;
}

function formatDate(value) {
    if (!value) return '-';
    const parsed = new Date(`${value}T00:00:00`);
    return Number.isNaN(parsed.getTime())
        ? String(value)
        : parsed.toLocaleDateString('id-ID', { dateStyle: 'medium' });
}

function formatDateTime(value) {
    if (!value) return '-';
    const normalized = String(value).includes('T') ? value : String(value).replace(' ', 'T');
    const parsed = new Date(normalized);
    return Number.isNaN(parsed.getTime())
        ? String(value)
        : parsed.toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' });
}

function rupiah(value) {
    return `Rp${Number(value || 0).toLocaleString('id-ID')}`;
}

function number(value) {
    return Number(value || 0).toLocaleString('id-ID');
}

function buildReportLines(report, options) {
    const filters = options.filters || {};
    const isMalfunctionReport = options.view === 'malfunctions';
    const summary = report?.summary || {};
    const lines = [
        'EVCHARGE HUB | LAPORAN OPERASIONAL',
        '==============================================',
        `Jenis laporan: ${isMalfunctionReport ? 'Laporan Gangguan Perangkat' : 'Transaksi & Utilisasi'}`,
        `Periode: ${formatDate(filters.from)} s.d. ${formatDate(filters.to)}`,
        `Station: ${options.stationLabel || 'Semua station'}`,
        `Charger: ${options.chargerLabel || 'Semua charger'}`,
        `Dibuat: ${formatDateTime(new Date().toISOString())}`,
        '----------------------------------------------',
    ];

    if (isMalfunctionReport) {
        const malfunctionSummary = summary.malfunctions || {};
        const malfunctions = report?.malfunctions || [];

        lines.push(
            'RINGKASAN GANGGUAN',
            `Total laporan: ${number(malfunctionSummary.total)}`,
            `Menunggu: ${number(malfunctionSummary.pending)}`,
            `Sedang ditangani: ${number(malfunctionSummary.in_progress)}`,
            `Selesai: ${number(malfunctionSummary.resolved)}`,
            '----------------------------------------------',
            'RINCIAN LAPORAN GANGGUAN',
        );

        if (!malfunctions.length) {
            lines.push('Tidak ada laporan gangguan pada filter ini.');
        } else {
            malfunctions.forEach((log, index) => {
                lines.push(
                    `${index + 1}. #${log.id_log ?? '-'} | ${formatDateTime(log.waktu_terjadi)}`,
                    `   Charger: ${log.kode_perangkat || '-'} | Station: ${log.nama_lokasi || '-'}`,
                    `   Jenis: ${log.jenis_error || 'Gangguan perangkat'}`,
                    `   Pelapor: ${log.nama_pelapor || 'Sistem / Sensor'} | Status: ${log.status_tanganan || 'Menunggu'}`,
                    `   Deskripsi: ${log.deskripsi || 'Tidak ada deskripsi.'}`,
                );
            });
        }
    } else {
        const stations = report?.stations || [];

        lines.push(
            'RINGKASAN TRANSAKSI',
            `Pendapatan charging: ${rupiah(summary.pendapatan)}`,
            `Sesi selesai: ${number(summary.sesi_selesai)}`,
            `Sesi terhenti: ${number(summary.sesi_terhenti)}`,
            `Energi terjual: ${number(summary.energi_kwh)} kWh`,
            '----------------------------------------------',
            'RINCIAN PER STATION',
        );

        if (!stations.length) {
            lines.push('Tidak ada data pada filter ini.');
        } else {
            stations.forEach((station, index) => {
                lines.push(
                    `${index + 1}. ${station.nama_lokasi || '-'} (${station.status || '-'})`,
                    `   Unit charger: ${number(station.jumlah_charger)} | Port tersedia: ${number(station.port_tersedia)}`,
                    `   Sesi selesai: ${number(station.sesi_selesai)} | Energi: ${number(station.energi_kwh)} kWh`,
                    `   Pendapatan: ${rupiah(station.pendapatan)}`,
                );
            });
        }
    }

    lines.push('', 'Dokumen laporan operasional EVCharge Hub.');
    return lines.flatMap((line) => wrapPdfLine(line));
}

function escapePdfText(value) {
    return toPdfText(value).replace(/[\\()]/g, '\\$&');
}

function buildPdfDocument(pages) {
    const pageObjectIds = pages.map((_, index) => 4 + index * 2);
    const contentObjectIds = pages.map((_, index) => 5 + index * 2);
    const objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        `<< /Type /Pages /Kids [${pageObjectIds.map((id) => `${id} 0 R`).join(' ')}] /Count ${pages.length} >>`,
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
    ];

    pages.forEach((pageLines, pageIndex) => {
        const textCommands = pageLines.map((line, lineIndex) => {
            const y = 790 - lineIndex * 19;
            const fontSize = pageIndex === 0 && lineIndex === 0 ? 15 : 10;
            return `BT /F1 ${fontSize} Tf 48 ${y} Td (${escapePdfText(line)}) Tj ET`;
        });
        textCommands.push(`BT /F1 8 Tf 48 32 Td (Halaman ${pageIndex + 1} dari ${pages.length}) Tj ET`);
        const stream = `${textCommands.join('\n')}\n`;

        objects.push(
            `<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 842] /Resources << /Font << /F1 3 0 R >> >> /Contents ${contentObjectIds[pageIndex]} 0 R >>`,
            `<< /Length ${stream.length} >>\nstream\n${stream}endstream`,
        );
    });

    let pdf = '%PDF-1.4\n';
    const offsets = [0];
    objects.forEach((object, index) => {
        offsets.push(pdf.length);
        pdf += `${index + 1} 0 obj\n${object}\nendobj\n`;
    });
    const crossReferenceOffset = pdf.length;
    pdf += `xref\n0 ${objects.length + 1}\n0000000000 65535 f \n`;
    offsets.slice(1).forEach((offset) => {
        pdf += `${String(offset).padStart(10, '0')} 00000 n \n`;
    });
    pdf += `trailer\n<< /Size ${objects.length + 1} /Root 1 0 R >>\nstartxref\n${crossReferenceOffset}\n%%EOF`;

    return new Blob([pdf], { type: 'application/pdf' });
}

export function createOperationsReportPdf(report, options = {}) {
    const lines = buildReportLines(report, options);
    const linesPerPage = 38;
    const pages = [];

    for (let index = 0; index < lines.length; index += linesPerPage) {
        pages.push(lines.slice(index, index + linesPerPage));
    }

    return buildPdfDocument(pages.length ? pages : [['Tidak ada data laporan.']]);
}

export function operationsReportPdfName(view = 'transactions', filters = {}) {
    const from = String(filters.from || 'awal').replace(/[^a-zA-Z0-9_-]/g, '');
    const to = String(filters.to || 'akhir').replace(/[^a-zA-Z0-9_-]/g, '');
    const type = view === 'malfunctions' ? 'gangguan' : 'transaksi';
    return `laporan-operasional-${type}-${from}-${to}.pdf`;
}
