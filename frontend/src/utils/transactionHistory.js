/** Mengelompokkan arus transaksi untuk filter riwayat Driver. */
export function transactionKind(transaction) {
  const kind = transaction?.jenis_pembayaran
    ?? (transaction?.energi_kwh == null ? 'topup' : 'charging');

  return kind === 'topup' ? 'income' : 'expense';
}

/** Status sesi gagal/terhenti tetap dianggap gagal walau settlement sukses. */
export function transactionStatusGroup(transaction) {
  const sessionStatus = String(transaction?.status ?? '').toLocaleLowerCase('id-ID');
  const paymentStatus = String(transaction?.status_pembayaran ?? '').toLocaleLowerCase('id-ID');
  const statuses = `${sessionStatus} ${paymentStatus}`;

  if (/gagal|terhenti|dibatalkan|failed|cancel/.test(statuses)) return 'failed';
  if (/pending|estimasi|berjalan|diproses/.test(statuses)) return 'processing';
  if (/selesai|sukses|berhasil|success/.test(statuses)) return 'successful';

  return 'processing';
}
