<?php

namespace App\Http\Controllers\Owner;

use App\Enums\LeadStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\LeadRequest;
use App\Models\Lead;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Customers who wrote to the owner but haven't booked. */
class LeadController extends Controller
{
    public function index(Request $request): View
    {
        $mine = fn () => Lead::forOwner($request->user());
        $tabs = [
            'open' => fn () => $mine()->open(),
            'due' => fn () => $mine()->followUpDue(),
            'converted' => fn () => $mine()->where('status', LeadStatus::Converted),
            'lost' => fn () => $mine()->where('status', LeadStatus::Lost),
        ];
        $tab = is_string($request->query('tab')) && isset($tabs[$request->query('tab')]) ? $request->query('tab') : 'open';

        return view('owner.leads.index', [
            'tab' => $tab,
            'counts' => array_map(fn ($query) => $query()->count(), $tabs),
            'leads' => $tabs[$tab]()->with(['conversation.customer', 'conversation.venue', 'conversation.latestMessage'])
                ->orderByRaw('follow_up_on is null')->orderBy('follow_up_on')->latest('id')->paginate(20)->withQueryString(),
        ]);
    }

    public function show(Request $request, Lead $lead): View
    {
        $this->authorizeOwner($request, $lead);
        $lead->load(['conversation.customer', 'conversation.venue', 'conversation.latestMessage', 'notes.author']);

        return view('owner.leads.show', compact('lead'));
    }

    public function update(LeadRequest $request, Lead $lead): RedirectResponse
    {
        $this->authorizeOwner($request, $lead);
        $request->apply($lead);

        return redirect()->route('owner.leads.show', $lead)->with('status', 'Lead saved.');
    }

    public function note(Request $request, Lead $lead): RedirectResponse
    {
        $this->authorizeOwner($request, $lead);
        $body = $request->validate(['note' => ['required', 'string', 'max:2000']])['note'];
        $lead->notes()->create(['user_id' => $request->user()->id, 'body' => $body]);

        return redirect()->route('owner.leads.show', $lead)->with('status', 'Note added.');
    }

    private function authorizeOwner(Request $request, Lead $lead): void
    {
        abort_unless($lead->conversation->venue->owner_id === $request->user()->id, 403);
    }
}
