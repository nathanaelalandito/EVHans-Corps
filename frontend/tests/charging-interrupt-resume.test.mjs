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

test('success notice is shown only after the report request succeeds', () => {
  const reportHandler = dashboard.match(/const handleInterruptSession = async \(reason = ""\) => \{([\s\S]*?)\n  \};/)?.[1] ?? '';
  const requestIndex = reportHandler.indexOf('await interruptChargingSession(');
  const successNoticeIndex = reportHandler.indexOf('setMalfunctionNotice("Laporan Gangguan Berhasil Dikirimkan")');
  const catchIndex = reportHandler.indexOf('} catch (err) {');

  assert.ok(requestIndex >= 0);
  assert.ok(successNoticeIndex > requestIndex);
  assert.ok(catchIndex > successNoticeIndex);
  assert.doesNotMatch(reportHandler.slice(0, requestIndex), /setMalfunctionNotice\(/);
});

test('operator stop alert is opened before ending-session polling is cancelled', () => {
  const pollingEffect = dashboard.match(/const activeSessionId = activeSession\?\.id_session;([\s\S]*?)\n  const sessionProgressPct =/)?.[1] ?? '';
  const stopNoticeLookup = pollingEffect.indexOf('getChargingSessionOperatorStopNotification(endedSessionId)');
  const cancellationGuard = pollingEffect.indexOf('if (cancelled) return;', stopNoticeLookup);
  const clearActiveSession = pollingEffect.indexOf('setActiveSession(null)', stopNoticeLookup);
  const openOperatorAlert = pollingEffect.indexOf('setSessionEndNotice("operator-stopped")', stopNoticeLookup);

  assert.ok(stopNoticeLookup >= 0);
  assert.ok(cancellationGuard > stopNoticeLookup);
  assert.ok(clearActiveSession > cancellationGuard);
  assert.ok(openOperatorAlert > clearActiveSession);
  assert.match(pollingEffect, /let endingSession = false/);
});
