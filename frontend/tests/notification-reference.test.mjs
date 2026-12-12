import test from 'node:test';
import assert from 'node:assert/strict';
import { formatNotificationReference } from '../src/utils/notificationReference.js';

test('notification reference prefers the invoice transaction ID over the session ID', () => {
    assert.equal(
        formatNotificationReference({ tipe_entitas: 'charging_session', id_entitas: '0012', id_transaksi: 'INV-000045' }),
        'ID Transaksi: INV-000045',
    );
    assert.equal(
        formatNotificationReference({ tipe_entitas: 'topup', id_entitas: '008', id_transaksi: 'EVT20261212-ABC123' }),
        'ID Transaksi: EVT20261212-ABC123',
    );
});

test('notification without a payment record does not present the session ID as a transaction ID', () => {
    assert.equal(
        formatNotificationReference({ tipe_entitas: 'charging_session', id_entitas: '0012', id_notifikasi: '0003' }),
        'ID Notifikasi: 0003',
    );
});

test('non-transaction notifications show their related charger or station ID', () => {
    assert.equal(
        formatNotificationReference({ tipe_entitas: 'charger', id_entitas: '0004' }),
        'ID Charger: 0004',
    );
    assert.equal(
        formatNotificationReference({ tipe_entitas: 'location', id_entitas: '0010' }),
        'ID Station: 0010',
    );
});

test('notifications without an entity ID fall back to the notification ID', () => {
    assert.equal(
        formatNotificationReference({ id_notifikasi: '0009' }),
        'ID Notifikasi: 0009',
    );
    assert.equal(formatNotificationReference({}), null);
});
