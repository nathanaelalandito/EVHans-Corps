import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { findOperatorStoppedSessionNotification } from '../src/utils/notificationPolling.js';

const dashboard = readFileSync(new URL('../src/DriverDashboard.jsx', import.meta.url), 'utf8');

test('operator stop notification is matched to the ended charging session', () => {
  const notifications = [
    { id_entitas: '18', tipe_entitas: 'charging_session', tipe: 'charging_dihentikan_operator', pesan: 'Operator menghentikan sesi.' },
    { id_entitas: '19', tipe_entitas: 'charging_session', tipe: 'charging_dihentikan_operator', pesan: 'Sesi lain.' },
    { id_entitas: '18', tipe_entitas: 'charging_session', tipe: 'charging_selesai', pesan: 'Charging selesai.' },
  ];

  assert.equal(findOperatorStoppedSessionNotification(notifications, 18), notifications[0]);
  assert.equal(findOperatorStoppedSessionNotification(notifications, 20), null);
});

test('driver session-end notice uses the operator-specific notification when available', () => {
  assert.match(dashboard, /getChargingSessionOperatorStopNotification\(endedSessionId\)/);
  assert.match(dashboard, /operatorStopNotification\.judul/);
  assert.match(dashboard, /operatorStopNotification\.pesan/);
});
