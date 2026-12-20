{{-- Super admin: make a moderator account. --}}
<x-layouts.admin title="Add moderator">
    <a href="{{ route('admin.users.index', ['tab' => 'team']) }}" class="text-sm underline underline-offset-4">&larr; Team</a>
    <h1 class="mb-6 mt-2 text-2xl font-bold">Add moderator</h1>
    <x-card class="max-w-2xl">
        <form method="POST" action="{{ route('admin.users.store') }}" class="space-y-4">
            @csrf
            <div class="grid gap-4 sm:grid-cols-2">
                <x-input name="name" label="Name" maxlength="255" required />
                <x-input name="email" type="email" label="Email" maxlength="255" required />
            </div>
            <p class="text-xs text-zinc-600">We email them a link to choose a password.</p>
            @include('admin.users._permissions', ['granted' => []])
            <x-button>Add moderator</x-button>
        </form>
    </x-card>
</x-layouts.admin>
