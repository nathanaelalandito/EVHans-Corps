export const VEHICLE_PLATE_PATTERN = '^[A-Za-z]{1,2}\\s*[0-9]{1,4}\\s*[A-Za-z]{1,3}$';
export const VEHICLE_PLATE_MESSAGE = 'Nomor polisi wajib berisi 1–2 huruf, 1–4 angka, dan 1–3 huruf belakang (contoh: B 1234 EV).';

export function normalizeVehiclePlate(value) {
  return String(value ?? '').replace(/\s+/g, '').toUpperCase();
}

export function isValidVehiclePlate(value) {
  return /^[A-Z]{1,2}[0-9]{1,4}[A-Z]{1,3}$/.test(normalizeVehiclePlate(value));
}
