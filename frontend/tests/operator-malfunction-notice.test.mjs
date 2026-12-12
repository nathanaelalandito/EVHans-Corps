import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const report = readFileSync(new URL('../src/OpsReport.jsx', import.meta.url), 'utf8');

test('operator handling success notice remains visible for eight seconds', () => {
  assert.match(report, /setTimeout\(\(\)=>setNotice\(''\),8000\)/);
  assert.match(report, /showNotice\(result\?\.message\|\|'Status laporan gangguan diperbarui\.'\)/);
});
