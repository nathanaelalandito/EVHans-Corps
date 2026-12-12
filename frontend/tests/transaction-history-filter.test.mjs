import assert from 'node:assert/strict';
import test from 'node:test';
import { transactionKind, transactionStatusGroup } from '../src/utils/transactionHistory.js';

test('history kind filter separates Top Up income from charging expense', () => {
  assert.equal(transactionKind({ jenis_pembayaran: 'topup' }), 'income');
  assert.equal(transactionKind({ jenis_pembayaran: 'charging' }), 'expense');
  assert.equal(transactionKind({ energi_kwh: null }), 'income');
});

test('history status filter treats failed session as failed despite successful settlement', () => {
  assert.equal(transactionStatusGroup({ status: 'Selesai', status_pembayaran: 'Sukses' }), 'successful');
  assert.equal(transactionStatusGroup({ status: 'Gagal', status_pembayaran: 'Sukses' }), 'failed');
  assert.equal(transactionStatusGroup({ status: 'Terhenti', status_pembayaran: 'Sukses' }), 'failed');
  assert.equal(transactionStatusGroup({ status: 'Pending', status_pembayaran: 'Pending' }), 'processing');
});
