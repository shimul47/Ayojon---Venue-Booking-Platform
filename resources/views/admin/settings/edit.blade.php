{{-- Admin: platform rules, refund policy, and venues with their own commission. --}}
@php
    $days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
    $weekend = array_map('intval', (array) old('weekend_days', $settings['weekend_days'] ?? [5, 6]));
    $rows = old('rules', $rules->map(fn ($rule) => ['days' => $rule->min_days_before, 'percent' => (float) $rule->refund_percent])->all());
@endphp

<x-layouts.admin title="Platform rules">
    <h1 class="text-2xl font-bold sm:text-3xl">Platform rules</h1>
    <p class="mb-6 mt-1 text-sm text-zinc-600">Changes apply from now on. Bookings that exist keep their price, commission rate and refund policy.</p>

    <div class="grid items-start gap-4 xl:grid-cols-2">
        <x-card title="Rules">
            <form method="POST" action="{{ route('admin.settings.update') }}" class="space-y-6">
                @csrf
                @method('PUT')
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-input name="commission_rate" type="number" label="Commission (% of the total price)" :value="$settings['commission_rate'] ?? 5" min="0" max="100" step="0.01" required />
                    <x-input name="commission_due_days_after_event" type="number" label="Commission is due (days after the event)" :value="$settings['commission_due_days_after_event'] ?? 7" min="0" max="365" required />
                    <x-input name="owner_response_hours" type="number" label="Owner answers within (hours)" :value="$settings['owner_response_hours'] ?? 24" min="1" max="168" required />
                    <x-input name="payment_window_hours" type="number" label="Customer pays within (hours)" :value="$settings['payment_window_hours'] ?? 12" min="1" max="168" required />
                    <x-select name="payout_release_trigger" label="Owner payouts become ready" :value="$settings['payout_release_trigger'] ?? 'after_event'"
                              :options="['after_event' => 'After the event', 'on_confirmation' => 'As soon as the customer has paid']" />
                    <div data-show-when="payout_release_trigger=after_event">
                        <x-input name="payout_release_days_after_event" type="number" label="Days after the event" :value="$settings['payout_release_days_after_event'] ?? 1" min="0" max="90" required />
                    </div>
                </div>
                <fieldset>
                    <legend class="mb-2 text-xs font-semibold text-zinc-700">Weekend days (venues can have a weekend price)</legend>
                    <div class="flex flex-wrap gap-x-5 gap-y-2">
                        @foreach ($days as $number => $day) <x-checkbox name="weekend_days[]" :value="$number" :label="$day" :checked="in_array($number, $weekend, true)" /> @endforeach
                    </div>
                    @error('weekend_days') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </fieldset>
                <x-input name="support_email" type="email" label="Support email (shown on the contact page)" :value="$settings['support_email'] ?? ''" maxlength="255" required />
                <x-button>Save rules</x-button>
            </form>
        </x-card>

        <div class="space-y-4">
            <x-card title="Refund policy">
                <p class="mb-4 text-sm text-zinc-600">How much of the down payment a customer gets back when they cancel at least this many days before the event. Later than the last rule means no refund.</p>
                <form method="POST" action="{{ route('admin.settings.refund-policy') }}" class="space-y-4" data-confirm="Change the refund policy for new bookings?">
                    @csrf
                    @method('PUT')
                    <div data-repeater class="space-y-3">
                        <div data-repeater-list class="space-y-3">
                            @foreach ($rows as $index => $row)
                                @include('admin.settings._rule', ['index' => $index, 'days' => $row['days'] ?? '', 'percent' => $row['percent'] ?? ''])
                            @endforeach
                        </div>
                        <template data-repeater-template>@include('admin.settings._rule', ['index' => '__INDEX__', 'days' => '', 'percent' => ''])</template>
                        <x-button type="button" variant="secondary" size="sm" data-repeater-add>+ Add a rule</x-button>
                    </div>
                    @error('rules') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
                    <x-button>Save refund policy</x-button>
                </form>
            </x-card>

            <x-card title="Commission for single venues">
                <p class="mb-4 text-sm text-zinc-600">A venue can pay another rate than {{ (float) ($settings['commission_rate'] ?? 5) }}%. Leave the rate empty to go back to it.</p>
                @if ($overrides->isNotEmpty())
                    <ul class="mb-4 divide-y divide-zinc-200 text-sm">
                        @foreach ($overrides as $venue)
                            <li class="flex items-center justify-between gap-3 py-2"><span>{{ $venue->name }}</span><span class="font-semibold">{{ (float) $venue->commission_rate_override }}%</span></li>
                        @endforeach
                    </ul>
                @endif
                <form method="POST" action="{{ route('admin.settings.venue-commission') }}" class="flex flex-wrap items-end gap-3">
                    @csrf
                    @method('PUT')
                    <div class="min-w-48 flex-1"><x-select name="venue_id" label="Venue" :options="$venues" placeholder="Choose a venue" required /></div>
                    <div class="w-28"><x-input name="rate" type="number" label="Rate (%)" min="0" max="100" step="0.01" /></div>
                    <x-button variant="secondary">Save</x-button>
                </form>
            </x-card>
        </div>
    </div>
</x-layouts.admin>
