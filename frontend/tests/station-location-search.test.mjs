import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const dashboard = readFileSync(new URL('../src/OperatorAdminDashboard.jsx', import.meta.url), 'utf8');

test('station location search rejects trimmed keywords shorter than three characters in the UI', () => {
  assert.match(dashboard, /locationQuery\.trim\(\)\.length < 3[\s\S]*?Masukkan minimal 3 karakter nama tempat atau alamat\./);
});

test('location search button disables while pending and shows the backend rate-limit message', () => {
  assert.match(dashboard, /catch \(error\) \{\s*setLocationSearchError\(error\?\.response\?\.data\?\.message/);
  assert.match(dashboard, /disabled=\{locationSearchBusy\}/);
  assert.match(dashboard, /locationSearchBusy \? 'Mencari…' : 'Cari lokasi'/);
  assert.match(dashboard, /locationSearchError && <p className="ops-map-search-message" role="status">\{locationSearchError\}/);
});
