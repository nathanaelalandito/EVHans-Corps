const PAGE_WIDTH = 842;
const PAGE_HEIGHT = 595;
const MARGIN = 44;
const CONTENT_WIDTH = PAGE_WIDTH - MARGIN * 2;

const COLORS = {
    ink: [0.13, 0.20, 0.16],
    muted: [0.39, 0.46, 0.41],
    green: [0.10, 0.34, 0.20],
    lime: [0.70, 0.84, 0.35],
    pale: [0.94, 0.97, 0.92],
    line: [0.84, 0.88, 0.83],
    white: [1, 1, 1],
};

function toPdfText(value) {
    return String(value ?? '-')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[–—]/g, '-')
        .replace(/·/g, '-')
        .replace(/[^\x20-\x7E]/g, '?');
}

function escapePdfText(value) {
    return toPdfText(value).replace(/[\\()]/g, '\\$&');
}

function color(values, stroke = false) {
    return `${values.map((value) => Number(value).toFixed(3)).join(' ')} ${stroke ? 'RG' : 'rg'}`;
}

function text(x, top, value, size = 10, fill = COLORS.ink, bold = false) {
    const baseline = PAGE_HEIGHT - top - size;
    return `${color(fill)} BT /${bold ? 'F2' : 'F1'} ${size} Tf 1 0 0 1 ${x.toFixed(2)} ${baseline.toFixed(2)} Tm (${escapePdfText(value)}) Tj ET`;
}

function rect(x, top, width, height, fill, stroke = null) {
    const y = PAGE_HEIGHT - top - height;
    const commands = [];
    if (fill) commands.push(color(fill));
    if (stroke) commands.push(color(stroke, true));
    commands.push(`${x.toFixed(2)} ${y.toFixed(2)} ${width.toFixed(2)} ${height.toFixed(2)} re ${fill && stroke ? 'B' : fill ? 'f' : 'S'}`);
    return commands.join('\n');
}

function line(x1, top1, x2, top2, stroke = COLORS.line, width = 0.7) {
    return `${color(stroke, true)} ${width} w ${x1.toFixed(2)} ${(PAGE_HEIGHT - top1).toFixed(2)} m ${x2.toFixed(2)} ${(PAGE_HEIGHT - top2).toFixed(2)} l S`;
}

function formatDate(value) {
    if (!value) return 'All dates';
    const parsed = new Date(`${value}T00:00:00`);
    return Number.isNaN(parsed.getTime())
        ? String(value)
        : parsed.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });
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
    return `Rp ${Number(value || 0).toLocaleString('id-ID')}`;
}

function number(value) {
    return Number(value || 0).toLocaleString('id-ID');
}

function truncate(value, max = 38) {
    const normalized = toPdfText(value).replace(/\s+/g, ' ').trim() || '-';
    return normalized.length > max ? `${normalized.slice(0, max - 1)}...` : normalized;
}

function reportMeta(report, options) {
    const filters = options.filters || report?.filters || {};
    const selectedStation = options.stationLabel || (filters.id_location ? `Station #${filters.id_location}` : 'Semua station');
    const selectedCharger = options.chargerLabel || (filters.id_charger ? `Charger #${filters.id_charger}` : 'Semua charger');
    return {
        from: formatDate(filters.from),
        to: formatDate(filters.to),
        station: selectedStation,
        charger: selectedCharger,
        generated: formatDateTime(new Date().toISOString()),
    };
}

function reportCards(report, malfunction) {
    const summary = report?.summary || {};
    if (malfunction) {
        const state = summary.malfunctions || {};
        return [
            ['TOTAL LAPORAN', number(state.total)],
            ['MENUNGGU', number(state.pending)],
            ['SEDANG DITANGANI', number(state.in_progress)],
            ['SELESAI', number(state.resolved)],
        ];
    }
    return [
        ['PENDAPATAN CHARGING', rupiah(summary.pendapatan)],
        ['SESI SELESAI', number(summary.sesi_selesai)],
        ['SESI TERHENTI', number(summary.sesi_terhenti)],
        ['ENERGI TERJUAL', `${number(summary.energi_kwh)} kWh`],
    ];
}

