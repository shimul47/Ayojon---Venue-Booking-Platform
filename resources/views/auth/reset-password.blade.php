<x-layouts.focus title="Choose a new password" :back-href="route('login')" back-label="Back to log in">
    <x-card class="mx-auto max-w-md">
        <h1 class="text-2xl font-bold">Choose a new password</h1>

        <form method="POST" action="{{ route('password.store') }}" class="mt-5 space-y-4">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">

            <x-input name="email" type="email" label="Email" :value="$email" autocomplete="username" required />
            <x-input name="password" type="password" label="New password" placeholder="At least 8 characters" autocomplete="new-password" required autofocus />
            <x-input name="password_confirmation" type="password" label="Confirm new password" autocomplete="new-password" required />

            <x-button class="w-full">Save new password</x-button>
        </form>
    </x-card>
</x-layouts.focus>
