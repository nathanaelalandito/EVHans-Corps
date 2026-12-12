<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Notifikasi;
use App\Models\Payment;
use App\Models\Topup;
use App\Models\ChargingSession;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    /** Mengambil notifikasi penghentian Operator khusus sesi milik Driver ini. */
    public function operatorStoppedSession(Request $request, ChargingSession $session)
    {
        if ($session->id_user !== $request->user()->id_user) {
            abort(404);
        }

        $notification = Notifikasi::where('id_user', $request->user()->id_user)
            ->where('tipe', 'charging_dihentikan_operator')
            ->where('tipe_entitas', 'charging_session')
            ->where('id_entitas', (string) $session->id_session)
            ->first();

        return response()->json(['data' => $notification]);
    }

    public function index(Request $request)
    {
        $notifications = Notifikasi::where('id_user', $request->user()->id_user)
            ->latest('created_at')
            ->paginate(20);

        $items = $notifications->getCollection();
        $sessionIds = $items->where('tipe_entitas', 'charging_session')
            ->pluck('id_entitas')->filter()->unique()->values();
        $sessionPayments = Payment::whereIn('id_session', $sessionIds)
            ->get(['id_payment', 'id_session'])
            ->mapWithKeys(fn (Payment $payment) => [(string) $payment->id_session => $this->invoiceId($payment->id_payment)]);

        $topupIds = $items->where('tipe_entitas', 'topup')
            ->pluck('id_entitas')->filter()->unique()->values();
        $topups = Topup::whereIn('id_topup', $topupIds)
            ->get(['id_topup', 'id_payment', 'referensi'])
            ->keyBy(fn (Topup $topup) => (string) $topup->id_topup);

        $items->each(function (Notifikasi $notification) use ($sessionPayments, $topups): void {
            $entityId = (string) $notification->id_entitas;
            $transactionId = match ($notification->tipe_entitas) {
                'charging_session' => $sessionPayments->get($entityId),
                'topup' => ($topup = $topups->get($entityId))
                    ? ($topup->id_payment ? $this->invoiceId($topup->id_payment) : $topup->referensi)
                    : null,
                default => null,
            };

            $notification->setAttribute('id_transaksi', $transactionId);
        });

        return response()->json(['data' => $notifications]);
    }

    private function invoiceId($paymentId): string
    {
        return 'INV-'.str_pad((string) $paymentId, 6, '0', STR_PAD_LEFT);
    }

    public function unreadCount(Request $request)
    {
        $count = Notifikasi::where('id_user', $request->user()->id_user)
            ->whereNull('dibaca_pada')
            ->count();

        return response()->json(['data' => ['unread' => $count]]);
    }

    public function markRead(Request $request, Notifikasi $notification)
    {
        if ($notification->id_user !== $request->user()->id_user) {
            abort(404);
        }

        $notification->update(['dibaca_pada' => now()]);

        return response()->json(['data' => $notification->fresh()]);
    }

    public function markAllRead(Request $request)
    {
        Notifikasi::where('id_user', $request->user()->id_user)
            ->whereNull('dibaca_pada')
            ->update(['dibaca_pada' => now()]);

        return response()->json(['message' => 'Semua notifikasi ditandai dibaca.']);
    }
}
