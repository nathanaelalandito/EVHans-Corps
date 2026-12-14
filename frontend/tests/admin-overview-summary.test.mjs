import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const dashboard = readFileSync(new URL('../src/OperatorAdminDashboard.jsx', import.meta.url), 'utf8');
const operationsApi = readFileSync(new URL('../src/api/operations.js', import.meta.url), 'utf8');

test('admin overview loads its summary from the operations API and flags stations without active operators', () => {
  assert.match(operationsApi, /api\.get\('\/operations\/dashboard'\)/);
  assert.match(dashboard, /const dashboard = await getOperationsDashboard\(\);\s*setData\(dashboard\)/);
  assert.match(dashboard, /operator\.status_akun === 'Aktif'[\s\S]*?operator\.id_locations/);
  assert.match(dashboard, /Belum ada Operator aktif/);
});

test('admin quick access shows only the three requested destinations', () => {
  const shortcuts = dashboard.match(/<section className="ops-panel ops-overview-shortcuts">([\s\S]*?)<\/section>/)?.[1];
  assert.ok(shortcuts);
  assert.deepEqual([...shortcuts.matchAll(/<strong>(.*?)<\/strong>/g)].map((match) => match[1]), [
    'Kelola Operator',
    'Lihat laporan',
    'Audit operasional',
  ]);
});

test('station creation requests activation after an active operator is assigned', () => {
  assert.match(dashboard, /auto_activate_when_ready: activate/);
  assert.match(dashboard, /Simpan &amp; Aktifkan|Simpan & Aktifkan/);
  assert.match(dashboard, /Station akan aktif setelah Operator aktif ditugaskan/);
  assert.match(dashboard, /setStationCreationFeedback\('Station aktif harus memiliki minimal satu Operator aktif\.'\)/);
  assert.doesNotMatch(dashboard, /updateStation\(stationId, \{ status_loc: 'Aktif'/);
});

test('new operator flow matches backend password rules and confirms the created account email without showing its password', () => {
  assert.ok(dashboard.includes(String.raw`const OPERATOR_PASSWORD_PATTERN = /^(?=.*[A-Za-z])(?=.*\d).{8,}$/;`));
  assert.match(dashboard, /autoComplete="new-password" minLength="8"/);
  assert.match(dashboard, /Akun Operator \$\{operatorAccount\.nama_lengkap\} \(\$\{operatorAccount\.email\}\) berhasil dibuat dan ditugaskan/);
  assert.doesNotMatch(dashboard, /Akun Operator[^\n]*\$\{[^}]*password/);
});

test('station activation reason shows different required and minimum-length errors', () => {
  assert.match(dashboard, /activationReason\.length === 0[\s\S]*?Alasan perubahan wajib diisi\./);
  assert.match(dashboard, /activationReason\.length < 4[\s\S]*?Alasan perubahan minimal 4 karakter\./);
  assert.match(dashboard, /textarea minLength="4"[\s\S]*?stationCreationReasonError/);
});

test('station activation uses one no-operator message and prioritizes backend field errors', () => {
  assert.match(dashboard, /Station aktif harus memiliki minimal satu Operator aktif\./);
  assert.match(dashboard, /if \(data\?\.errors\)[\s\S]*?if \(data\?\.message\) return data\.message/);
  assert.doesNotMatch(dashboard, /Station harus memiliki sekurangnya satu Operator aktif sebelum dapat diaktifkan/);
});

test('operator assignment feedback uses the requested text and station creation names assigned operators', () => {
  assert.match(dashboard, /Petugas tersimpan\. Ditambahkan: \$\{addedNames\}/);
  assert.match(dashboard, /Operator yang ditugaskan: \$\{selectedOperatorNames\.join\(', '\)\}/);
});
