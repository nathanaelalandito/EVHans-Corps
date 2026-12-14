/** Membuat label referensi yang menjelaskan objek terkait notifikasi. */
export function formatNotificationReference(notification) {
    const transactionId = String(notification?.id_transaksi ?? '').trim();
    if (transactionId) return `ID Transaksi: ${transactionId}`;

    const entityId = String(notification?.id_entitas ?? '').trim();

    if (entityId) {
        switch (notification?.tipe_entitas) {
            case 'charging_session':
                break;
            case 'topup':
                return `ID Top Up: ${entityId}`;
            case 'charger':
                return `ID Charger: ${entityId}`;
            case 'location':
                return `ID Station: ${entityId}`;
            case 'user':
                return `ID Pengguna: ${entityId}`;
            default:
                return `ID Referensi: ${entityId}`;
        }
    }

    const notificationId = String(notification?.id_notifikasi ?? '').trim();
    return notificationId ? `ID Notifikasi: ${notificationId}` : null;
}
