{{--
    Month grid for one space.
    @include('partials.availability-calendar', [
        'calendar' => AvailabilityCalendar::build(...),
        'monthUrl' => fn (string $month) => url,          // previous / next month links
        'dayUrl'   => fn (Carbon $date) => url | null,    // optional: make days clickable
    ])
--}}
@php
    $dayUrl ??= null;
    $styles = [
        'free' => 'border-zinc-200 bg-white',
        'partial' => 'border-amber-300 bg-amber-50',
        'full' => 'border-zinc-300 bg-zinc-200 text-zinc-500',
    ];
@endphp

<div>
    <div class="mb-3 flex items-center justify-between gap-3">
        @if ($calendar['prev'])
            <a href="{{ $monthUrl($calendar['prev']) }}" class="rounded-md border border-zinc-300 bg-white px-3 py-1.5 text-sm hover:bg-zinc-100" aria-label="Previous month">&larr;</a>
        @else
            <span class="rounded-md border border-zinc-200 px-3 py-1.5 text-sm text-zinc-300" aria-hidden="true">&larr;</span>
        @endif
        <h3 class="font-semibold">{{ $calendar['month']->format('F Y') }}</h3>
        @if ($calendar['next'])
            <a href="{{ $monthUrl($calendar['next']) }}" class="rounded-md border border-zinc-300 bg-white px-3 py-1.5 text-sm hover:bg-zinc-100" aria-label="Next month">&rarr;</a>
        @else
            <span class="rounded-md border border-zinc-200 px-3 py-1.5 text-sm text-zinc-300" aria-hidden="true">&rarr;</span>
        @endif
    </div>

    <div class="grid grid-cols-7 gap-1 text-center text-xs font-semibold text-zinc-500">
        @foreach (App\Support\AvailabilityCalendar::WEEKDAYS as $weekday)
            <div class="py-1">{{ $weekday }}</div>
        @endforeach
    </div>

    <div class="grid grid-cols-7 gap-1">
        @foreach ($calendar['weeks'] as $week)
            @foreach ($week as $day)
                @if (! $day['in_month'])
                    <div class="min-h-14 sm:min-h-16"></div>
                @else
                    @php
                        $tag = $dayUrl && ! $day['past'] ? 'a' : 'div';
                        $classes = $day['past']
                            ? 'border-transparent bg-zinc-50 text-zinc-300'
                            : $styles[$day['status']].($tag === 'a' ? ' hover:border-zinc-900' : '');
                    @endphp
                    <{{ $tag }} @if ($tag === 'a') href="{{ $dayUrl($day['date']) }}" @endif
                        title="{{ $day['date']->format('D, j M') }}: {{ $day['past'] ? 'Past' : $day['note'] }}"
                        class="flex min-h-14 flex-col rounded-md border p-1 text-left sm:min-h-16 sm:p-1.5 {{ $classes }}">
                        <span class="text-xs font-semibold sm:text-sm {{ $day['weekend'] && ! $day['past'] ? 'underline decoration-dotted underline-offset-2' : '' }}">{{ $day['date']->day }}</span>
                        @unless ($day['past'] || $day['status'] === 'free')
                            <span class="mt-auto hidden text-[11px] leading-tight sm:block">{{ Str::limit($day['note'], 28) }}</span>
                            <span class="mt-auto text-[10px] sm:hidden">{{ $day['status'] === 'full' ? 'Booked' : 'Part' }}</span>
                        @endunless
                    </{{ $tag }}>
                @endif
            @endforeach
        @endforeach
    </div>

    <div class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-zinc-600">
        <span class="inline-flex items-center gap-1.5"><span class="h-3 w-3 rounded-sm border border-zinc-300 bg-white"></span> Available</span>
        <span class="inline-flex items-center gap-1.5"><span class="h-3 w-3 rounded-sm border border-amber-300 bg-amber-50"></span> Partly booked</span>
        <span class="inline-flex items-center gap-1.5"><span class="h-3 w-3 rounded-sm border border-zinc-300 bg-zinc-200"></span> Fully booked</span>
        <span class="inline-flex items-center gap-1.5"><span class="underline decoration-dotted underline-offset-2">12</span> Weekend price ({{ App\Support\Settings::weekendLabel() }})</span>
    </div>
</div>
