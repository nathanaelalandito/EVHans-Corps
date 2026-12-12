import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';

const dashboard = await readFile(new URL('../src/OperatorAdminDashboard.jsx', import.meta.url), 'utf8');
const modal = await readFile(new URL('../src/MalfunctionReportModal.jsx', import.meta.url), 'utf8');

test('admin malfunction report exposes a Detail action that opens the selected report modal', () => {
    assert.match(dashboard, /Laporan Gangguan \(\{reportData\?\.summary\?\.malfunctions\?\.total/);
    assert.match(dashboard, /onClick=\{\(\) => setMalfunctionDetail\(log\)\}>Detail/);
    assert.match(dashboard, /<MalfunctionReportModal log=\{malfunctionDetail\}/);
});

test('malfunction detail modal displays charger, station, issue type, and handling status', () => {
    assert.match(modal, /<dt>Charger<\/dt>/);
    assert.match(modal, /<dt>Station<\/dt>/);
    assert.match(modal, /log\.jenis_error/);
    assert.match(modal, /log\.status_tanganan/);
});
