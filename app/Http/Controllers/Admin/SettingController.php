<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\PlatformSetting;
use App\Models\RefundPolicyRule;
use App\Models\Venue;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Platform rules. Bookings keep the prices, commission and refund policy they were made with. */
class SettingController extends Controller
{
    public function edit(): View
    {
        return view('admin.settings.edit', [
            'settings' => Settings::all(),
            'rules' => RefundPolicyRule::active()->get(),
            'venues' => Venue::orderBy('name')->pluck('name', 'id'),
            'overrides' => Venue::whereNotNull('commission_rate_override')->with('owner')->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'commission_rate' => ['required', 'numeric', 'decimal:0,2', 'between:0,100'],
            'commission_due_days_after_event' => ['required', 'integer', 'between:0,365'],
            'owner_response_hours' => ['required', 'integer', 'between:1,168'],
            'payment_window_hours' => ['required', 'integer', 'between:1,168'],
            'weekend_days' => ['required', 'array', 'max:6'],
            'weekend_days.*' => ['integer', 'between:0,6', 'distinct'],
            'payout_release_trigger' => ['required', 'in:after_event,on_confirmation'],
            'payout_release_days_after_event' => ['sometimes', 'required', 'integer', 'between:0,90'],
            'support_email' => ['required', 'email', 'max:255'],
        ], ['weekend_days.required' => 'Choose at least one weekend day.']);
        $data['weekend_days'] = collect($data['weekend_days'])->map(fn ($day) => (int) $day)->sort()->values()->all();

        if ($changes = PlatformSetting::store($data, $request->user())) {
            ActivityLog::record('settings.updated', null, $changes);
        }

        return $this->back()->with('status', $changes ? 'Platform rules saved.' : 'Nothing was changed.');
    }

    public function refundPolicy(Request $request): RedirectResponse
    {
        $rules = $request->validate([
            'rules' => ['required', 'array', 'max:10'],
            'rules.*' => ['array'],
            'rules.*.days' => ['required', 'integer', 'between:0,365', 'distinct'],
            'rules.*.percent' => ['required', 'numeric', 'decimal:0,2', 'between:0,100'],
        ], [
            'rules.*.days.required' => 'Enter the days.', 'rules.*.days.distinct' => 'Each number of days can be used once.', 'rules.*.percent.required' => 'Enter the refund.',
        ], ['rules.*.days' => 'number of days', 'rules.*.percent' => 'refund'])['rules'];

        $percents = collect($rules)->mapWithKeys(fn (array $rule) => [(int) $rule['days'] => (float) $rule['percent']])->sortKeysDesc();
        if ($percents->values()->all() !== $percents->values()->sortDesc()->values()->all()) {
            return $this->back()->withInput()->withErrors(['rules' => 'Cancelling later can\'t give a higher refund than cancelling earlier.']);
        }
        RefundPolicyRule::replaceAll($percents->all());
        ActivityLog::record('refund_policy.updated', null, ['rules' => RefundPolicyRule::active()->get()->map->sentence()->all()]);

        return $this->back()->with('status', 'Refund policy saved. It applies to bookings made from now on.');
    }

    /** A venue's own commission; an empty rate goes back to the platform's. */
    public function venueCommission(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'venue_id' => ['required', Rule::exists('venues', 'id')->whereNull('deleted_at')],
            'rate' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,100'],
        ], ['venue_id.required' => 'Choose a venue.']);

        $venue = Venue::findOrFail($data['venue_id']);
        $old = $venue->commission_rate_override;
        $venue->forceFill(['commission_rate_override' => $data['rate'] ?? null])->save();
        ActivityLog::record('venue.commission_changed', $venue, ['venue' => $venue->name, 'from' => $old ?? 'platform rate', 'to' => $venue->commission_rate_override ?? 'platform rate']);

        return $this->back()->with('status', $venue->name.' now pays '.(float) $venue->commissionRate().'% commission on new bookings.');
    }

    private function back(): RedirectResponse
    {
        return redirect()->route('admin.settings.edit');
    }
}
