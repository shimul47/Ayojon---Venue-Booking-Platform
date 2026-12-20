<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Conversation;
use App\Models\Venue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Chat between customers and venue owners. Both use these pages; the views pick the right layout. */
class MessageController extends Controller
{
    private const PER_PAGE = 50;

    public function index(Request $request): View
    {
        $user = $request->user();

        return view('messages.index', [
            'isOwner' => $user->isOwner(),
            'conversations' => Conversation::for($user)->withUnread($user)->whereNotNull('last_message_at')
                ->with(['venue.owner.ownerProfile', 'customer', 'latestMessage'])
                ->latest('last_message_at')->latest('id')->paginate(20),
        ]);
    }

    /** The page, or with ?after= (resources/js/ui/chat.js) only the messages that are new since then. */
    public function show(Request $request, Conversation $conversation): View|JsonResponse
    {
        $this->authorizeMember($request, $conversation);
        if ($request->has('after')) {
            $messages = $conversation->messages()->where('id', '>', $request->integer('after'))->with('booking')->orderBy('id')->limit(100)->get();
            $this->markRead($request, $conversation, $messages);

            return response()->json([
                'html' => view('messages._messages', ['messages' => $messages, 'isOwner' => $request->user()->isOwner(), 'seen' => $request->integer('after')])->render(),
                'last' => $messages->last()?->id,
            ])->header('Cache-Control', 'no-store');
        }

        return $this->page($request, $conversation, $request->integer('booking') ?: null);
    }

    /** From resources/js/ui/chat.js the answer is JSON: it stays on the page and fetches the new message itself. */
    public function reply(Request $request, Conversation $conversation): RedirectResponse|JsonResponse
    {
        $this->authorizeMember($request, $conversation);

        $redirect = $this->send($request, $conversation);

        return $request->expectsJson() ? response()->json(['sent' => true], 201) : $redirect;
    }

    /** Customer, from the venue page or one of their bookings there. */
    public function startAsCustomer(Request $request, Venue $venue): View|RedirectResponse
    {
        return $this->open($request, $this->forCustomer($request, $venue));
    }

    public function sendAsCustomer(Request $request, Venue $venue): RedirectResponse
    {
        return $this->send($request, $this->forCustomer($request, $venue));
    }

    /** Owner, from a booking: that customer may not have written yet. */
    public function startAsOwner(Request $request, Booking $booking): View|RedirectResponse
    {
        return $this->open($request, $this->forOwner($request, $booking), $booking->id);
    }

    public function sendAsOwner(Request $request, Booking $booking): RedirectResponse
    {
        return $this->send($request, $this->forOwner($request, $booking));
    }

    private function forCustomer(Request $request, Venue $venue): Conversation
    {
        $conversation = Conversation::between($venue, $request->user());
        abort_unless($conversation->exists || $venue->isPubliclyVisible() || $conversation->bookings()->exists(), 404);

        return $conversation;
    }

    private function forOwner(Request $request, Booking $booking): Conversation
    {
        abort_unless($booking->venue->owner_id === $request->user()->id, 403);

        return Conversation::between($booking->venue, $booking->customer);
    }

    private function open(Request $request, Conversation $conversation, ?int $bookingId = null): View|RedirectResponse
    {
        $bookingId ??= $request->integer('booking') ?: null;

        return $conversation->exists
            ? redirect()->route('messages.show', array_filter(['conversation' => $conversation, 'booking' => $bookingId]))
            : $this->page($request, $conversation, $bookingId);
    }

    private function page(Request $request, Conversation $conversation, ?int $bookingId): View
    {
        $before = $request->integer('before');
        $messages = $conversation->exists
            ? $conversation->messages()->when($before, fn ($q) => $q->where('id', '<', $before))->with('booking')
                ->latest('id')->limit(self::PER_PAGE + 1)->get()
            : collect();
        $hasOlder = $messages->count() > self::PER_PAGE;
        $messages = $messages->take(self::PER_PAGE)->reverse()->values();
        $seen = (int) ($request->user()->isOwner() ? $conversation->owner_read_id : $conversation->customer_read_id);
        $before || $this->markRead($request, $conversation, $messages);
        $conversation->load(['venue.owner.ownerProfile', 'customer', 'lead']);

        return view('messages.show', [
            'conversation' => $conversation,
            'messages' => $messages,
            'seen' => $before ? PHP_INT_MAX : $seen,
            'older' => $hasOlder ? $messages->first()->id : null,
            'before' => $before,
            'isOwner' => $request->user()->isOwner(),
            'bookings' => $conversation->bookings()->with('space')->limit(20)->get(),
            'bookingId' => $bookingId,
            'action' => match (true) {
                $conversation->exists => route('messages.reply', $conversation),
                $request->user()->isOwner() => route('owner.bookings.message', $request->route('booking')),
                default => route('messages.start', $conversation->venue),
            },
        ]);
    }

    private function send(Request $request, Conversation $conversation): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'booking_id' => ['nullable', 'integer', Rule::exists('bookings', 'id')->where('user_id', $conversation->customer_id)->where('venue_id', $conversation->venue_id)],
        ], ['body.required' => 'Write a message.']);

        $message = $conversation->send($request->user(), $data['body'], isset($data['booking_id']) ? Booking::find($data['booking_id']) : null);

        return redirect()->route('messages.show', $message->conversation_id);
    }

    private function markRead(Request $request, Conversation $conversation, $messages): void
    {
        if ($messages->isNotEmpty()) {
            $conversation->markRead($request->user(), $messages->last()->id);
        }
    }

    private function authorizeMember(Request $request, Conversation $conversation): void
    {
        $id = $request->user()->id;
        abort_unless($conversation->customer_id === $id || $conversation->venue->owner_id === $id, 403);
    }
}
