import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';

const dashboard = await readFile(new URL('../src/OperatorAdminDashboard.jsx', import.meta.url), 'utf8');

test('initial and station tariff forms communicate and constrain parking flat to Rp100,000', () => {
    const parkingInputs = dashboard.match(/<input[^>]*biaya_parkir_flat[^>]*>/g) ?? [];
    assert.match(dashboard, /maksimal Rp100\.000/);
    assert.match(dashboard, /max="100000"/);
    assert.ok(parkingInputs.length >= 2, 'Expected initial station and tariff management parking inputs.');
});
