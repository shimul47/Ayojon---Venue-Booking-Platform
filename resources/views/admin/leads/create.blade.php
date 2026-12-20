{{-- Admin: a venue business contacted us. --}}
<x-layouts.admin title="Add lead">
    <a href="{{ route('admin.leads.index') }}" class="text-sm underline underline-offset-4">&larr; Leads</a>
    <h1 class="mb-6 mt-2 text-2xl font-bold">Add lead</h1>
    <x-card class="max-w-2xl">
        <form method="POST" action="{{ route('admin.leads.store') }}" class="space-y-4">
            @csrf
            <x-input name="business_name" label="Business name" maxlength="255" required />
            <div class="grid gap-4 sm:grid-cols-2">
                <x-input name="contact_name" label="Contact person (optional)" maxlength="255" />
                <x-select name="city_id" label="City (optional)" :options="$cities" placeholder="Choose a city" />
                <x-input name="phone" type="tel" label="Phone" maxlength="20" />
                <x-input name="email" type="email" label="Email" maxlength="255" />
            </div>
            <x-button>Add lead</x-button>
        </form>
    </x-card>
</x-layouts.admin>
