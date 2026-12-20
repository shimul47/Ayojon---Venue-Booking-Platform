<?php

namespace App\Http\Controllers\Admin;

use App\Enums\LeadStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\LeadRequest;
use App\Models\ActivityLog;
use App\Models\City;
use App\Models\Lead;
use App\Models\Prospect;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Ayojon's own leads (venue businesses), and a read-only view of the owners' leads. */
class LeadController extends Controller
{
    public function index(Request $request): View
    {
        $tabs = [
            'open' => fn () => Prospect::open(),
            'mine' => fn () => Prospect::open()->where('assigned_to', $request->user()->id),
            'due' => fn () => Prospect::followUpDue(),
            'converted' => fn () => Prospect::where('status', LeadStatus::Converted),
            'lost' => fn () => Prospect::where('status', LeadStatus::Lost),
        ];
        $tab = is_string($request->query('tab')) && isset($tabs[$request->query('tab')]) ? $request->query('tab') : 'open';

        return view('admin.leads.index', [
            'tab' => $tab,
            'counts' => array_map(fn ($query) => $query()->count(), $tabs),
            'prospects' => $tabs[$tab]()->with(['user.ownerProfile', 'city', 'assignee'])
                ->orderByRaw('follow_up_on is null')->orderBy('follow_up_on')->latest('id')->paginate(20)->withQueryString(),
        ]);
    }

    public function create(): View
    {
        return view('admin.leads.create', ['cities' => City::active()->pluck('name', 'id')]);
    }

    /** A business called or wrote to us. */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'business_name' => ['required', 'string', 'max:255'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'required_without:email', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'city_id' => ['nullable', Rule::exists('cities', 'id')->where('is_active', true)],
        ], ['phone.required_without' => 'Enter a phone number or an email address.']);

        $prospect = new Prospect($data);
        $prospect->assigned_to = $request->user()->id;
        $prospect->save();
        ActivityLog::record('prospect.added', $prospect);

        return redirect()->route('admin.leads.show', $prospect)->with('status', 'Lead added and assigned to you.');
    }

    public function show(Prospect $prospect): View
    {
        $prospect->load(['user.ownerProfile', 'user.venues', 'city', 'assignee', 'notes.author']);

        return view('admin.leads.show', ['prospect' => $prospect, 'team' => Prospect::team()->pluck('name', 'id')]);
    }

    public function update(LeadRequest $request, Prospect $prospect): RedirectResponse
    {
        $assignee = $request->validate(['assigned_to' => ['nullable', 'integer', Rule::in(Prospect::team()->pluck('id'))]])['assigned_to'] ?? null;
        $prospect->assigned_to = $assignee;
        $request->apply($prospect);

        return redirect()->route('admin.leads.show', $prospect)->with('status', 'Lead saved.');
    }

    public function note(Request $request, Prospect $prospect): RedirectResponse
    {
        $body = $request->validate(['note' => ['required', 'string', 'max:2000']])['note'];
        $prospect->notes()->create(['user_id' => $request->user()->id, 'body' => $body]);

        return redirect()->route('admin.leads.show', $prospect)->with('status', 'Note added.');
    }

    /** The owners' leads, to see how venues handle their customers. The chats themselves stay private. */
    public function owners(Request $request): View
    {
        $status = LeadStatus::tryFrom((string) $request->string('status'));

        return view('admin.leads.owners', [
            'status' => $status,
            'counts' => Lead::selectRaw('status, count(*) as total')->groupBy('status')->toBase()->pluck('total', 'status'),
            'leads' => Lead::when($status, fn ($q) => $q->where('status', $status))
                ->with(['conversation.customer', 'conversation.venue.owner.ownerProfile', 'notes.author'])->latest('id')->paginate(20)->withQueryString(),
        ]);
    }
}
