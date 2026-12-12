import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const source = readFileSync(new URL('../src/ChargerMonitor.jsx', import.meta.url), 'utf8');

test('successful tariff cancellation closes the tariff form before showing a longer notice', () => {
  const cancel = source.match(/const cancelTariffSchedule = async id => \{([\s\S]*?)\n/)?.[1] ?? '';
  assert.ok(cancel.indexOf('setModal(null)') < cancel.indexOf('showNotice('));
  assert.match(cancel, /showNotice\(response\.data\.message[^;]*'success', 8000\)/);
  assert.match(source, /setTimeout\(\(\) => setNotice\(''\), noticeDuration\)/);
});

test('tariff schedule input cannot select a time before the current local time', () => {
  assert.match(source, /const minimumTariffScheduleTime = nowForTariffInput\.toISOString\(\)\.slice\(0, 16\)/);
  assert.match(source, /type="datetime-local" min=\{minimumTariffScheduleTime\}/);
});
