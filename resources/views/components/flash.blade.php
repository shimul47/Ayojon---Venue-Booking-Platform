{{-- Shows one-time messages set with ->with('status', '...') or ->with('error', '...'). --}}
@if (session('status'))
    <div role="status" class="mb-4 rounded-md border border-zinc-300 bg-white px-4 py-3 text-sm">
        {{ session('status') }}
    </div>
@endif

@if (session('error'))
    <div role="alert" class="mb-4 rounded-md border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">
        {{ session('error') }}
    </div>
@endif
