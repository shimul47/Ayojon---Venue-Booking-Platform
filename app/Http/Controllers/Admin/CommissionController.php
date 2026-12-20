<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Payments\PayCommission;
use App\Enums\CommissionStatus;
use App\Enums\TransferMethod;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Commission;
use App\Services\Stripe\StripeException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Commission owners owe us: record offline payments, or waive it. */
class CommissionController extends Controller
{
    public function index(Request $request): View
    {
        $tabs = [
            'overdue' => fn () => Commission::overdue(),
            'unpaid' => fn () => Commission::unpaid(),
            'settled' => fn () => Commission::where('status', '!=', CommissionStatus::Unpaid),
        ];
        $tab = is_string($request->query('tab')) && isset($tabs[$request->query('tab')]) ? $request->query('tab') : 'overdue';

        return view('admin.commissions.index', [
            'tab' => $tab,
            'commissions' => $tabs[$tab]()->with(['booking.venue', 'owner.ownerProfile'])
                ->orderBy('due_on', $tab === 'settled' ? 'desc' : 'asc')->orderBy('id')->paginate(20)->withQueryString(),
            'counts' => array_map(fn ($query) => $query()->count(), $tabs),
            'totals' => array_map(fn ($query) => $query()->sum('amount'), $tabs),
        ]);
    }

    public function show(Commission $commission): View
    {
        $commission->load(['booking.venue', 'booking.space', 'booking.slot', 'owner.ownerProfile', 'recordedBy']);

        return view('admin.commissions.show', compact('commission'));
    }

    /** The owner paid outside the website. */
    public function paid(Request $request, Commission $commission, PayCommission $action): RedirectResponse
    {
        $data = $request->validate([
            'method' => ['required', Rule::enum(TransferMethod::class)],
            'transaction_id' => ['required', 'string', 'min:4', 'max:100'],
        ]);

        return $this->settle($commission, $action, CommissionStatus::Paid, [...$data, 'recorded_by' => $request->user()->id, 'paid_at' => now()]);
    }

    public function waive(Request $request, Commission $commission, PayCommission $action): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:5', 'max:255']], ['note.required' => 'Write a reason for the owner.']);

        return $this->settle($commission, $action, CommissionStatus::Waived, [...$data, 'recorded_by' => $request->user()->id]);
    }

    private function settle(Commission $commission, PayCommission $action, CommissionStatus $status, array $details): RedirectResponse
    {
        $page = redirect()->route('admin.commissions.show', $commission);
        try {
            $action->close($commission); // so the owner can't also pay online
        } catch (StripeException $e) {
            report($e);

            return $page->with('error', 'We could not check if the owner is paying online right now, so nothing was saved. Please try again in a few minutes.');
        }

        if (! $commission->settle($status, $details)) {
            return $page->with('error', 'This commission was settled in the meantime. Please check it again.');
        }
        ActivityLog::record('commission.'.$status->value, $commission, array_diff_key($details, ['recorded_by' => 1, 'paid_at' => 1]));

        return $page->with('status', $status === CommissionStatus::Paid ? 'Payment recorded.' : 'Commission waived.');
    }
}
