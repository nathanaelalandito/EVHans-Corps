import assert from 'node:assert/strict';
import test from 'node:test';
import {
  NO_STATION_ASSIGNMENT_CODE,
  NO_STATION_ASSIGNMENT_HINT,
  isNoStationAssignmentError,
  operatorErrorDetail,
  operatorErrorTitle,
} from '../src/utils/operatorError.js';

const unassignedError = {
  response: { data: { code: NO_STATION_ASSIGNMENT_CODE, message: 'Akun operator belum ditugaskan ke stasiun manapun.' } },
};

const unassignedErrorByMessageOnly = {
  response: { data: { message: 'Akun operator belum ditugaskan ke station manapun.' } },
};

const connectionError = {
  response: { data: { message: 'Internal server error' } },
};

test('operator without station assignment is detected by backend code', () => {
  assert.equal(isNoStationAssignmentError(unassignedError), true);
  assert.equal(isNoStationAssignmentError(unassignedErrorByMessageOnly), true);
});

test('heading and detail adapt instead of showing the generic sync message', () => {
  assert.equal(operatorErrorTitle(true), 'Belum ada penugasan station');
  assert.equal(
    operatorErrorDetail(true, 'Akun operator belum ditugaskan ke stasiun manapun.'),
    `Akun operator belum ditugaskan ke stasiun manapun. ${NO_STATION_ASSIGNMENT_HINT}`,
  );
});

test('other failures keep the generic sync heading and raw message', () => {
  assert.equal(isNoStationAssignmentError(connectionError), false);
  assert.equal(isNoStationAssignmentError(undefined), false);
  assert.equal(operatorErrorTitle(false), 'Data tidak tersinkron');
  assert.equal(operatorErrorDetail(false, 'Internal server error'), 'Internal server error');
});
