{{-- Admin: one commission. Record an offline payment, or waive it. --}}
@use('App\Enums\CommissionStatus')
@use('App\Enums\TransferMethod')
@php
    $booking = $commission->booking;
@endphp

<x-layouts.admin :title="'Commission for '.$booking->booking_code">
    <a href="{{ route('admin.commissions.index') }}" class="text-sm underline underline-offset-4">&larr; Commission</a>

    <div class="mt-2 flex flex-wrap items-center gap-3">
        <h1 class="text-2xl font-bold">{{ taka($commission->amount) }} for {{ $booking->booking_code }}</h1>
        <x-badge :variant="$commission->isOverdue() ? 'danger' : ($commission->status === CommissionStatus::Unpaid ? 'warning' : 'success')">{{ $commission->isOverdue() ? 'Overdue' : $commission->status->label() }}</x-badge>
    </div>

    <div class="mt-6 grid gap-4 xl:grid-cols-[1fr_22rem]">
        <x-card title="Commission">
            <dl class="grid gap-3 text-sm sm:grid-cols-2">
                <div><dt class="text-xs font-semibold text-zinc-500">Owner</dt><dd>{{ $commission->owner->ownerProfile?->business_name ?? $commission->owner->name }}<span class="block break-all text-zinc-600">{{ $commission->owner->email }}</span></dd></div>
                <div><dt class="text-xs font-semibold text-zinc-500">Event</dt><dd>{{ $booking->venue->name }} · {{ $booking->whenLabel() }}</dd></div>
                <div><dt class="text-xs font-semibold text-zinc-500">Booking total</dt><dd>{{ taka($booking->total_price) }}, {{ rtrim(rtrim((string) $booking->commission_rate, '0'), '.') }}% commission</dd></div>
                <div><dt class="text-xs font-semibold text-zinc-500">Due</dt><dd>{{ $commission->due_on->format('j M Y') }}</dd></div>
                @if ($commission->paid_at)
                    <div class="sm:col-span-2"><dt class="text-xs font-semibold text-zinc-500">Paid</dt><dd class="break-all">{{ $commission->paid_at->format('j M Y, g:i A') }}, {{ $commission->method === 'stripe' ? 'online' : TransferMethod::from($commission->method)->label() }}, transaction {{ $commission->transaction_id }}</dd></div>
                @endif
                @if ($commission->note) <div class="sm:col-span-2"><dt class="text-xs font-semibold text-zinc-500">Note</dt><dd>{{ $commission->note }}</dd></div> @endif
                @if ($commission->recordedBy) <div class="sm:col-span-2 text-xs text-zinc-500">Recorded by {{ $commission->recordedBy->name }}</div> @endif
            </dl>
        </x-card>

        @if ($commission->status === CommissionStatus::Unpaid)
            <aside class="space-y-4">
                <x-card title="Record a payment">
                    <p class="text-sm text-zinc-600">For money that arrived outside the website. Online payments are recorded automatically.</p>
                    <form method="POST" action="{{ route('admin.commissions.paid', $commission) }}" class="mt-3 space-y-3" data-confirm="Did {{ taka($commission->amount) }} arrive?">
                        @csrf
                        <x-select name="method" label="Paid by" :options="TransferMethod::options()" />
                        <x-input name="transaction_id" label="Transaction ID" minlength="4" maxlength="100" autocomplete="off" required />
                        <x-button class="w-full">Record payment</x-button>
                    </form>
                </x-card>
                <x-card title="Waive it">
                    <p class="text-sm text-zinc-600">For example when the event did not take place.</p>
                    <form method="POST" action="{{ route('admin.commissions.waive', $commission) }}" class="mt-3 space-y-3" data-confirm="The owner will not have to pay this. Continue?">
                        @csrf
                        <x-input name="note" label="Reason (the owner sees this)" minlength="5" maxlength="255" required />
                        <x-button variant="secondary" class="w-full">Waive</x-button>
                    </form>
                </x-card>
            </aside>
        @endif
    </div>
</x-layouts.admin>
