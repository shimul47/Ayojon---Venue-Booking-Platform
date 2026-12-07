<x-layouts.focus title="Log in">
    <x-card class="mx-auto max-w-md">
        <h1 class="text-2xl font-bold">Log in</h1>
        <p class="mt-1 text-sm text-zinc-600">Log in to book venues, message owners and see contact details.</p>

        <x-button :href="route('auth.google.redirect')" variant="secondary" class="mt-5 w-full">Continue with Google</x-button>

        <div class="my-4 flex items-center gap-3 text-sm text-zinc-500">
            <span class="h-px flex-1 bg-zinc-300"></span> or <span class="h-px flex-1 bg-zinc-300"></span>
        </div>

        <form method="POST" action="{{ route('login') }}" class="space-y-4">
            @csrf
            <x-input name="email" type="email" label="Email" placeholder="you@example.com" autocomplete="username"
                required autofocus />
            <x-input name="password" type="password" label="Password" placeholder="Your password"
                autocomplete="current-password" required />

            <div class="flex flex-wrap items-center justify-between gap-2">
                <x-checkbox name="remember" label="Keep me logged in" />
                <a href="{{ route('password.request') }}" class="text-sm underline underline-offset-4">Forgot
                    password?</a>
            </div>

            <x-button class="w-full">Log in</x-button>
        </form>

        <p class="mt-6 border-t border-zinc-200 pt-4 text-center text-sm">
            Don't have an account? <a href="{{ route('register') }}"
                class="font-semibold underline underline-offset-4">Sign up</a>
        </p>
    </x-card>
</x-layouts.focus>
