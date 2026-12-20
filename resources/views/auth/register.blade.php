@php($role = old('role', request('role') === 'owner' ? 'owner' : 'customer'))

<x-layouts.focus title="Sign up">
    <x-card class="mx-auto max-w-xl">
        <h1 class="text-2xl font-bold">Create an account</h1>
        <p class="mt-1 text-sm text-zinc-600">Free for customers and venue owners.</p>

        <form method="POST" action="{{ route('register') }}" class="mt-5 space-y-4">
            @csrf

            <fieldset>
                <legend class="mb-1 text-xs font-semibold text-zinc-700">I want to</legend>
                <div class="grid gap-3 sm:grid-cols-2">
                    @foreach (['customer' => ['Book venues', 'Find and book halls for my events'], 'owner' => ['List my venue', 'Get bookings for my halls and spaces']] as $value => [$heading, $text])
                        <label
                            class="flex cursor-pointer gap-3 rounded-lg border border-zinc-300 p-3 has-checked:border-zinc-900 has-checked:ring-1 has-checked:ring-zinc-900">
                            <input type="radio" name="role" value="{{ $value }}"
                                @checked($role === $value) class="mt-1 h-4 w-4 shrink-0 accent-zinc-900">
                            <span>
                                <span class="block text-sm font-semibold">{{ $heading }}</span>
                                <span class="block text-xs text-zinc-600">{{ $text }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
                @error('role')
                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                @enderror
            </fieldset>

            {{-- Submits this form to the Google route so the chosen role (and business name) are kept. --}}
            <x-button variant="secondary" class="w-full" :formaction="route('auth.google.redirect')" formnovalidate>Sign up with Google</x-button>

            <div class="flex items-center gap-3 text-sm text-zinc-500">
                <span class="h-px flex-1 bg-zinc-300"></span> or with email <span
                    class="h-px flex-1 bg-zinc-300"></span>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-input name="name" label="Full name" autocomplete="name" required />
                <x-input name="phone" type="tel" label="Phone" placeholder="01XXX-XXXXXX" autocomplete="tel"
                    required />
            </div>

            <x-input name="email" type="email" label="Email" placeholder="you@example.com" autocomplete="email"
                required />

            <div class="grid gap-4 sm:grid-cols-2">
                <x-input name="password" type="password" label="Password" placeholder="At least 8 characters"
                    autocomplete="new-password" required />
                <x-input name="password_confirmation" type="password" label="Confirm password"
                    autocomplete="new-password" required />
            </div>

            <div data-show-when="role=owner">
                <x-input name="business_name" label="Business name (venue owners only)"
                    placeholder="e.g. Karim Halls Ltd." />
            </div>

            <x-checkbox name="terms" :checked="(bool) old('terms')">
                <x-slot:label>I agree to the <a href="{{ route('pages.show', 'terms') }}" target="_blank" class="underline underline-offset-4">Terms</a> and
                    <a href="{{ route('pages.show', 'refund-policy') }}" target="_blank" class="underline underline-offset-4">Refund policy</a></x-slot:label>
            </x-checkbox>

            <x-button class="w-full">Create account</x-button>
        </form>



        <p class="mt-6 border-t border-zinc-200 pt-4 text-center text-sm">
            Already have an account? <a href="{{ route('login') }}"
                class="font-semibold underline underline-offset-4">Log in</a>
        </p>
    </x-card>
</x-layouts.focus>
