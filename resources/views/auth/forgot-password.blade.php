<x-layouts.focus title="Forgot password" :back-href="route('login')" back-label="Back to log in">
    <x-card class="mx-auto max-w-md">
        <h1 class="text-2xl font-bold">Forgot your password?</h1>
        <p class="mt-1 text-sm text-zinc-600">Enter your email and we'll send you a link to choose a new one.</p>

        <form method="POST" action="{{ route('password.email') }}" class="mt-5 space-y-4">
            @csrf
            <x-input name="email" type="email" label="Email" placeholder="you@example.com" required autofocus />
            <x-button class="w-full">Email me a reset link</x-button>
        </form>
    </x-card>
</x-layouts.focus>
