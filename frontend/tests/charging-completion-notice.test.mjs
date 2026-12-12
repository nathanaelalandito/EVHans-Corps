import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const dashboard = readFileSync(new URL('../src/DriverDashboard.jsx', import.meta.url), 'utf8');

test('finishing at target and stopping early show different notices', () => {
  const finishHandler = dashboard.match(/const handleStopSession = async \(\) => \{([\s\S]*?)\n  \};/)?.[1] ?? '';

  assert.match(finishHandler, /setSessionEndNotice\(activeSession\.sudah_penuh \? "completed" : "stopped"\)/);
  assert.match(dashboard, /sessionEndNotice === "completed" \? "Sesi Charging Selesai" : "Sesi Charging Terhenti"/);
  assert.match(dashboard, /sessionEndNotice === "completed" \? "Charging Berhasil" : "Charging Selesai"/);
});
