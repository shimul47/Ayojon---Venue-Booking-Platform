{{-- Admin: customers and owners; for super admins also the team. --}}
@php
    $isSuper = auth()->user()->isSuperAdmin();
@endphp

<x-layouts.admin title="Users">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <h1 class="text-2xl font-bold sm:text-3xl">{{ $isSuper ? 'Users and moderators' : 'Users' }}</h1>
        @if ($isSuper) <x-button :href="route('admin.users.create')">Add moderator</x-button> @endif
    </div>

    <x-card>
        <form method="GET" class="mb-4 flex max-w-md items-end gap-2">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <div class="flex-1"><x-input name="q" label="Name, business, email or phone" :value="$search" /></div>
            <x-button variant="secondary">Search</x-button>
        </form>
        <x-tabs :tabs="array_intersect_key(['customers' => 'Customers', 'owners' => 'Venue owners', 'suspended' => 'Suspended', 'team' => 'Team'], $counts)" :counts="$counts" :current="$tab"
                :url="fn ($key) => route('admin.users.index', array_filter(['tab' => $key, 'q' => $search]))" label="Users" />

        @if ($users->isEmpty())
            <p class="text-sm text-zinc-600">Nobody found here.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[680px] text-left text-sm">
                    <thead class="bg-zinc-50 text-xs text-zinc-600">
                        <tr>
                            <th class="px-3 py-2 font-semibold">Name</th>
                            <th class="px-3 py-2 font-semibold">Contact</th>
                            <th class="px-3 py-2 font-semibold">Since</th>
                            <th class="px-3 py-2 font-semibold">Status</th>
                            <th class="px-3 py-2"><span class="sr-only">Open</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200">
                        @foreach ($users as $user)
                            <tr class="align-top">
                                <td class="px-3 py-3"><span class="font-semibold">{{ $user->name }}</span><span class="block text-xs text-zinc-500">{{ $user->ownerProfile?->business_name ?? $user->role->label() }}</span></td>
                                <td class="px-3 py-3"><span class="break-all">{{ $user->email }}</span><span class="block text-xs text-zinc-500">{{ $user->phone }}</span></td>
                                <td class="px-3 py-3">{{ $user->created_at->format('j M Y') }}</td>
                                <td class="px-3 py-3"><x-badge :variant="$user->isSuspended() ? 'danger' : 'success'">{{ $user->status->label() }}</x-badge></td>
                                <td class="px-3 py-3 text-right"><x-button :href="route('admin.users.show', $user)" variant="secondary" size="sm">Open</x-button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $users->links() }}</div>
        @endif
    </x-card>
</x-layouts.admin>
