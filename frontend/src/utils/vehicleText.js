/** Karakter yang diizinkan pada merek dan model kendaraan: huruf, angka, dan spasi. */
const VEHICLE_TEXT_PATTERN = /^[A-Za-z0-9 ]*$/;

/** Pesan validasi merek/model kendaraan dalam Bahasa Indonesia. */
export const VEHICLE_TEXT_MESSAGE = 'Merek dan model kendaraan hanya boleh berisi huruf dan angka.';

/** Menghapus karakter terlarang (simbol, tanda baca) selama diketik agar input tetap bersih. */
export function sanitizeVehicleText(value) {
    return String(value ?? '').replace(/[^A-Za-z0-9 ]/g, '');
}

/** Memastikan nilai merek/model tidak kosong dan hanya berisi huruf, angka, dan spasi. */
export function isVehicleTextValid(value) {
    const text = String(value ?? '').trim();
    return text.length > 0 && VEHICLE_TEXT_PATTERN.test(text);
}
