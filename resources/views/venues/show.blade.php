{{-- Public venue page (wireframe 2). Booking card becomes functional in Phases 6–8. --}}
<x-layouts.public :title="$venue->name">
    @php
        $profile = $venue->owner->ownerProfile;
        $photos = $venue->media;
        $location = collect([$venue->area, $venue->city->name])->filter()->implode(', ');
    @endphp

    @unless ($venue->isPubliclyVisible())
        <div role="status" class="mb-4 rounded-md border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            Preview: this venue is {{ strtolower($venue->status->label()) }} and is not visible to the public.
        </div>
    @endunless

    <nav class="text-sm text-zinc-600" aria-label="Breadcrumb">
        <a href="{{ route('home') }}" class="underline underline-offset-4">Venues</a>
        <span class="mx-1">/</span>
        <a href="{{ route('home', ['filtered' => 1, 'city' => $venue->city_id]) }}" class="underline underline-offset-4">{{ $venue->city->name }}</a>
        <span class="mx-1">/</span>
        <span class="text-zinc-900">{{ $venue->name }}</span>
    </nav>

    <div class="mt-3 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold tracking-tight sm:text-3xl">{{ $venue->name }}</h1>
            <p class="mt-1 text-sm text-zinc-600">
                @if ($venue->review_count > 0)
                    ★ {{ number_format((float) $venue->avg_rating, 1) }} ({{ $venue->review_count }} {{ Str::plural('review', $venue->review_count) }}) ·
                @else
                    New venue ·
                @endif
                {{ $location }} · {{ $venue->category->name }}
            </p>
        </div>
        <div class="flex items-center gap-2">
            <button type="button" data-copy="{{ route('venues.show', $venue) }}" data-copied-label="Link copied"
                    class="inline-flex items-center gap-2 rounded-md border border-zinc-300 bg-white px-3 py-2 text-sm font-semibold hover:bg-zinc-100">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 12v7a1 1 0 001 1h14a1 1 0 001-1v-7M16 6l-4-4-4 4M12 2v14"/></svg>
                <span>Share</span>
            </button>
            <x-wishlist-button :venue="$venue" :saved="$saved" />
        </div>
    </div>

    {{-- Gallery: big cover + up to 4 tiles; "Show all" opens the full grid. --}}
    @if ($photos->isNotEmpty())
        <div class="mt-4 grid gap-2 sm:h-96 sm:grid-cols-4 sm:grid-rows-2">
            @foreach ($photos->take(5) as $i => $media)
                <a href="{{ $media->url() }}" target="_blank" rel="noopener"
                   class="relative block overflow-hidden rounded-md bg-zinc-200 {{ $i === 0 ? 'aspect-[4/3] sm:col-span-2 sm:row-span-2 sm:aspect-auto' : 'hidden sm:block' }}">
                    @if ($media->isVideo())
                        <video src="{{ $media->url() }}" class="h-full w-full object-cover" muted preload="metadata"></video>
                        <span class="absolute left-2 top-2 rounded bg-black/60 px-2 py-0.5 text-xs text-white">Video</span>
                    @else
                        <img src="{{ $media->url() }}" alt="{{ $media->caption ?? $venue->name }}" class="h-full w-full object-cover" @if ($i > 0) loading="lazy" @endif>
                    @endif
                </a>
            @endforeach
        </div>
        @if ($photos->count() > 1)
            <button type="button" data-toggle="#all-photos" aria-expanded="false" aria-controls="all-photos"
                    class="mt-2 text-sm font-semibold underline underline-offset-4">Show all {{ $photos->count() }} photos</button>
            <div id="all-photos" class="mt-3 hidden">
              <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4">
                @foreach ($photos as $media)
                    <a href="{{ $media->url() }}" target="_blank" rel="noopener" class="relative block aspect-[4/3] overflow-hidden rounded-md bg-zinc-200">
                        @if ($media->isVideo())
                            <video src="{{ $media->url() }}" class="h-full w-full object-cover" muted preload="metadata"></video>
                        @else
                            <img src="{{ $media->url() }}" alt="{{ $media->caption ?? $venue->name }}" class="h-full w-full object-cover" loading="lazy">
                        @endif
                        @if ($media->caption)
                            <span class="absolute inset-x-0 bottom-0 bg-black/50 px-2 py-1 text-xs text-white">{{ $media->caption }}</span>
                        @endif
                    </a>
                @endforeach
              </div>
            </div>
        @endif
    @endif

    <div class="mt-6 grid gap-6 lg:grid-cols-[1fr_22rem]">
        <div class="min-w-0 space-y-4">
            <x-card title="About this venue">
                <p class="whitespace-pre-line text-sm text-zinc-700">{{ $venue->description ?: 'The owner has not added a description yet.' }}</p>
                <p class="mt-3 text-sm"><span class="font-semibold">Address:</span> {{ $venue->address }}, {{ $venue->city->name }}</p>
            </x-card>

            @if ($venue->amenities->isNotEmpty())
                <x-card title="Amenities">
                    <ul class="grid grid-cols-2 gap-2 text-sm sm:grid-cols-3">
                        @foreach ($venue->amenities as $amenity)
                            <li class="flex items-center gap-2">
                                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 13l4 4L19 7"/></svg>
                                {{ $amenity->name }}
                            </li>
                        @endforeach
                    </ul>
                </x-card>
            @endif

            <x-card title="Spaces and prices">
                @if ($venue->spaces->isEmpty())
                    <p class="text-sm text-zinc-600">No spaces available right now.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[640px] text-left text-sm">
                            <thead class="bg-zinc-50 text-xs text-zinc-600">
                                <tr>
                                    <th class="px-3 py-2 font-semibold">Space</th>
                                    <th class="px-3 py-2 font-semibold">Guests</th>
                                    <th class="px-3 py-2 font-semibold">Weekday</th>
                                    <th class="px-3 py-2 font-semibold">Weekend ({{ App\Support\Settings::weekendLabel() }})</th>
                                    <th class="px-3 py-2 font-semibold">Down payment</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-zinc-200">
                                @foreach ($venue->spaces as $space)
                                    <tr class="align-top">
                                        <td class="px-3 py-3">
                                            <span class="font-semibold">{{ $space->name }}</span>
                                            <span class="block text-xs text-zinc-600">{{ $space->bookedByLabel() }}</span>
                                            @if ($space->description)
                                                <span class="mt-1 block text-xs text-zinc-500">{{ $space->description }}</span>
                                            @endif
                                        </td>
                                        <td class="px-3 py-3">{{ $space->capacityLabel() }}</td>
                                        <td class="px-3 py-3">{{ $space->priceLabel() }}</td>
                                        <td class="px-3 py-3">{{ $space->priceLabel(weekend: true) }}</td>
                                        <td class="px-3 py-3">{{ $space->downPaymentLabel() }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-card>

            @if ($calendar)
                <x-card title="Availability" id="availability">
                    @php($calendarLink = fn (array $params) => route('venues.show', array_merge(['venue' => $venue, 'space' => $calendarSpace->id, 'month' => $calendar['month']->format('Y-m')], $params)).'#availability')

                    @if ($venue->spaces->count() > 1)
                        <div class="mb-4 flex flex-wrap gap-2">
                            @foreach ($venue->spaces as $option)
                                <a href="{{ $calendarLink(['space' => $option->id]) }}"
                                   class="rounded-full border px-3 py-1.5 text-sm {{ $option->id === $calendarSpace->id ? 'border-zinc-900 bg-zinc-900 text-white' : 'border-zinc-300 bg-white hover:bg-zinc-100' }}">
                                    {{ $option->name }}
                                </a>
                            @endforeach
                        </div>
                    @endif

                    <p class="mb-3 text-sm text-zinc-600">{{ $calendarSpace->name }} · {{ $calendarSpace->bookedByLabel() }}</p>
                    @include('partials.availability-calendar', ['monthUrl' => fn ($month) => $calendarLink(['month' => $month])])
                </x-card>
            @endif

            <x-card title="Reviews" id="reviews">
                @if ($venue->review_count === 0)
                    <p class="text-sm text-zinc-600">No reviews yet. Guests can review after their event.</p>
                @else
                    <div class="flex flex-wrap items-center gap-x-8 gap-y-3 border-b border-zinc-200 pb-4">
                        <div>
                            <p class="text-3xl font-bold">★ {{ number_format((float) $venue->avg_rating, 1) }}</p>
                            <p class="text-sm text-zinc-600">{{ $venue->review_count }} {{ Str::plural('review', $venue->review_count) }}</p>
                        </div>
                        <ul class="w-full max-w-xs space-y-1 text-xs text-zinc-600">
                            @foreach (App\Models\Review::RATINGS as $stars => $label)
                                @php($count = $ratingCounts[$stars] ?? 0)
                                <li class="flex items-center gap-2" aria-label="{{ $count }} {{ Str::plural('review', $count) }} with {{ $stars }} stars">
                                    <span class="w-6">{{ $stars }} ★</span>
                                    <span class="h-2 flex-1 overflow-hidden rounded-full bg-zinc-200"><span class="block h-full bg-zinc-900" style="width: {{ round($count / $venue->review_count * 100) }}%"></span></span>
                                    <span class="w-6 text-right">{{ $count }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                    <div class="divide-y divide-zinc-200">
                        @foreach ($reviews as $review)
                            <x-review :review="$review" class="py-4" />
                        @endforeach
                    </div>
                    {{ $reviews->links() }}
                @endif
            </x-card>

            <x-card title="House rules and refund policy">
                <p class="whitespace-pre-line text-sm text-zinc-700">{{ $venue->house_rules ?: 'No special house rules.' }}</p>

                @if ($refundRules->isNotEmpty())
                    <h3 class="mt-4 text-sm font-semibold">If you cancel</h3>
                    <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-zinc-700">
                        @foreach ($refundRules as $rule)
                            <li>{{ $rule->sentence() }}</li>
                        @endforeach
                    </ul>
                @endif
            </x-card>
        </div>

        <aside class="space-y-4 lg:sticky lg:top-4 lg:self-start">
            <x-card>
                <p class="text-sm text-zinc-600">From</p>
                <p class="text-2xl font-bold">{{ $fromPrice !== null ? taka($fromPrice) : '—' }}</p>
                <p class="mt-1 text-xs text-zinc-500">Cheapest booking at this venue. Pay only the down payment online to confirm.</p>

                @if (! $venue->isPubliclyVisible() || $venue->spaces->isEmpty())
                    <x-button type="button" class="mt-4 w-full" disabled>Not bookable right now</x-button>
                @elseif (auth()->user()?->isCustomer())
                    <form method="GET" action="{{ route('bookings.create', $venue) }}" class="mt-4 space-y-3">
                        <x-select name="space" label="Space" :value="$calendarSpace?->id"
                                  :options="$venue->spaces->mapWithKeys(fn ($s) => [$s->id => $s->name.' ('.$s->capacity_max.' guests)'])" />
                        <x-input name="date" type="date" label="Event date" required
                                 :min="today()->addDay()->toDateString()" :max="today()->addYear()->toDateString()" />
                        <x-button class="w-full">Check availability</x-button>
                    </form>
                @elseif (auth()->guest())
                    <x-button :href="route('login')" class="mt-4 w-full">Log in to book</x-button>
                    <p class="mt-2 text-center text-xs text-zinc-500">No account? <a href="{{ route('register') }}" class="underline underline-offset-4">Sign up</a> as a customer.</p>
                @else
                    <x-button type="button" class="mt-4 w-full" disabled>Only customer accounts can book</x-button>
                @endif
            </x-card>

            <x-card title="Hosted by">
                <div class="flex items-center gap-3">
                    <x-avatar :user="$venue->owner" />
                    <div>
                        <p class="font-semibold">{{ $profile?->business_name ?? $venue->owner->name }}</p>
                        <p class="text-xs text-zinc-500">
                            On {{ config('app.name') }} since {{ $venue->owner->created_at->format('F Y') }}
                            @if ($profile?->isVerified()) · Verified owner @endif
                        </p>
                    </div>
                </div>

                @auth
                    @php($phone = $venue->contact_phone ?? $profile?->business_phone ?? $venue->owner->phone)
                    <dl class="mt-4 space-y-2 text-sm">
                        @if ($phone)
                            <div><dt class="text-xs font-semibold text-zinc-500">Phone</dt><dd><a href="tel:{{ $phone }}" class="underline underline-offset-4">{{ $phone }}</a></dd></div>
                        @endif
                        @if ($venue->contact_email)
                            <div><dt class="text-xs font-semibold text-zinc-500">Email</dt><dd><a href="mailto:{{ $venue->contact_email }}" class="underline underline-offset-4">{{ $venue->contact_email }}</a></dd></div>
                        @endif
                    </dl>
                    @if (auth()->user()->isCustomer() && $venue->isPubliclyVisible())
                        <x-button :href="route('messages.start', $venue)" variant="secondary" class="mt-4 w-full">Message the owner</x-button>
                    @endif
                @else
                    <p class="mt-4 text-sm text-zinc-600">
                        <a href="{{ route('login') }}" class="font-semibold underline underline-offset-4">Log in</a> to see the owner's contact details and send them a message.
                    </p>
                @endauth
            </x-card>
        </aside>
    </div>
</x-layouts.public>
