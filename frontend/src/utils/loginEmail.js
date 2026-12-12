/** Mengembalikan pesan khusus bila email login terisi dengan format yang tidak valid. */
export function loginEmailError(email) {
    const value = String(email ?? '').trim();
    if (!value) return '';

    return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)
        ? ''
        : 'Format email salah. Gunakan format nama@email.com.';
}
