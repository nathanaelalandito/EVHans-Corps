import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const dashboard = readFileSync(new URL('../src/DriverDashboard.jsx', import.meta.url), 'utf8');
const chargingApi = readFileSync(new URL('../src/api/charging.js', import.meta.url), 'utf8');

test('dashboard normalization preserves the backend paused status and pause state', () => {
  const normalizer = chargingApi.match(/export function toDashboardSession\(s\) \{([\s\S]*?)\n\}/)?.[1] ?? '';

  assert.match(normalizer, /status:\s*s\.dijeda\s*\?\s*'Dijeda'/);
  assert.match(normalizer, /dijeda:\s*!!s\.dijeda/);
  assert.match(normalizer, /jeda_berakhir_pada:\s*s\.jeda_berakhir_pada/);
  assert.match(normalizer, /sisa_jeda_detik:\s*s\.sisa_jeda_detik/);
});

test('cancelling the interruption report resumes charging before closing the modal', () => {
  const cancelButton = dashboard.match(/className="interrupt-btn-secondary"[\s\S]*?<\/button>/)?.[0] ?? '';
  const closeHandler = dashboard.match(/const resumeAndCloseInterruptModal = useCallback\(async \(\) => \{([\s\S]*?)\n  \}, \[[^\]]*\]\);/)?.[1] ?? '';

  assert.match(cancelButton, /onClick=\{\(\) => void resumeAndCloseInterruptModal\(\)\}/);
  assert.match(closeHandler, /await resumeChargingSession\(interruptSessionId\)/);
  assert.doesNotMatch(closeHandler, /interruptChargingSession/);
  assert.ok(closeHandler.indexOf('await resumeChargingSession') < closeHandler.indexOf('setShowInterruptModal(false)'));
});

test('polling never reports a malfunction automatically; only explicit report submission interrupts', () => {
  const pollingEffect = dashboard.match(/const activeSessionId = activeSession\?\.id_session;([\s\S]*?)\n  const sessionProgressPct =/)?.[1] ?? '';
  const reportHandler = dashboard.match(/const handleInterruptSession = async \(reason = ""\) => \{([\s\S]*?)\n  \};/)?.[1] ?? '';

  assert.doesNotMatch(pollingEffect, /interruptChargingSession\(/);
  assert.match(reportHandler, /interruptChargingSession\(/);
});