function drawPageHeader(commands, report, options, pageNumber, pageCount) {
    const malfunction = options.view === 'malfunctions';
    const meta = reportMeta(report, options);
    commands.push(rect(0, 0, PAGE_WIDTH, 102, COLORS.green));
    commands.push(rect(0, 99, PAGE_WIDTH, 3, COLORS.lime));
    commands.push(text(MARGIN, 16, 'EVCHARGE HUB', 10, COLORS.lime, true));
    commands.push(text(MARGIN, 34, malfunction ? 'Laporan Gangguan Perangkat' : 'Laporan Transaksi & Utilisasi', 21, COLORS.white, true));
    commands.push(text(MARGIN, 65, 'RINGKASAN OPERASIONAL', 8, [0.83, 0.90, 0.84], true));

    commands.push(text(MARGIN, 116, 'PERIODE', 7, COLORS.muted, true));
    commands.push(text(MARGIN, 128, `${meta.from} - ${meta.to}`, 10, COLORS.ink, true));
    commands.push(text(270, 116, 'STATION', 7, COLORS.muted, true));
    commands.push(text(270, 128, truncate(meta.station, 35), 10, COLORS.ink, true));
    commands.push(text(525, 116, 'CHARGER', 7, COLORS.muted, true));
    commands.push(text(525, 128, truncate(meta.charger, 28), 10, COLORS.ink, true));
    commands.push(text(696, 116, 'DIBUAT', 7, COLORS.muted, true));
    commands.push(text(696, 128, meta.generated, 8, COLORS.ink, true));
    commands.push(line(MARGIN, 148, PAGE_WIDTH - MARGIN, 148));

    const gap = 12;
    const cardWidth = (CONTENT_WIDTH - gap * 3) / 4;
    reportCards(report, malfunction).forEach(([label, value], index) => {
        const x = MARGIN + index * (cardWidth + gap);
        commands.push(rect(x, 162, cardWidth, 57, COLORS.pale, COLORS.line));
        commands.push(rect(x, 162, 3, 57, COLORS.green));
        commands.push(text(x + 13, 172, label, 7, COLORS.muted, true));
        commands.push(text(x + 13, 188, truncate(value, 24), 13, COLORS.green, true));
    });

    commands.push(line(MARGIN, 565, PAGE_WIDTH - MARGIN, 565));
    commands.push(text(MARGIN, 574, 'EVCharge Hub  |  Dokumen laporan operasional', 7, COLORS.muted));
    commands.push(text(PAGE_WIDTH - MARGIN - 85, 574, `Halaman ${pageNumber} dari ${pageCount}`, 7, COLORS.muted));
}

function drawTable(commands, rows, columns, startTop, pageRowStart, pageRows) {
    let top = startTop;
    const headerHeight = 25;
    const rowHeight = 31;
    commands.push(rect(MARGIN, top, CONTENT_WIDTH, headerHeight, COLORS.green));
    let x = MARGIN;
    columns.forEach((column) => {
        commands.push(text(x + 9, top + 8, column.label, 7.5, COLORS.white, true));
        x += column.width;
    });
    top += headerHeight;

    pageRows.forEach((row, index) => {
        const fill = index % 2 === 0 ? COLORS.white : [0.97, 0.98, 0.96];
        commands.push(rect(MARGIN, top, CONTENT_WIDTH, rowHeight, fill));
        commands.push(line(MARGIN, top + rowHeight, PAGE_WIDTH - MARGIN, top + rowHeight, COLORS.line, 0.45));
        let cellX = MARGIN;
        columns.forEach((column) => {
            const lines = column.value(row).slice(0, 2);
            commands.push(text(cellX + 9, top + 7, truncate(lines[0], column.max || 28), 8, COLORS.ink, Boolean(column.bold)));
            if (lines[1]) commands.push(text(cellX + 9, top + 18, truncate(lines[1], column.max || 28), 7, COLORS.muted));
            cellX += column.width;
        });
        top += rowHeight;
    });

    if (!rows.length && pageRowStart === 0) {
        commands.push(rect(MARGIN, top, CONTENT_WIDTH, 45, COLORS.pale));
        commands.push(text(MARGIN + 12, top + 16, 'Tidak ada data pada filter dan periode ini.', 10, COLORS.muted));
    }
}

