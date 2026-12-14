import assert from 'node:assert/strict';
import test from 'node:test';
import { isValidVehiclePlate } from '../src/utils/vehiclePlate.js';

test('vehicle plate must include letters after its number block', () => {
  assert.equal(isValidVehiclePlate('AB 1234'), false);
  assert.equal(isValidVehiclePlate('AB 1234 CD'), true);
  assert.equal(isValidVehiclePlate('B 1234 EV'), true);
  assert.equal(isValidVehiclePlate('B1234E'), true);
  assert.equal(isValidVehiclePlate('1234 EV'), false);
  assert.equal(isValidVehiclePlate('ABC 1234 EV'), false);
});
