<x-layouts.focus title="Verify your email">
    <x-card class="mx-auto max-w-md">
        <h1 class="text-2xl font-bold">Check your email</h1>
        <p class="mt-2 text-sm text-zinc-600">
            We sent a verification link to <strong>{{ auth()->user()->email }}</strong>.
            Click it to continue. Venue owners need a verified email before adding venues.
        </p>

        <div class="mt-5 flex flex-wrap items-center gap-3">
            <form method="POST" action="{{ route('verification.send') }}">
                @csrf
                <x-button>Send the link again</x-button>
            </form>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <x-button variant="link" type="submit">Log out</x-button>
            </form>
        </div>
    </x-card>
</x-layouts.focus>
