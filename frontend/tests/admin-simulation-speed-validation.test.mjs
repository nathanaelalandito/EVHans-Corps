import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';

const dashboard = await readFile(new URL('../src/OperatorAdminDashboard.jsx', import.meta.url), 'utf8');

test('simulation speed input preserves zero for the server to reject instead of replacing it with 60', () => {
    assert.match(dashboard, /simulation_speed: e\.target\.value/);
    assert.doesNotMatch(dashboard, /simulation_speed: parseFloat\(e\.target\.value\) \|\| 60/);
    assert.match(dashboard, /simulation_speed: Number\(configData\.simulation_speed\)/);
});

test('simulation speed field explains the accepted range without browser min/max blocking the request', () => {
    const speedField = dashboard.match(/<label>Kecepatan Simulasi Pengisian Daya<\/label>([\s\S]*?)<\/div>\s*<\/div>/)?.[1] ?? '';
    assert.match(speedField, /type="number"/);
    assert.match(speedField, /Masukkan nilai 1 sampai 3600/);
    assert.doesNotMatch(speedField, /min="1"|max="3600"/);
});
