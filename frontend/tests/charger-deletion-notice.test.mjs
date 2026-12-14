import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const monitor = readFileSync(new URL('../src/ChargerMonitor.jsx', import.meta.url), 'utf8');
const styles = readFileSync(new URL('../src/chargerMonitor.css', import.meta.url), 'utf8');

test('charger deletion failure displays both backend messages on separate lines', () => {
  assert.match(monitor, /showNotice\(err\.response\?\.data\?\.message\s*\|\|\s*'Perintah tidak dapat dijalankan\.',\s*'error'\)/);
  assert.match(styles, /\.cm-toast\{white-space:pre-line\}/);
});
