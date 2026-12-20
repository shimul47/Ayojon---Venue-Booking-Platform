{{-- Admin: one user. Suspend or reactivate; a super admin also sets a moderator's permissions. --}}
@use('App\Enums\UserRole')

<x-layouts.admin :title="$user->name">
    <a href="{{ route('admin.users.index', ['tab' => match (true) { $user->isOwner() => 'owners', $user->isAdmin() => 'team', default => 'customers' }]) }}" class="text-sm underline underline-offset-4">&larr; Users</a>
    <div class="mt-2 flex flex-wrap items-center gap-3">
        <h1 class="text-2xl font-bold">{{ $user->name }}</h1>
        <x-badge>{{ $user->role->label() }}</x-badge>
        <x-badge :variant="$user->isSuspended() ? 'danger' : 'success'">{{ $user->status->label() }}</x-badge>
    </div>

    <div class="mt-6 grid gap-4 xl:grid-cols-[1fr_22rem]">
        <div class="min-w-0 space-y-4">
            <x-card title="Account">
                <dl class="grid gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-xs font-semibold text-zinc-500">Email</dt><dd class="break-all">{{ $user->email }} <span class="text-xs text-zinc-500">{{ $user->hasVerifiedEmail() ? '(verified)' : '(not verified)' }}</span></dd></div>
                    <div><dt class="text-xs font-semibold text-zinc-500">Phone</dt><dd>{{ $user->phone ?? '—' }}</dd></div>
                    <div><dt class="text-xs font-semibold text-zinc-500">Member since</dt><dd>{{ $user->created_at->format('j M Y') }}</dd></div>
                    <div><dt class="text-xs font-semibold text-zinc-500">Last login</dt><dd>{{ $user->last_login_at?->format('j M Y, g:i A') ?? 'Never' }}</dd></div>
                    @if ($profile = $user->ownerProfile)
                        <div><dt class="text-xs font-semibold text-zinc-500">Business</dt><dd>{{ $profile->business_name }}</dd></div>
                        <div><dt class="text-xs font-semibold text-zinc-500">Business phone</dt><dd>{{ $profile->business_phone ?? '—' }}</dd></div>
                        <div class="sm:col-span-2"><dt class="text-xs font-semibold text-zinc-500">Address</dt><dd>{{ collect([$profile->address, $profile->city?->name])->filter()->implode(', ') ?: '—' }}</dd></div>
                    @endif
                </dl>
            </x-card>

            @unless ($user->isAdmin())
                <x-card title="Bookings">
                    <p class="text-sm">{{ $bookingCount }} in total, {{ $upcoming }} confirmed and {{ $waiting }} waiting for an answer or a payment.</p>
                    @if ($bookingCount && auth()->user()->can('bookings.view'))
                        {{-- Bookings are searched by customer or by venue. --}}
                        @if ($user->isCustomer())
                            <x-button :href="route('admin.bookings.index', ['q' => $user->email])" variant="secondary" size="sm" class="mt-3">See the bookings</x-button>
                        @endif
                    @endif
                </x-card>
            @endunless

            @if ($user->isOwner())
                <x-card title="Venues">
                    <ul class="divide-y divide-zinc-200 text-sm">
                        @forelse ($user->venues as $venue)
                            <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                                <span><span class="font-semibold">{{ $venue->name }}</span> <span class="text-zinc-600">{{ $venue->city?->name }}</span> <x-badge>{{ $venue->status->label() }}</x-badge></span>
                                <span class="flex gap-2">
                                    @can('bookings.view') <x-button :href="route('admin.bookings.index', ['q' => $venue->name])" variant="secondary" size="sm">Bookings</x-button> @endcan
                                    @can('venues.moderate') <x-button :href="route('admin.venues.show', $venue)" variant="secondary" size="sm">Venue</x-button> @endcan
                                </span>
                            </li>
                        @empty
                            <li class="text-zinc-600">No venues.</li>
                        @endforelse
                    </ul>
                </x-card>
            @endif

            <x-card title="History">
                <ul class="space-y-3 text-sm">
                    @forelse ($user->activityLogs as $log)
                        <li>
                            <span class="font-semibold">{{ Str::of($log->action)->after('user.')->replace('_', ' ')->ucfirst() }}</span> by {{ $log->actor?->name ?? 'system' }}
                            <span class="block text-xs text-zinc-500">{{ $log->created_at->format('j M Y, g:i A') }}</span>
                            @foreach ($log->details() as $name => $value) <span class="block break-words text-xs text-zinc-600">{{ $name }}: {{ $value }}</span> @endforeach
                        </li>
                    @empty
                        <li class="text-zinc-600">Nothing was changed by an admin.</li>
                    @endforelse
                </ul>
            </x-card>
        </div>

        <aside class="space-y-4">
            @if ($user->neverLoggedIn() && auth()->user()->isSuperAdmin())
                <x-card title="No password yet">
                    <p class="text-sm text-zinc-600">This moderator hasn't chosen a password.</p>
                    <form method="POST" action="{{ route('admin.users.invite', $user) }}" class="mt-3">
                        @csrf
                        <x-button variant="secondary" class="w-full">Send the link again</x-button>
                    </form>
                </x-card>
            @endif

            @if ($user->role === UserRole::Moderator && auth()->user()->isSuperAdmin())
                <x-card title="Permissions">
                    <form method="POST" action="{{ route('admin.users.permissions', $user) }}" class="space-y-4">
                        @csrf
                        @method('PUT')
                        @include('admin.users._permissions', ['granted' => $user->permissions->pluck('key')->all()])
                        <x-button class="w-full">Save permissions</x-button>
                    </form>
                </x-card>
            @endif

            @if ($canModerate && $user->isSuspended())
                <x-card title="Suspended">
                    <p class="text-sm text-zinc-600">Reason: {{ $user->suspension_reason ?? 'not given' }}</p>
                    <form method="POST" action="{{ route('admin.users.reactivate', $user) }}" class="mt-3" data-confirm="Let {{ $user->name }} log in again?">
                        @csrf
                        <x-button class="w-full">Reactivate</x-button>
                    </form>
                </x-card>
            @elseif ($canModerate)
                <x-card title="Suspend this account">
                    <p class="text-sm text-zinc-600">
                        The user is logged out and can't log in.
                        @if ($user->isOwner()) The venues disappear from the website, and new requests can't be answered, so they expire. @endif
                        @if ($upcoming) <strong>{{ $upcoming }} confirmed {{ Str::plural('booking', $upcoming) }} {{ $upcoming === 1 ? 'stays' : 'stay' }} valid.</strong> Cancel them separately if needed. @endif
                    </p>
                    <form method="POST" action="{{ route('admin.users.suspend', $user) }}" class="mt-3 space-y-3" data-confirm="Suspend {{ $user->name }}?">
                        @csrf
                        <x-input name="reason" label="Reason (the user sees this)" required minlength="5" maxlength="255" />
                        <x-button variant="danger" class="w-full">Suspend</x-button>
                    </form>
                </x-card>
            @endif
        </aside>
    </div>
</x-layouts.admin>
