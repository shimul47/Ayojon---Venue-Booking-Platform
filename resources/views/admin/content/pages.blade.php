{{-- Admin: the content pages. --}}
<x-layouts.admin title="Pages and content">
    @include('admin.content._nav', ['current' => ''])
    <x-card>
        <ul class="-my-3 divide-y divide-zinc-200 text-sm">
            @foreach (App\Models\Page::TITLES as $slug => $title)
                <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                    <span>
                        <span class="font-semibold">{{ $title }}</span>
                        <span class="block text-xs text-zinc-500">{{ isset($saved[$slug]) ? 'Changed '.$saved[$slug]->updated_at->format('j M Y').' by '.($saved[$slug]->editor?->name ?? 'a deleted user') : 'Original text, not checked by anyone yet' }}</span>
                    </span>
                    <span class="flex gap-2">
                        <x-button :href="route('pages.show', $slug)" variant="secondary" size="sm">View</x-button>
                        <x-button :href="route('admin.content.pages.edit', $slug)" variant="secondary" size="sm">Edit</x-button>
                    </span>
                </li>
            @endforeach
        </ul>
    </x-card>
</x-layouts.admin>
