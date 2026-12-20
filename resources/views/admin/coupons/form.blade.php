{{-- Admin: create or edit a coupon. --}}
@use('App\Enums\CouponType')
@php($title = $coupon->exists ? 'Edit '.$coupon->code : 'New coupon')

<x-layouts.admin :title="$title">
    <a href="{{ route('admin.coupons.index') }}" class="text-sm underline underline-offset-4">&larr; Coupons</a>
    <h1 class="mb-6 mt-2 text-2xl font-bold sm:text-3xl">{{ $title }}</h1>

    <form method="POST" action="{{ $coupon->exists ? route('admin.coupons.update', $coupon) : route('admin.coupons.store') }}" class="max-w-3xl space-y-4">
        @csrf
        @if ($coupon->exists) @method('PUT') @endif

        <x-card title="Discount on the down payment">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-input name="code" label="Code" :value="$coupon->code" maxlength="30" hint="Letters, numbers, - and _" required />
                <x-input name="description" label="Note for admins (optional)" :value="$coupon->description" maxlength="255" />
                <x-select name="type" label="Type" :value="$coupon->type?->value"
                          :options="collect(CouponType::cases())->mapWithKeys(fn ($t) => [$t->value => $t->label()])" />
                <x-input name="value" type="number" step="0.01" min="0.01" label="Amount or percentage" :value="$coupon->value" required />
                <x-input name="max_discount" type="number" step="0.01" min="0.01" label="Maximum discount in ৳ (optional)" :value="$coupon->max_discount" />
            </div>
            <p class="mt-3 text-xs text-zinc-500">The platform pays for the discount. The owner still receives the full down payment.</p>
        </x-card>

        <x-card title="Conditions (all optional)">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-input name="min_booking_total" type="number" step="0.01" min="0.01" label="Minimum booking total in ৳" :value="$coupon->min_booking_total" />
                <x-select name="venue_id" label="Only this venue" :value="$coupon->venue_id" :options="$venues" placeholder="Any venue" />
                <x-select name="category_id" label="Only this venue type" :value="$coupon->category_id" :options="$categories" placeholder="Any type" />
                <x-input name="starts_on" type="date" label="First day" :value="$coupon->starts_on?->toDateString()" />
                <x-input name="ends_on" type="date" label="Last day" :value="$coupon->ends_on?->toDateString()" />
                <x-input name="usage_limit" type="number" min="1" label="Total uses" :value="$coupon->usage_limit" />
                <x-input name="per_customer_limit" type="number" min="1" label="Uses per customer" :value="$coupon->per_customer_limit" />
            </div>
        </x-card>

        <x-checkbox name="is_active" label="Active: customers can use this coupon" :checked="(bool) (session()->hasOldInput() ? old('is_active') : $coupon->is_active)" />

        <div><x-button>Save coupon</x-button></div>
    </form>
</x-layouts.admin>
