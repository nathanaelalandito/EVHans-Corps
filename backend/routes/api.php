<?php

use App\Http\Controllers\Api\ChargingSessionController;
use App\Http\Controllers\Api\DompetPinController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\OperationsController;
use App\Http\Controllers\Api\OperatorController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\ProfileDriverController;
use App\Http\Controllers\Api\StationController;
use App\Http\Controllers\Api\TopupController;
use App\Http\Controllers\Api\VehicleController;
use App\Http\Controllers\AuthController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user()->load('profile');
})->middleware('auth:sanctum');

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);
    Route::get('/notifications/sessions/{session}/operator-stop', [NotificationController::class, 'operatorStoppedSession']);
    Route::put('/notifications/{notification}/read', [NotificationController::class, 'markRead']);
    Route::put('/notifications/read-all', [NotificationController::class, 'markAllRead']);
});

// Kelola PIN dompet (semua butuh login via Sanctum)
Route::middleware(['auth:sanctum', 'role:driver'])->prefix('wallet')->group(function () {
    Route::get('/', [DompetPinController::class, 'show']);
    Route::post('/pin', [DompetPinController::class, 'setPin']);
    Route::put('/pin', [DompetPinController::class, 'changePin']);
    Route::post('/pin/verify', [DompetPinController::class, 'verifyPin']);
    Route::post('/pin/reset', [DompetPinController::class, 'resetPin']);
    Route::delete('/pin', [DompetPinController::class, 'disablePin']);
});

Route::middleware(['auth:sanctum', 'role:driver'])->group(function () {
    Route::get('/driver/profile', [ProfileDriverController::class, 'show']);
    Route::put('/driver/profile', [ProfileDriverController::class, 'update']);
});

Route::middleware(['auth:sanctum', 'role:driver'])->group(function () {
    Route::get('/vehicles', [VehicleController::class, 'index']);
    Route::post('/vehicles', [VehicleController::class, 'store']);
    Route::put('/vehicles/{id}', [VehicleController::class, 'update']);
    Route::delete('/vehicles/{id}', [VehicleController::class, 'destroy']);
});
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/stations', [StationController::class, 'index']);
    Route::get('/stations/{id}', [StationController::class, 'show']);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/payments/history', [PaymentController::class, 'history']);
    Route::get('/payments/{payment}', [PaymentController::class, 'show']);
});

Route::middleware(['auth:sanctum', 'role:operator,admin'])->group(function () {
    Route::get('/operations/dashboard', [OperationsController::class, 'dashboard']);
    Route::get('/operations/reports', [OperationsController::class, 'reports']);
    Route::get('/operations/reports/transactions', [OperationsController::class, 'reportTransactions']);
    Route::get('/operations/station-location-search', [OperationsController::class, 'searchStationLocations']);
    Route::post('/operations/stations', [OperationsController::class, 'createStation']);
    Route::post('/operations/stations/{station}/chargers', [OperationsController::class, 'createCharger']);
    Route::post('/operations/chargers/{charger}/ports', [OperationsController::class, 'createPort']);
    Route::put('/operations/stations/{station}', [OperationsController::class, 'updateStation']);
    Route::put('/operations/stations/{station}/operators', [OperationsController::class, 'assignStationOperators']);
    Route::put('/operations/chargers/{charger}', [OperationsController::class, 'updateCharger']);
    Route::put('/operations/ports/{port}', [OperationsController::class, 'updatePort']);
    Route::post('/operations/stations/{station}/tarifs', [OperationsController::class, 'updateTarif']);
    Route::put('/operations/tarifs/{tarif}', [OperationsController::class, 'rescheduleTarif']);
    Route::delete('/operations/tarifs/{tarif}', [OperationsController::class, 'cancelTarif']);
    Route::post('/operations/operators', [OperationsController::class, 'createOperator']);
    Route::put('/operations/operators/{operator}/profile', [OperationsController::class, 'updateOperator']);
    Route::put('/operations/operators/{operator}/station', [OperationsController::class, 'assignOperator']);
    Route::put('/operations/operators/{operator}/status', [OperationsController::class, 'updateOperatorStatus']);
    Route::get('/operations/audit-logs', [OperationsController::class, 'auditLogs']);
    Route::get('/operations/config', [OperationsController::class, 'getSystemConfig']);
    Route::put('/operations/config', [OperationsController::class, 'updateSystemConfig']);
});

Route::middleware(['auth:sanctum', 'role:admin'])->group(function () {
    Route::get('/operations/payment-methods', [OperationsController::class, 'paymentMethods']);
    Route::post('/operations/payment-methods', [OperationsController::class, 'storePaymentMethod']);
    Route::put('/operations/payment-methods/{id}', [OperationsController::class, 'updatePaymentMethod']);
    Route::put('/operations/payment-methods/{id}/status', [OperationsController::class, 'updatePaymentMethodStatus']);

    Route::get('/operations/drivers', [OperationsController::class, 'drivers']);
    Route::get('/operations/drivers/{driver}', [OperationsController::class, 'driver']);
    Route::put('/operations/drivers/{driver}/status', [OperationsController::class, 'updateDriverStatus']);
});

