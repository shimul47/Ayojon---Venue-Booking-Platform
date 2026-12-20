{{-- Admin: reported reviews first; every review can be removed or put back. --}}
@use('App\Enums\ReportStatus')
@use('App\Enums\ReviewStatus')

<x-layouts.admin title="Reviews">
    <h1 class="mb-6 text-2xl font-bold sm:text-3xl">Reviews</h1>

    <x-card>
        <nav class="flex gap-1 overflow-x-auto border-b border-zinc-200 text-sm" aria-label="Reviews">
            @foreach (['reported' => 'Reported', 'visible' => 'Public', 'removed' => 'Removed'] as $key => $label)
                <a href="{{ route('admin.reviews.index', ['tab' => $key]) }}" @if ($tab === $key) aria-current="page" @endif
                   class="-mb-px whitespace-nowrap border-b-2 px-3 py-2 {{ $tab === $key ? 'border-zinc-900 font-semibold' : 'border-transparent text-zinc-600 hover:text-zinc-900' }}">{{ $label }} ({{ $counts[$key] }})</a>
            @endforeach
        </nav>

        <div class="divide-y divide-zinc-200">
            @forelse ($reviews as $review)
                <article class="grid gap-4 py-5 lg:grid-cols-[1fr_18rem]">
                    <div class="min-w-0">
                        <x-review :review="$review" with-venue />
                        <p class="mt-2 text-xs text-zinc-500">{{ $review->booking->booking_code }} · by {{ $review->customer->name }} · owner {{ $review->venue->owner?->ownerProfile?->business_name ?? $review->venue->owner?->name }}</p>
                        @if ($review->report_status)
                            <p class="mt-2 rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                                {{ $review->report_status->label() }} ({{ $review->reported_at->format('j M Y') }}): {{ $review->report_reason }}
                            </p>
                        @endif
                        @if ($review->removal_reason)
                            <p class="mt-2 text-sm text-zinc-600">Removed by {{ $review->moderatedBy?->name ?? 'an admin' }}, {{ $review->moderated_at->format('j M Y') }}: {{ $review->removal_reason }}</p>
                        @endif
                    </div>

                    <div class="space-y-3">
                        @if ($review->status === ReviewStatus::Visible)
                            @if ($review->report_status === ReportStatus::Open)
                                <form method="POST" action="{{ route('admin.reviews.keep', $review) }}">
                                    @csrf
                                    <x-button size="sm" class="w-full">Keep the review</x-button>
                                </form>
                            @endif
                            <form method="POST" action="{{ route('admin.reviews.remove', $review) }}" class="space-y-2" data-confirm="Hide this review?">
                                @csrf
                                <x-input :name="'reason_'.$review->id" label="Reason (the customer sees this)" minlength="5" maxlength="255" required />
                                <x-button variant="secondary" size="sm" class="w-full">Remove</x-button>
                            </form>
                        @else
                            <form method="POST" action="{{ route('admin.reviews.restore', $review) }}" data-confirm="Make this review public again?">
                                @csrf
                                <x-button variant="secondary" size="sm" class="w-full">Make public again</x-button>
                            </form>
                        @endif
                    </div>
                </article>
            @empty
                <p class="pt-5 text-sm text-zinc-600">{{ $tab === 'reported' ? 'No reports to check.' : 'Nothing here.' }}</p>
            @endforelse
        </div>
        <div class="mt-4">{{ $reviews->links() }}</div>
    </x-card>
</x-layouts.admin>
