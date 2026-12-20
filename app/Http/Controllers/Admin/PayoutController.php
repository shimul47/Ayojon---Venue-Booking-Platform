<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PayoutStatus;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Payout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Admins transfer the down payments, less the commission we keep, to the owners by hand and record it here. */
class PayoutController extends Controller
{
    private const CHANGED = 'Something changed in the meantime, so nothing was saved. Please check the payout again.';

    public function index(Request $request): View
    {
        $tab = PayoutStatus::tryFrom((string) ($request->string('tab'))) ?? PayoutStatus::Ready;

        return view('admin.payouts.index', [
            'tab' => $tab,
            'payouts' => Payout::where('status', $tab)->with(['booking.venue', 'owner.ownerProfile', 'owner.payoutAccount'])
                ->orderBy('release_on', $tab->isDone() ? 'desc' : 'asc')->orderBy('id')->paginate(20)->withQueryString(),
            'counts' => Payout::selectRaw('status, count(*) as total, sum(amount) as amount')->groupBy('status')->toBase()->get()->keyBy('status'),
        ]);
    }

    public function show(Payout $payout): View
    {
        $payout->load(['booking.venue', 'booking.space', 'booking.slot', 'booking.payments.refunds', 'booking.commission', 'owner.ownerProfile', 'owner.payoutAccount', 'paidBy']);

        return view('admin.payouts.show', ['payout' => $payout, 'account' => $payout->owner->payoutAccount]);
    }

    public function paid(Request $request, Payout $payout): RedirectResponse
    {
        $data = $request->validate([
            'transaction_id' => ['required', 'string', 'min:4', 'max:100'],
            'account' => ['required', 'string'],
            'expected' => ['required', 'integer'],
        ]);

        if (! $payout->markPaid($request->user(), $data['transaction_id'], $data['account'], (int) $data['expected'])) {
            return $this->back($payout)->with('error', self::CHANGED);
        }
        ActivityLog::record('payout.paid', $payout, ['amount' => $payout->amount, 'transaction_id' => $data['transaction_id']]);

        return $this->back($payout)->with('status', 'Payout marked as paid. The owner was told.');
    }

    /** E.g. the customer got a goodwill refund that the owner should bear, or the commission is given back. 0 cancels the payout. */
    public function adjust(Request $request, Payout $payout): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:'.$payout->booking->down_payment_amount],
            'note' => ['required', 'string', 'min:5', 'max:255'],
            'expected' => ['required', 'integer'],
        ], ['note.required' => 'Write a reason for the owner.', 'amount.max' => 'At most the down payment, '.taka($payout->booking->down_payment_amount).'.']);

        if (! $payout->adjust(to_paisa($data['amount']), (int) $data['expected'], $data['note'])) {
            return $this->back($payout)->with('error', self::CHANGED);
        }
        ActivityLog::record('payout.adjusted', $payout, ['from' => $data['expected'] / 100, 'to' => $data['amount'], 'reason' => $data['note']]);

        return $this->back($payout)->with('status', 'The amount was changed.');
    }

    private function back(Payout $payout): RedirectResponse
    {
        return redirect()->route('admin.payouts.show', $payout);
    }
}
