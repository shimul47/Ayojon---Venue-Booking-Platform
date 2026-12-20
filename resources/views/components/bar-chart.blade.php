{{--
    Column chart of one value per month, with a tooltip on every column and the same numbers as a table.
    <x-bar-chart title="Bookings per month" :months="$months" value="count" />
    $months comes from BookingReport::months(). Use money for amounts.
--}}
@props(['title', 'months', 'value', 'money' => false, 'hint' => null])

@php
    $max = $months->max($value) ?: 0;
    // Clean steps: 1, 2 or 5 times a power of ten, at most 5 of them.
    $power = 10 ** floor(log10(max($max / 4, 1)));
    $step = $power * collect([1, 2, 5, 10])->first(fn ($n) => $n * $power * 4 >= $max, 10);
    $top = max($step, ceil($max / $step) * $step);
    $show = fn ($n) => $money ? taka($n) : number_format($n);
    $axis = fn ($n) => ($money ? '৳' : '').match (true) { $n == 0 => '0', $top >= 1000000 => ($n / 1000000).'M', $top >= 10000 => ($n / 1000).'K', default => number_format($n) };
    $every = max(1, (int) ceil($months->count() / 12)); // not more than 12 names below the chart
    $highest = $months->search(fn ($m) => $m[$value] == $max);
@endphp

<x-card {{ $attributes }}>
    <h2 class="text-lg font-semibold">{{ $title }}</h2>
    @if ($hint) <p class="text-xs text-zinc-500">{{ $hint }}</p> @endif

    @if ($max <= 0)
        <p class="mt-4 text-sm text-zinc-600">No bookings in these months.</p>
    @else
        <div class="mt-8 flex gap-2 text-xs text-zinc-500">
            <div class="relative h-48 w-11 shrink-0 tabular-nums" aria-hidden="true">
                @for ($n = 0; $n <= $top; $n += $step)
                    <span class="absolute right-0 translate-y-1/2" style="bottom: {{ $n / $top * 100 }}%">{{ $axis($n) }}</span>
                @endfor
            </div>
            <div class="min-w-0 flex-1">
                <div class="relative h-48">
                    @for ($n = 0; $n <= $top; $n += $step)
                        <div class="absolute inset-x-0 border-t {{ $n == 0 ? 'border-zinc-400' : 'border-zinc-200' }}" style="bottom: {{ $n / $top * 100 }}%"></div>
                    @endfor
                    <div class="absolute inset-0 flex">
                        @foreach ($months as $key => $month)
                            @php
                                $height = $month[$value] / $top * 100;
                                $edge = $loop->index < 2 ? 'left-0' : ($loop->remaining < 2 ? 'right-0' : ''); // stay inside the chart
                            @endphp
                            <div class="group relative flex h-full flex-1 items-end justify-center px-px outline-none" tabindex="0" role="img" aria-label="{{ $month['month']->format('F Y') }}: {{ $show($month[$value]) }}">
                                <div class="w-full max-w-6 rounded-t bg-zinc-900 group-hover:bg-zinc-600 group-focus:bg-zinc-600" style="height: {{ $height }}%"></div>
                                @if ($key === $highest)
                                    <span class="pointer-events-none absolute whitespace-nowrap pb-1 font-semibold text-zinc-700 group-hover:hidden group-focus:hidden {{ $edge }}" style="bottom: {{ $height }}%" aria-hidden="true">{{ $show($month[$value]) }}</span>
                                @endif
                                <div class="pointer-events-none absolute z-10 mb-1 hidden whitespace-nowrap rounded-md border border-zinc-200 bg-white px-2.5 py-1.5 shadow-md group-hover:block group-focus:block {{ $edge }}" style="bottom: {{ min($height, 70) }}%" aria-hidden="true">
                                    <span class="block text-sm font-semibold text-zinc-900">{{ $show($month[$value]) }}</span>
                                    {{ $month['month']->format('F Y') }}
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
                <div class="mt-1 flex" aria-hidden="true">
                    @foreach ($months as $month)
                        {{-- On phones only every second name fits. --}}
                        <span class="min-w-0 flex-1 text-center leading-tight {{ $months->count() > 6 && intdiv($loop->index, $every) % 2 ? 'max-sm:invisible' : '' }}">@if ($loop->index % $every === 0){{ $month['month']->format('M') }}@if ($loop->first || $month['month']->month <= $every)<span class="block text-zinc-400">{{ $month['month']->format('Y') }}</span>@endif @endif</span>
                    @endforeach
                </div>
            </div>
        </div>

        <details class="mt-4 text-sm">
            <summary class="cursor-pointer text-xs underline underline-offset-4">Show as a table</summary>
            <table class="mt-2 w-full max-w-sm text-left">
                <tbody class="divide-y divide-zinc-200">
                    @foreach ($months as $month)
                        <tr><th class="py-1.5 font-normal text-zinc-600">{{ $month['month']->format('F Y') }}</th><td class="py-1.5 text-right tabular-nums">{{ $show($month[$value]) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </details>
    @endif
</x-card>
