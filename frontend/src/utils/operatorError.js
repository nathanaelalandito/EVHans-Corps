/** Kode error backend untuk akun Operator yang belum memiliki station tugasan. */
export const NO_STATION_ASSIGNMENT_CODE = 'no_station_assignment';

/** Panduan singkat ketika Operator belum ditugaskan ke station manapun. */
export const NO_STATION_ASSIGNMENT_HINT =
    'Hubungi Admin agar akun Anda ditugaskan ke salah satu station.';

const NO_STATION_ASSIGNMENT_PATTERN = /belum ditugaskan ke (stasiun|station) manapun/i;

/** Memeriksa apakah galat berasal dari Operator yang belum ditugaskan ke station manapun. */
export function isNoStationAssignmentError(error) {
    const data = error?.response?.data;
    if (data?.code === NO_STATION_ASSIGNMENT_CODE) {
        return true;
    }
    return NO_STATION_ASSIGNMENT_PATTERN.test(String(data?.message ?? ''));
}

/** Judul panel kesalahan operator yang menyesuaikan penyebab, bukan selalu "Data tidak tersinkron". */
export function operatorErrorTitle(isUnassigned, fallback = 'Data tidak tersinkron') {
    return isUnassigned ? 'Belum ada penugasan station' : fallback;
}

/** Detail panel kesalahan: pesan backend plus panduan untuk kasus Operator belum ditugaskan. */
export function operatorErrorDetail(isUnassigned, message) {
    return isUnassigned ? `${message} ${NO_STATION_ASSIGNMENT_HINT}` : message;
}
