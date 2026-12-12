import { lazy, Suspense, useEffect, useState } from 'react';
import { getStoredUser, getStoredToken, logout, USER_UPDATED_EVENT } from './api/auth';
import { AUTH_EXPIRED_EVENT } from './api/client';

const Welcome = lazy(() => import('./Welcome'));
const Registrasi = lazy(() => import('./Registrasi'));
const DriverDashboard = lazy(() => import('./DriverDashboard'));
const DompetDigital = lazy(() => import('./DompetDigital'));
const OperatorAdminDashboard = lazy(() => import('./OperatorAdminDashboard'));
const KelolaKendaraan = lazy(() => import('./KelolaKendaraan'));
const Bantuan = lazy(() => import('./Bantuan'));
const OperatorDashboard = lazy(() => import('./OpsDashboard'));
const ChargerMonitor = lazy(() => import('./ChargerMonitor'));
const OpsReport = lazy(() => import('./OpsReport'));
const ProfilOps = lazy(() => import('./ProfilOps'));
const ChargerDetail = lazy(() => import('./ChargerDetail'));

/** Menentukan layar aktif serta membagikan status autentikasi antar halaman. */
export default function App() {
    const [user, setUser] = useState(getStoredUser);
    const [registrationMessage, setRegistrationMessage] = useState('');
    const [logoutMessage, setLogoutMessage] = useState('');
    const [authExpiredMessage, setAuthExpiredMessage] = useState('');

    // Notifikasi sukses registrasi hilang otomatis setelah 5 detik.
    useEffect(() => {
        if (!registrationMessage) return;
        const timer = window.setTimeout(() => setRegistrationMessage(''), 5000);
        return () => window.clearTimeout(timer);
    }, [registrationMessage]);

    useEffect(() => {
        if (!authExpiredMessage) return undefined;
        const timer = window.setTimeout(() => setAuthExpiredMessage(''), 5000);
        return () => window.clearTimeout(timer);
    }, [authExpiredMessage]);

    useEffect(() => {
        if (!logoutMessage) return undefined;
        const timer = window.setTimeout(() => setLogoutMessage(''), 5000);
        return () => window.clearTimeout(timer);
    }, [logoutMessage]);

    // 1. STATE UNTUK MENYIMPAN DATA CHARGER YANG DIPILIH
    const [selectedCharger, setSelectedCharger] = useState(null);
    const [resumeChargingContext, setResumeChargingContext] = useState(null);

    const [currentPage, setCurrentPage] = useState(() => {
        if (!getStoredToken()) return 'welcome';
        
        const storedUser = getStoredUser() || {};
        const email = storedUser.email || '';
        const peran = storedUser.peran || '';

        if (peran === 'admin' || email.endsWith('@admin.ac.id')) {
            return 'admin-dashboard';
        } else if (peran === 'operator' || email.endsWith('@ops.ac.id')) {
            return 'operator-dashboard';
        } else {
            return 'dashboard';
        }
    });

    useEffect(() => {
        const handleAuthExpired = () => {
            setAuthExpiredMessage('Sesi Anda telah kedaluwarsa. Silakan masuk kembali.');
            setUser(null);
            setCurrentPage('welcome');
            setSelectedCharger(null);
            setResumeChargingContext(null);
        };
        const handleUserUpdated = event => setUser(event.detail);
        window.addEventListener(AUTH_EXPIRED_EVENT, handleAuthExpired);
        window.addEventListener(USER_UPDATED_EVENT, handleUserUpdated);
        return () => {
            window.removeEventListener(AUTH_EXPIRED_EVENT, handleAuthExpired);
            window.removeEventListener(USER_UPDATED_EVENT, handleUserUpdated);
        };
    }, []);

    /** Menyimpan akun hasil login dan mengarahkan pengguna ke dashboard perannya. */
    const handleLoginSuccess = (userData) => {
        setAuthExpiredMessage('');
        setLogoutMessage('');
        setUser(userData);
        setSelectedCharger(null);
        setResumeChargingContext(null);
    
        const email = userData.email || '';
        const peran = userData.peran || '';
    
        if (peran === 'admin' || email.endsWith('@admin.ac.id')) {
            setCurrentPage('admin-dashboard');
        } else if (peran === 'operator' || email.endsWith('@ops.ac.id')) {
            setCurrentPage('operator-dashboard');
        } else {
            setCurrentPage('dashboard');
        }
    };

    const isStaff = ['operator', 'admin'].includes(user?.peran);

    /** Membuka alur Top Up yang mencakup verifikasi PIN Driver. */
    const handleNavigateToWallet = (chargingContext = null) => {
        setResumeChargingContext(chargingContext);
        setCurrentPage('wallet');
    };

    /** Mengembalikan Driver dari alur Top Up ke dashboard. */
    const handleWalletBack = () => {
        setCurrentPage('dashboard');
    };

    /** Mengakhiri sesi API lalu mengembalikan aplikasi ke layar awal. */
    const handleLogout = async () => {
        await logout().catch(() => {});
        setAuthExpiredMessage('');
        setLogoutMessage('Anda telah logout dari akun.');
        setUser(null);
        setCurrentPage('welcome');
        setSelectedCharger(null);
        setResumeChargingContext(null);
    };

    return (
        <Suspense fallback={<div style={{ padding: 24, textAlign: 'center' }}>Memuat halaman...</div>}>
        <div>
            {currentPage === 'welcome' && (
                <Welcome
                    onNavigateToRegister={() => {
                        setRegistrationMessage('');
                        setCurrentPage('register');
                    }}
                    onLoginSuccess={handleLoginSuccess}
                    registrationMessage={registrationMessage}
                    logoutMessage={logoutMessage}
                    authExpiredMessage={authExpiredMessage}
                />
            )}
            {currentPage === 'register' && (
                <Registrasi
                    onBackToWelcome={() => setCurrentPage('welcome')}
                    onRegistrationComplete={() => {
                        setRegistrationMessage('Akun berhasil dibuat. Silakan masuk untuk melanjutkan.');
                        setCurrentPage('welcome');
                    }}
                />
            )}
            {currentPage === 'dashboard' && (
                isStaff ? (
                    <OperatorAdminDashboard user={user} onLogout={handleLogout} />
                ) : (
                    <DriverDashboard
                        user={user}
                        onLogout={handleLogout}
                        onNavigateToVehicles={() => setCurrentPage('vehicles')}
                        onNavigateToHelp={() => setCurrentPage('help')}
                        onNavigateToWalletTopup={handleNavigateToWallet}
                        resumeChargingContext={resumeChargingContext}
                        onResumeChargingHandled={() => setResumeChargingContext(null)}
                    />
                )
            )}
            {currentPage === 'wallet' && !isStaff && (
                <DompetDigital
                    onBack={handleWalletBack}
                />
            )}
            {currentPage === 'vehicles' && (
                <KelolaKendaraan onBack={() => setCurrentPage('dashboard')} />
            )}
            {currentPage === 'help' && (
                <Bantuan onBack={() => setCurrentPage('dashboard')} />
            )}
            {currentPage === 'operator-dashboard' && (
                <OperatorDashboard 
                    user={user}
                    onLogout={handleLogout}
                    onNavigateToCharger={() => setCurrentPage('charger')}
                    onNavigateToOpsReport={() => setCurrentPage('ops-report')}
                    onNavigateToOpsProfil={() => setCurrentPage('profil')}
                />
            )}

            {/* HALAMAN MANAGE CHARGER (GRID) */}
            {currentPage === 'charger' && (
                <ChargerMonitor
                    user={user}
                    onLogout={handleLogout}
                    onNavigateToOpsDash={() => setCurrentPage('operator-dashboard')}
                    onNavigateToOpsReport={() => setCurrentPage('ops-report')}
                    onNavigateToOpsProfil={() => setCurrentPage('profil')}
                    // KIRIM FUNGSI UNTUK PINDAH KE DETAIL CHARGER:
                    onNavigateToDetail={(charger) => {
                        setSelectedCharger(charger);
                        setCurrentPage('chargerdetail');
                    }}
                />
            )}

            {/* HALAMAN DETAIL CHARGER BESERTA TARIF & PORT */}
            {currentPage === 'chargerdetail' && (
                <ChargerDetail
                    user={user}
                    charger={selectedCharger}
                    onBack={() => setCurrentPage('charger')}
                    onLogout={handleLogout}
                    onNavigateToOpsDash={() => setCurrentPage('operator-dashboard')}
                    onNavigateToCharger={() => setCurrentPage('charger')}
                    onNavigateToOpsReport={() => setCurrentPage('ops-report')}
                    onNavigateToOpsProfil={() => setCurrentPage('profil')}
                />
            )}

            {currentPage === 'ops-report' && (
                <OpsReport
                    user={user}
                    onLogout={handleLogout}
                    onNavigateToOpsDash={() => setCurrentPage('operator-dashboard')}
                    onNavigateToCharger={() => setCurrentPage('charger')}
                    onNavigateToOpsProfil={() => setCurrentPage('profil')}
                />
            )}
            {currentPage === 'profil' && (
                <ProfilOps
                    user={user}
                    onLogout={handleLogout}
                    onNavigateToOpsDash={() => setCurrentPage('operator-dashboard')}
                    onNavigateToCharger={() => setCurrentPage('charger')}
                    onNavigateToOpsReport={() => setCurrentPage('ops-report')}
                />
            )}
            {currentPage === 'admin-dashboard' && (
                <OperatorAdminDashboard user={user} onLogout={handleLogout} />
            )}
        </div>
        </Suspense>
    );
}
