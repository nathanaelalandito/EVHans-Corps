import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';

const dashboard = await readFile(new URL('../src/OperatorAdminDashboard.jsx', import.meta.url), 'utf8');
const api = await readFile(new URL('../src/api/operations.js', import.meta.url), 'utf8');

test('admin reports expose a separate charging transaction history tab and table', () => {
    assert.match(dashboard, /Riwayat Transaksi/);
    assert.match(dashboard, /Riwayat transaksi charging/);
    assert.match(dashboard, /ID transaksi/);
    assert.match(dashboard, /transaction\.status_pembayaran/);
    assert.match(dashboard, /transaction\.total_bayar/);
});

test('admin transaction history uses the dedicated paginated report endpoint', () => {
    assert.match(api, /getOperationsReportTransactions/);
    assert.match(api, /\/operations\/reports\/transactions/);
    assert.match(dashboard, /per_page: 25/);
    assert.match(dashboard, /Sebelumnya/);
    assert.match(dashboard, /Berikutnya/);
});

test('report filters include session status and send it with the selected report filters', () => {
    assert.match(dashboard, /<label>Status sesi<select value=\{reportFilters\.status_sesi\}/);
    assert.match(dashboard, /<option value="Selesai">Selesai<\/option>/);
    assert.match(dashboard, /status_sesi: ''/);
    assert.match(dashboard, /Object\.entries\(reportFilters\)/);
});

test('station summary distinguishes charger count, all ports, and available ports', () => {
    assert.match(dashboard, /<th>Jumlah charger<\/th><th>Jumlah port<\/th><th>Port tersedia<\/th>/);
    assert.match(dashboard, /station\.jumlah_charger/);
    assert.match(dashboard, /station\.jumlah_port/);
    assert.match(dashboard, /station\.port_tersedia/);
    assert.match(dashboard, /colSpan="8"/);
});
