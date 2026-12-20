{{-- Owner: reviews of all their venues, with one public reply each, and reporting. --}}
<x-layouts.owner title="Reviews">
    <h1 class="mb-6 text-2xl font-bold sm:text-3xl">Reviews</h1>

    @if ($venues->isNotEmpty())
        <div class="mb-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($venues as $venue)
                <x-stat :label="$venue->name" :value="'★ '.number_format((float) $venue->avg_rating, 1)" :hint="$venue->review_count.' '.Str::plural('review', $venue->review_count)" />
            @endforeach
        </div>
    @endif

    <x-card>
        <nav class="flex gap-1 overflow-x-auto border-b border-zinc-200 text-sm" aria-label="Reviews">
            @foreach (['all' => 'All', 'unanswered' => 'Without a reply'] as $key => $label)
                <a href="{{ route('owner.reviews.index', ['tab' => $key]) }}" @if ($tab === $key) aria-current="page" @endif
                   class="-mb-px whitespace-nowrap border-b-2 px-3 py-2 {{ $tab === $key ? 'border-zinc-900 font-semibold' : 'border-transparent text-zinc-600 hover:text-zinc-900' }}">{{ $label }} ({{ $counts[$key] }})</a>
            @endforeach
        </nav>

        <div class="divide-y divide-zinc-200">
            @forelse ($reviews as $review)
                <article class="py-5">
                    <x-review :review="$review" with-venue />
                    <p class="mt-2 text-xs text-zinc-500">
                        Booking <a href="{{ route('owner.bookings.show', $review->booking) }}" class="underline underline-offset-4">{{ $review->booking->booking_code }}</a>
                        @if ($review->report_status) · {{ $review->report_status->label() }} @endif
                    </p>

                    <div class="mt-3 flex flex-wrap gap-4">
                        @unless ($review->owner_reply)
                            <button type="button" data-toggle="#reply-{{ $review->id }}" aria-controls="reply-{{ $review->id }}" aria-expanded="{{ $errors->has('reply_'.$review->id) ? 'true' : 'false' }}" class="text-sm font-semibold underline underline-offset-4">Reply</button>
                        @endunless
                        @unless ($review->report_status)
                            <button type="button" data-toggle="#report-{{ $review->id }}" aria-controls="report-{{ $review->id }}" aria-expanded="{{ $errors->has('report_'.$review->id) ? 'true' : 'false' }}" class="text-sm underline underline-offset-4">Report</button>
                        @endunless
                    </div>

                    @unless ($review->owner_reply)
                        <div id="reply-{{ $review->id }}" class="mt-3 max-w-xl {{ $errors->has('reply_'.$review->id) ? '' : 'hidden' }}">
                            <form method="POST" action="{{ route('owner.reviews.reply', $review) }}" class="space-y-3">
                                @csrf
                                <x-textarea :name="'reply_'.$review->id" label="Public reply. You can't change it later." maxlength="1000" required />
                                <x-button size="sm">Post reply</x-button>
                            </form>
                        </div>
                    @endunless
                    @unless ($review->report_status)
                        <div id="report-{{ $review->id }}" class="mt-3 max-w-xl {{ $errors->has('report_'.$review->id) ? '' : 'hidden' }}">
                            <form method="POST" action="{{ route('owner.reviews.report', $review) }}" class="space-y-3">
                                @csrf
                                <x-input :name="'report_'.$review->id" label="What is wrong with it? For example insults, or not about your venue." maxlength="255" required />
                                <x-button variant="secondary" size="sm">Send to an admin</x-button>
                            </form>
                        </div>
                    @endunless
                </article>
            @empty
                <p class="pt-5 text-sm text-zinc-600">{{ $tab === 'unanswered' ? 'You answered every review.' : 'No reviews yet. Customers can review your venue after their event.' }}</p>
            @endforelse
        </div>
        <div class="mt-4">{{ $reviews->links() }}</div>
    </x-card>
</x-layouts.owner>
