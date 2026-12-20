<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Payments\RefundPayment;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Payment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Payments that arrived: refund them, and decide about the ones a booking couldn't take. */
class PaymentController extends Controller
{
    private const CHANGED = 'Something changed in the meantime, so nothing was done. Please check the payment again.';

    public function index(Request $request): View
    {
        $tabs = [
            'attention' => fn () => Payment::where('needs_attention', true),
            'refunds' => fn () => Payment::has('refunds'),
            'all' => fn () => Payment::whereIn('status', [PaymentStatus::Completed, PaymentStatus::Review]),
        ];
        $tab = is_string($request->query('tab')) && isset($tabs[$request->query('tab')]) ? $request->query('tab') : 'attention';
        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';

        $payments = $tabs[$tab]()
            ->when($search !== '', fn ($query) => $query->where(fn ($q) => $q
                ->where('gateway_trx_id', $search)
                ->orWhereHas('booking', fn ($b) => $b->where('booking_code', $search))))
            ->with(['booking.customer', 'booking.venue', 'refunds'])
            ->latest('paid_at')->latest('id')->paginate(20)->withQueryString();

        return view('admin.payments.index', [
            'payments' => $payments,
            'tab' => $tab,
            'search' => $search,
            'counts' => array_map(fn ($query) => $query()->count(), $tabs),
        ]);
    }

    public function show(Payment $payment): View
    {
        abort_unless($payment->status->isSettled(), 404);
        $payment->load(['booking.customer', 'booking.venue.owner', 'booking.space', 'booking.slot', 'refunds.requestedBy']);

        return view('admin.payments.show', ['payment' => $payment, 'left' => $payment->refundablePaisa()]);
    }

    public function refund(Request $request, Payment $payment, RefundPayment $action): RedirectResponse
    {
        $left = $payment->refundablePaisa();
        if ($left === 0) {
            return $this->back($payment)->with('error', 'There is nothing left to refund.');
        }
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:1', 'max:'.($left / 100)],
            'reason' => ['required', 'string', 'min:5', 'max:200'],
            'left' => ['required', 'integer'],
        ], ['reason.required' => 'Write a reason for the customer.', 'amount.max' => 'At most '.taka($left / 100).' can be refunded.']);

        $refund = $action->request($payment, (int) round($data['amount'] * 100), (int) $data['left'], $data['reason'], $request->user());
        if (! $refund) {
            return $this->back($payment)->with('error', self::CHANGED);
        }
        ActivityLog::record('payment.refunded', $payment, ['refund' => $refund->reference, 'amount' => $refund->amount, 'reason' => $refund->reason]);

        return $this->back($payment)->with(...match ($action->trySend($refund)->status) {
            RefundStatus::Succeeded => ['status', taka($refund->amount).' was refunded.'],
            RefundStatus::Pending => ['status', 'The refund is saved. Stripe has not finished it yet; we keep checking automatically.'],
            RefundStatus::Failed => ['error', 'The refund failed: '.$refund->failure_reason],
        });
    }

    /** Cancel a confirmed booking for the customer, e.g. because the venue can't open. Everything goes back. */
    public function cancelBooking(Request $request, Payment $payment, RefundPayment $action): RedirectResponse
    {
        $reason = $request->validate(
            ['cancel_reason' => ['required', 'string', 'min:5', 'max:200']],
            ['cancel_reason.required' => 'Write a reason for the customer and the owner.'],
        )['cancel_reason'];

        $refunded = $action->cancelBooking($payment->booking, $request->user(), $reason, null);
        if ($refunded === null) {
            return $this->back($payment)->with('error', self::CHANGED);
        }
        ActivityLog::record('booking.cancelled', $payment->booking, ['refund' => $refunded / 100, 'reason' => $reason]);

        return $this->back($payment)->with('status', 'The booking is cancelled. The refund of '.taka($refunded / 100).' is listed below.');
    }

    /** Use a payment in review for its booking after all. */
    public function accept(Payment $payment): RedirectResponse
    {
        if (! $payment->acceptForBooking()) {
            return $this->back($payment)->with('error', self::CHANGED);
        }
        ActivityLog::record('payment.accepted', $payment);

        return $this->back($payment)->with('status', 'The booking is confirmed with this payment.');
    }

    public function handled(Request $request, Payment $payment): RedirectResponse
    {
        $note = $request->validate(
            ['note' => ['required', 'string', 'min:5', 'max:255']],
            ['note.required' => 'Write down how it was solved.'],
        )['note'];

        if (! $payment->markHandled()) {
            return $this->back($payment)->with('error', self::CHANGED);
        }
        ActivityLog::record('payment.handled', $payment, ['note' => $note]);

        return $this->back($payment)->with('status', 'Marked as handled.');
    }

    private function back(Payment $payment): RedirectResponse
    {
        return redirect()->route('admin.payments.show', $payment);
    }
}