function buildPages(report, options) {
    const malfunction = options.view === 'malfunctions';
    const rows = malfunction ? (report?.malfunctions || []) : (report?.stations || []);
    const columns = malfunction ? [
        { label: 'WAKTU', width: 103, max: 20, value: (row) => [formatDateTime(row.waktu_terjadi)] },
        { label: 'CHARGER / STATION', width: 130, max: 22, bold: true, value: (row) => [row.kode_perangkat || '-', row.nama_lokasi || '-'] },
        { label: 'GANGGUAN / DESKRIPSI', width: 260, max: 49, bold: true, value: (row) => [row.jenis_error || 'Gangguan perangkat', row.deskripsi || 'Tidak ada deskripsi'] },
        { label: 'PELAPOR', width: 110, max: 19, value: (row) => [row.nama_pelapor || 'Sistem / Sensor'] },
        { label: 'STATUS', width: CONTENT_WIDTH - 103 - 130 - 260 - 110, max: 20, bold: true, value: (row) => [row.status_tanganan || 'Menunggu'] },
    ] : [
        { label: 'STATION', width: 188, max: 35, bold: true, value: (row) => [row.nama_lokasi || '-'] },
        { label: 'STATUS', width: 72, max: 12, value: (row) => [row.status || '-'] },
        { label: 'UNIT', width: 53, max: 10, value: (row) => [number(row.jumlah_charger)] },
        { label: 'PORT SIAP', width: 72, max: 10, value: (row) => [number(row.port_tersedia)] },
        { label: 'SESI SELESAI', width: 91, max: 12, value: (row) => [number(row.sesi_selesai)] },
        { label: 'ENERGI', width: 90, max: 14, value: (row) => [`${number(row.energi_kwh)} kWh`] },
        { label: 'PENDAPATAN', width: CONTENT_WIDTH - 188 - 72 - 53 - 72 - 91 - 90, max: 21, bold: true, value: (row) => [rupiah(row.pendapatan)] },
    ];

    const rowsPerPage = 8;
    const pageCount = Math.max(1, Math.ceil(rows.length / rowsPerPage));
    return Array.from({ length: pageCount }, (_, pageIndex) => {
        const pageRows = rows.slice(pageIndex * rowsPerPage, (pageIndex + 1) * rowsPerPage);
        const commands = [];
        drawPageHeader(commands, report, options, pageIndex + 1, pageCount);
        commands.push(text(MARGIN, 232, malfunction ? 'RINCIAN GANGGUAN' : 'RINGKASAN PER STATION', 10, COLORS.ink, true));
        commands.push(text(MARGIN, 247, malfunction
            ? 'Log gangguan yang tercatat pada periode laporan (maksimal 100 data terbaru).'
            : 'Status perangkat, sesi pengisian, energi, dan pendapatan pada periode laporan.', 8, COLORS.muted));
        drawTable(commands, rows, columns, 267, pageIndex * rowsPerPage, pageRows);
        return commands.join('\n');
    });
}

function buildPdfDocument(pageStreams) {
    const pageObjectIds = pageStreams.map((_, index) => 5 + index * 2);
    const contentObjectIds = pageStreams.map((_, index) => 6 + index * 2);
    const objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        `<< /Type /Pages /Kids [${pageObjectIds.map((id) => `${id} 0 R`).join(' ')}] /Count ${pageStreams.length} >>`,
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
    ];

    pageStreams.forEach((stream, index) => {
        objects.push(
            `<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ${PAGE_WIDTH} ${PAGE_HEIGHT}] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ${contentObjectIds[index]} 0 R >>`,
            `<< /Length ${stream.length} >>\nstream\n${stream}\nendstream`,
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

/** Membuat PDF laporan operasional dengan ringkasan visual, tabel, dan pagination. */
export function createOperationsReportPdf(report, options = {}) {
    return buildPdfDocument(buildPages(report, options));
}

/** Menghasilkan nama file laporan yang aman diunduh. */
export function operationsReportPdfName(view = 'transactions', filters = {}) {
    const from = String(filters.from || 'awal').replace(/[^a-zA-Z0-9_-]/g, '');
    const to = String(filters.to || 'akhir').replace(/[^a-zA-Z0-9_-]/g, '');
    const type = view === 'malfunctions' ? 'gangguan' : 'transaksi';
    return `laporan-operasional-${type}-${from}-${to}.pdf`;
}
