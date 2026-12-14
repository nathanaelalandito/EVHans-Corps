import axios from 'axios';

// Ganti sesuai alamat backend Laravel kamu kalau berbeda.
export const API_BASE_URL = 'http://127.0.0.1:8000/api';
export const AUTH_EXPIRED_EVENT = 'evchargehub:auth-expired';
let explicitLogoutInProgress = false;

/** Menandai logout disengaja agar request bersamaan tidak dianggap sesi kedaluwarsa. */
export function setExplicitLogoutInProgress(value) {
    explicitLogoutInProgress = Boolean(value);
}

/** Instance HTTP bersama untuk API Laravel, termasuk format respons JSON. */
const api = axios.create({
    baseURL: API_BASE_URL,
    headers: { Accept: 'application/json' },
});

// Selipkan token Sanctum (kalau ada) ke setiap request.
/** Menambahkan token lokal ke header setiap request yang memerlukan autentikasi. */
api.interceptors.request.use((config) => {
    const token = localStorage.getItem('ev_token');
    if (token) {
        config.headers.Authorization = `Bearer ${token}`;
    }
    // Station aktif dikirim secara konsisten untuk seluruh modul Operator.
    // Backend tetap memvalidasi bahwa station ini termasuk penugasan operator.
    const activeStationId = localStorage.getItem('ev_active_station_id');
    if (activeStationId) {
        config.headers['X-Station-Id'] = activeStationId;
    }
    return config;
});

// A 401 from an authenticated request means its saved session expired. Login 401s
// are credential errors and should stay on the login screen without expiring a session.
/** Membersihkan sesi browser jika backend menyatakan token tidak lagi sah. */
api.interceptors.response.use(
    (response) => response,
    (error) => {
        const requestUrl = error.config?.url?.split('?')[0].replace(/\/+$/, '');
        const isLoginRequest = requestUrl?.endsWith('/login');
        const requestHeaders = error.config?.headers;
        const authorization = requestHeaders?.Authorization
            ?? requestHeaders?.authorization
            ?? requestHeaders?.get?.('Authorization');

        const requestToken = authorization?.replace(/^Bearer\s+/i, '');
        const currentToken = localStorage.getItem('ev_token');
        if (error.response && error.response.status === 401 && authorization && !isLoginRequest && !error.config?.suppressAuthExpired && !explicitLogoutInProgress && requestToken === currentToken) {
            localStorage.removeItem('ev_token');
            localStorage.removeItem('ev_user');
            window.dispatchEvent(new Event(AUTH_EXPIRED_EVENT));
        }
        // Backend mati / tidak terjangkau: beri pesan yang ramah, bukan error teknis.
        if (!error.response) {
            error.response = {
                data: { message: 'Layanan sedang tidak tersedia. Coba lagi beberapa saat.' },
            };
        }
        return Promise.reject(error);
    }
);

export default api;
