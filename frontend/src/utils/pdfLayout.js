export const PDF_PAGE_WIDTH = 595;
export const PDF_PAGE_HEIGHT = 842;

export const PDF_COLORS = {
    ink: [0.13, 0.20, 0.16],
    muted: [0.39, 0.46, 0.41],
    green: [0.10, 0.34, 0.20],
    greenSoft: [0.93, 0.96, 0.92],
    lime: [0.70, 0.84, 0.35],
    line: [0.84, 0.88, 0.83],
    white: [1, 1, 1],
    amber: [0.62, 0.36, 0.05],
};

/** Menormalkan teks untuk font Helvetica bawaan yang tersedia di PDF. */
export function pdfSafeText(value) {
    return String(value ?? '-')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[–—]/g, '-')
        .replace(/·/g, '-')
        .replace(/[^\x20-\x7E]/g, '?');
}

/** Membungkus paragraf agar muat di kolom cetak. */
export function wrapPdfText(value, maximumLength = 72) {
    const words = pdfSafeText(value).replace(/\s+/g, ' ').trim().split(' ');
    const lines = [];
    let line = '';
    words.forEach((word) => {
        const next = line ? `${line} ${word}` : word;
        if (next.length > maximumLength && line) {
            lines.push(line);
            line = word;
        } else {
            line = next;
        }
    });
    if (line) lines.push(line);
    return lines.length ? lines : ['-'];
}

function rgb(values, stroke = false) {
    return `${values.map((value) => Number(value).toFixed(3)).join(' ')} ${stroke ? 'RG' : 'rg'}`;
}

/** Menulis satu baris teks pada koordinat dari sisi atas halaman. */
export function pdfText(x, top, value, size = 10, fill = PDF_COLORS.ink, bold = false) {
    const baseline = PDF_PAGE_HEIGHT - top - size;
    const escaped = pdfSafeText(value).replace(/[\\()]/g, '\\$&');
    return `${rgb(fill)} BT /${bold ? 'F2' : 'F1'} ${size} Tf 1 0 0 1 ${x.toFixed(2)} ${baseline.toFixed(2)} Tm (${escaped}) Tj ET`;
}

/** Menggambar bidang warna atau bingkai pada koordinat dari sisi atas. */
export function pdfRect(x, top, width, height, fill, stroke = null) {
    const y = PDF_PAGE_HEIGHT - top - height;
    const commands = [];
    if (fill) commands.push(rgb(fill));
    if (stroke) commands.push(rgb(stroke, true));
    commands.push(`${x.toFixed(2)} ${y.toFixed(2)} ${width.toFixed(2)} ${height.toFixed(2)} re ${fill && stroke ? 'B' : fill ? 'f' : 'S'}`);
    return commands.join('\n');
}

/** Menggambar garis pemisah pada koordinat dari sisi atas. */
export function pdfLine(x1, top1, x2, top2, stroke = PDF_COLORS.line, width = 0.7) {
    return `${rgb(stroke, true)} ${width} w ${x1.toFixed(2)} ${(PDF_PAGE_HEIGHT - top1).toFixed(2)} m ${x2.toFixed(2)} ${(PDF_PAGE_HEIGHT - top2).toFixed(2)} l S`;
}

/** Membungkus perintah gambar menjadi dokumen PDF multi-halaman. */
export function createPdfBlob(pageCommands) {
    const streams = pageCommands.map((commands) => commands.join('\n'));
    const pageIds = streams.map((_, index) => 5 + index * 2);
    const contentIds = streams.map((_, index) => 6 + index * 2);
    const objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        `<< /Type /Pages /Kids [${pageIds.map((id) => `${id} 0 R`).join(' ')}] /Count ${streams.length} >>`,
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
    ];

    streams.forEach((stream, index) => {
        objects.push(
            `<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ${PDF_PAGE_WIDTH} ${PDF_PAGE_HEIGHT}] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ${contentIds[index]} 0 R >>`,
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
    offsets.slice(1).forEach((offset) => { pdf += `${String(offset).padStart(10, '0')} 00000 n \n`; });
    pdf += `trailer\n<< /Size ${objects.length + 1} /Root 1 0 R >>\nstartxref\n${crossReferenceOffset}\n%%EOF`;
    return new Blob([pdf], { type: 'application/pdf' });
}
