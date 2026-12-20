{{-- <x-stars :rating="4" /> shows ★★★★☆ --}}
@props(['rating'])

<span role="img" aria-label="{{ $rating }} of 5 stars" {{ $attributes->merge(['class' => 'whitespace-nowrap text-amber-600']) }}>{{ str_repeat('★', $rating) }}<span class="text-zinc-300">{{ str_repeat('★', 5 - $rating) }}</span></span>