Route::middleware(['auth:sanctum', 'role:driver'])->group(function () {
    Route::get('/charging-sessions/history', [ChargingSessionController::class, 'history']);
    Route::get('/charging-settings', [ChargingSessionController::class, 'settings']);
    Route::get('/charging-sessions/active', [ChargingSessionController::class, 'active']);
    Route::post('/charging-sessions/validate', [ChargingSessionController::class, 'validateCharger']);
    Route::post('/charging-sessions/prepare', [ChargingSessionController::class, 'prepare']);
    Route::post('/charging-sessions/estimate', [ChargingSessionController::class, 'estimate']);
    Route::post('/charging-sessions/start', [ChargingSessionController::class, 'start']);
    Route::get('/charging-sessions/{session}/invoice', [ChargingSessionController::class, 'invoice']);
    Route::post('/charging-sessions/{session}/finish', [ChargingSessionController::class, 'finish']);
    Route::post('/charging-sessions/{session}/stop', [ChargingSessionController::class, 'stop']); // alias finish
    Route::post('/charging-sessions/{session}/interrupt', [ChargingSessionController::class, 'interrupt']);
    Route::post('/charging-sessions/{session}/pause', [ChargingSessionController::class, 'pause']);
    Route::post('/charging-sessions/{session}/resume', [ChargingSessionController::class, 'resume']);
    // Top up checkout (QR / Virtual Account)
    Route::get('/topup/methods', [TopupController::class, 'methods']);
    Route::post('/topup', [TopupController::class, 'store']);
    Route::get('/topup/{reference}', [TopupController::class, 'show']);
    Route::post('/topup/{reference}/simulate-pay', [TopupController::class, 'simulatePay']);
});
Route::middleware(['auth:sanctum', 'role:operator,admin'])->group(function () {
    Route::post('/operator/sessions/{session}/stop', [ChargingSessionController::class, 'stopByOperator']);
});
Route::middleware(['auth:sanctum', 'role:operator,admin'])->group(function () {
    Route::get('/operator/stations', [OperatorController::class, 'getAssignedStations']);
    Route::get('/operator/tarif', [OperatorController::class, 'getActiveTarif']);
    Route::post('/operator/tarif', [OperatorController::class, 'storeTarif']);
    Route::put('/operator/tarif/{tarif}', [OperatorController::class, 'rescheduleTarif']);
    Route::delete('/operator/tarif/{tarif}', [OperatorController::class, 'cancelTarif']);
    Route::get('/operator/dashboard', [OperatorController::class, 'getDashboard']);
    Route::get('/operator/chargers', [OperatorController::class, 'getChargers']);
    Route::post('/operator/storechargers', [OperatorController::class, 'storeCharger']);
    Route::put('/operator/chargers/{id}', [OperatorController::class, 'updateCharger']);
    Route::get('/operator/chargers/{id}', [OperatorController::class, 'getChargerDetail']); // <-- SUDAH DITAMBAHKAN /operator
    Route::post('/operator/charger/{id}/start', [OperatorController::class, 'startCharger']);
    Route::post('/operator/charger/{id}/stop', [OperatorController::class, 'stopCharger']);
    Route::post('/operator/charger/{id}/maintenance', [OperatorController::class, 'maintenanceCharger']);
    Route::delete('/operator/delchargers/{id}', [OperatorController::class, 'destroyCharger']);

    Route::get('/operator/ports', [OperatorController::class, 'getPorts']);
    Route::post('/operator/storeports', [OperatorController::class, 'storePort']);
    Route::put('/operator/ports/{id}', [OperatorController::class, 'updatePort']);
    Route::post('/operator/port/{id}/start', [OperatorController::class, 'startPort']);
    Route::post('/operator/port/{id}/stop', [OperatorController::class, 'stopPort']);
    Route::post('/operator/port/{id}/reboot', [OperatorController::class, 'rebootPort']);
    Route::delete('/operator/delports/{id}', [OperatorController::class, 'destroyPort']);
    Route::get('/operator/reports', [OperatorController::class, 'getOperationalReports']);
    Route::get('/operator/profile', [OperatorController::class, 'getProfile']);
    Route::put('/operator/profile', [OperatorController::class, 'updateProfile']);

    Route::get('/operator/notifications', [OperatorController::class, 'getNotifications']);
    Route::post('/operator/malfunction/{idCharger}/{idLog}/accept', [OperatorController::class, 'handleMalfunctionAction']);
    Route::post('/operator/malfunction/{idCharger}/{idLog}/resolve', [OperatorController::class, 'resolveMalfunctionAction']);
});
