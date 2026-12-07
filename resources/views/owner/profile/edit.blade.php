<x-layouts.owner title="Business profile">
    <h1 class="mb-6 text-2xl font-bold sm:text-3xl">Business profile</h1>

    <x-card>
        <form method="POST" action="{{ route('owner.profile.update') }}" enctype="multipart/form-data" class="space-y-4">
            @csrf @method('PUT')

            <div class="flex items-center gap-4">
                <div class="flex h-16 w-16 shrink-0 items-center justify-center overflow-hidden rounded-full bg-zinc-200 text-xl font-bold">
                    @if ($profile->logo)
                        <img src="{{ Storage::disk('public')->url($profile->logo) }}" alt="" class="h-full w-full object-cover">
                    @else
                        {{ mb_substr($profile->business_name, 0, 1) }}
                    @endif
                </div>
                <div>
                    <label for="logo" class="mb-1 block text-xs font-semibold text-zinc-700">Logo (optional, max 2 MB)</label>
                    <input id="logo" type="file" name="logo" accept=".jpg,.jpeg,.png,.webp" class="text-sm file:mr-3 file:rounded-md file:border file:border-zinc-900 file:bg-white file:px-3 file:py-1.5 file:text-sm file:font-semibold">
                    @error('logo') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
            </div>

            <x-input name="business_name" label="Business name" :value="$profile->business_name" required />

            <div class="grid gap-4 sm:grid-cols-2">
                <x-input name="business_phone" type="tel" label="Business phone" :value="$profile->business_phone" placeholder="01XXX-XXXXXX" />
                <x-input name="business_email" type="email" label="Business email" :value="$profile->business_email" />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-input name="address" label="Office address" :value="$profile->address" />
                <x-select name="city_id" label="City" :options="$cities" :value="$profile->city_id" placeholder="Choose a city" />
            </div>

            <x-input name="trade_license_no" label="Trade license number (optional)" :value="$profile->trade_license_no" />
            <x-textarea name="bio" label="About your business (optional)" :value="$profile->bio" rows="4" />

            <x-button>Save profile</x-button>
        </form>
    </x-card>
</x-layouts.owner>
