{{-- Super admin: what admins and moderators did. --}}
<x-layouts.admin title="Activity log">
    <h1 class="mb-6 text-2xl font-bold sm:text-3xl">Activity log</h1>
    <x-card>
        <form method="GET" class="mb-4 max-w-xs">
            <x-select name="person" label="Who" :options="$people" :value="$person" placeholder="Everyone" data-autosubmit />
            <noscript><x-button variant="secondary" size="sm" class="mt-2">Show</x-button></noscript>
        </form>
        <ul class="divide-y divide-zinc-200 text-sm">
            @forelse ($logs as $log)
                <li class="py-3">
                    <p><span class="font-semibold">{{ $log->label() }}</span>@if ($subject = $log->subjectLabel()): {{ $subject }}@endif</p>
                    <p class="text-xs text-zinc-500">{{ $log->actor?->name ?? 'System' }}, {{ $log->created_at->format('j M Y, g:i A') }}</p>
                    @foreach ($log->details() as $name => $value) <p class="break-words text-xs text-zinc-600">{{ $name }}: {{ $value }}</p> @endforeach
                </li>
            @empty
                <li class="text-zinc-600">Nothing yet.</li>
            @endforelse
        </ul>
        <div class="mt-4">{{ $logs->links() }}</div>
    </x-card>
</x-layouts.admin>
