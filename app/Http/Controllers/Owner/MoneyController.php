<?php

namespace App\Http\Controllers\Owner;

use App\Actions\Payments\PayCommission;
use App\Enums\CommissionStatus;
use App\Enums\PayoutStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Owner\PayoutAccountRequest;
use App\Models\Commission;
use App\Notifications\OwnerMoneyUpdate;
use App\Services\Stripe\StripeException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Owner: payouts they receive, commission they pay, and their payout account. */
class MoneyController extends Controller
{
    public function index(Request $request): View
    {
        $owner = $request->user();

        return view('owner.money.index', [
            'account' => $owner->payoutAccount,
            'owed' => $owner->commissions()->unpaid()->with('booking')->orderBy('due_on')->get(),
            'settled' => $owner->commissions()->where('status', '!=', CommissionStatus::Unpaid)->with('booking')->latest('id')->limit(20)->get(),
            'payouts' => $owner->payouts()->with('booking')->latest('release_on')->latest('id')->paginate(20),
            'coming' => $owner->payouts()->whereIn('status', [PayoutStatus::OnHold, PayoutStatus::Ready])->sum('amount'),
            'received' => $owner->payouts()->where('status', PayoutStatus::Paid)->sum('amount'),
        ]);
    }

    public function updateAccount(PayoutAccountRequest $request): RedirectResponse
    {
        $owner = $request->user();
        $account = $owner->payoutAccount()->firstOrNew();
        $isNew = ! $account->exists;
        $account->fill(['bank_name' => null, 'branch' => null, 'routing_number' => null, ...$request->validated()]);

        if ($account->isDirty()) {
            $account->save();
            // If someone else got into the account, the real owner hears about it.
            $isNew || rescue(fn () => $owner->notify(new OwnerMoneyUpdate('Your payout account was changed', [
                'Your payouts now go to: '.$account->summary().'.',
                "If you didn't change this, change your password and contact us at once.",
            ])));
        }

        return $this->back()->with('status', 'Payout account saved.');
    }

    public function pay(Request $request, Commission $commission, PayCommission $action): RedirectResponse
    {
        $this->authorizeOwner($request, $commission);

        try {
            $url = $action->start($commission);
        } catch (StripeException $e) {
            report($e);

            return $this->back()->with('error', 'We could not open the payment page right now. Please try again in a few minutes.');
        }

        return $url ? redirect()->away($url) : $this->back()->with('status', 'This commission is already settled.');
    }

    /** Back from Stripe. Coming here proves nothing; check() asks Stripe what happened. */
    public function return(Request $request, Commission $commission, PayCommission $action): RedirectResponse
    {
        $this->authorizeOwner($request, $commission);

        try {
            $action->check($commission);
        } catch (StripeException $e) {
            report($e); // commissions:process asks again in a few minutes

            return $this->back()->with('status', 'We are checking your payment. Please look here again in a few minutes.');
        }

        return $commission->refresh()->status === CommissionStatus::Paid
            ? $this->back()->with('status', 'Commission paid. Thank you!')
            : $this->back();
    }

    private function authorizeOwner(Request $request, Commission $commission): void
    {
        abort_unless($commission->owner_id === $request->user()->id, 403);
    }

    private function back(): RedirectResponse
    {
        return redirect()->route('owner.money.index');
    }
}
