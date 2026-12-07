import assert from 'node:assert/strict';
import test from 'node:test';
import { isVehicleTextValid, sanitizeVehicleText, VEHICLE_TEXT_MESSAGE } from '../src/utils/vehicleText.js';

test('vehicle brand and model input drops symbols while typing', () => {
  assert.equal(sanitizeVehicleText('Tesla@#$'), 'Tesla');
  assert.equal(sanitizeVehicleText('Model 3!'), 'Model 3');
  assert.equal(sanitizeVehicleText('Hyundai (Baru)'), 'Hyundai Baru');
  assert.equal(sanitizeVehicleText('Ioniq 5*'), 'Ioniq 5');
  assert.equal(sanitizeVehicleText(null), '');
});

test('letters, numbers and spaces stay untouched', () => {
  assert.equal(sanitizeVehicleText('Hyundai Ioniq 5'), 'Hyundai Ioniq 5');
  assert.equal(sanitizeVehicleText('BMW X5 2024'), 'BMW X5 2024');
  assert.equal(isVehicleTextValid('Hyundai Ioniq 5'), true);
  assert.equal(isVehicleTextValid('B 1234 EV'), true);
});

test('values containing symbols are reported as invalid', () => {
  assert.equal(isVehicleTextValid('Tesla@#$'), false);
  assert.equal(isVehicleTextValid('Model 3!'), false);
  assert.equal(isVehicleTextValid(''), false);
  assert.equal(VEHICLE_TEXT_MESSAGE, 'Merek dan model kendaraan hanya boleh berisi huruf dan angka.');
});
