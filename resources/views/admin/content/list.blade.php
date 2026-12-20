{{-- Admin: venue types, cities or amenities. --}}
<x-layouts.admin title="Pages and content">
    @include('admin.content._nav', ['current' => $list])
    <div class="grid items-start gap-4 xl:grid-cols-[1fr_22rem]">
        <x-card>
            <p class="mb-4 text-sm text-zinc-600">Switched off, {{ in_array($one[0], ['a', 'e', 'i', 'o', 'u'], true) ? 'an' : 'a' }} {{ $one }} can't be chosen or searched any more. Venues that have it keep it{{ $list === 'amenities' ? '' : ', but the owner must choose another when they next edit the venue' }}.</p>
            <ul class="divide-y divide-zinc-200">
                @foreach ($items as $item)
                    <li class="py-3">
                        <form method="POST" action="{{ route('admin.content.update', [$list, $item->id]) }}" class="flex flex-wrap items-end gap-3">
                            @csrf
                            @method('PUT')
                            <div class="min-w-40 flex-1"><x-input name="name_{{ $item->id }}" label="Name" :value="$item->name" maxlength="100" required /></div>
                            @if ($extra) <div class="w-32"><x-input name="extra_{{ $item->id }}" :type="$extra === 'sort_order' ? 'number' : 'text'" :label="$extraLabel" :value="$item->{$extra}" /></div> @endif
                            <div class="py-2.5"><x-checkbox name="active_{{ $item->id }}" label="On" :checked="$errors->has('name_'.$item->id) ? (bool) old('active_'.$item->id) : $item->is_active" /></div>
                            <span class="w-20 py-2.5 text-xs text-zinc-500">{{ $item->venues_count }} {{ Str::plural('venue', $item->venues_count) }}</span>
                            <x-button variant="secondary" size="sm" class="mb-1">Save</x-button>
                        </form>
                    </li>
                @endforeach
            </ul>
        </x-card>
        <x-card :title="'Add '.(in_array($one[0], ['a', 'e', 'i', 'o', 'u'], true) ? 'an ' : 'a ').$one">
            <form method="POST" action="{{ route('admin.content.store', $list) }}" class="space-y-3">
                @csrf
                <x-input name="name" label="Name" maxlength="100" required />
                @if ($extra) <x-input name="extra" :type="$extra === 'sort_order' ? 'number' : 'text'" :label="$extraLabel" :value="$extra === 'sort_order' ? $items->max('sort_order') + 1 : ''" /> @endif
                <x-button class="w-full">Add</x-button>
            </form>
        </x-card>
    </div>
</x-layouts.admin>
