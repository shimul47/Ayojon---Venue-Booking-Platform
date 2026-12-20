<h1 class="mb-6 text-2xl font-bold sm:text-3xl">Pages and content</h1>
<nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="Content">
    @foreach (['' => 'Pages', 'types' => 'Venue types', 'cities' => 'Cities', 'amenities' => 'Amenities'] as $key => $label)
        <a href="{{ $key ? route('admin.content.index', $key) : route('admin.content.pages') }}" @if ($current === $key) aria-current="page" @endif
           class="rounded-full border px-3 py-1.5 {{ $current === $key ? 'border-zinc-900 bg-zinc-900 text-white' : 'border-zinc-300 bg-white hover:bg-zinc-100' }}">{{ $label }}</a>
    @endforeach
</nav>
