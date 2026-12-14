import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const dashboard = readFileSync(new URL('../src/DriverDashboard.jsx', import.meta.url), 'utf8');
const startCharging = readFileSync(new URL('../src/StartCharging.jsx', import.meta.url), 'utf8');
const stationDetail = readFileSync(new URL('../src/StationDetail.jsx', import.meta.url), 'utf8');

test('resuming the charging flow after Top Up does not reopen a station that cannot start', () => {
  assert.match(dashboard, /if \(station && !isStationClosed\(station\) && station\.can_start\)/);
});

test('port choices are hidden from the charging flow when the station cannot start', () => {
  assert.match(startCharging, /if \(station\.can_start && detail\?\.chargers\)/);
});

test('a physically available port is labeled unusable to the driver while its station is unavailable', () => {
  assert.match(dashboard, /station_unavailable: !station\.can_start/);
  assert.match(dashboard, /if \(item\.station_unavailable\) return \{ text: "Tidak dapat digunakan"/);
  assert.match(stationDetail, /!station\.can_start && portState\.text === 'Tersedia'[\s\S]*?Tidak dapat digunakan/);
});
