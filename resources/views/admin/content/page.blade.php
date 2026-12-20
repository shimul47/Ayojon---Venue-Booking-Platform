{{-- Admin: edit one content page. --}}
<x-layouts.admin :title="'Edit '.$page->title()">
    <a href="{{ route('admin.content.pages') }}" class="text-sm underline underline-offset-4">&larr; Pages and content</a>
    <div class="mb-6 mt-2 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-bold">{{ $page->title() }}</h1>
        <x-button :href="route('pages.show', $page->slug)" variant="secondary" size="sm">View page</x-button>
    </div>
    <x-card class="max-w-4xl">
        <form method="POST" action="{{ route('admin.content.pages.update', $page->slug) }}" class="space-y-4">
            @csrf
            @method('PUT')
            <x-textarea name="body" label="Text" :value="$page->body" rows="24" maxlength="20000" required class="font-mono" />
            <p class="text-xs text-zinc-600">
                Start a line with ## for a heading or - for a list. Write **bold** and [a link](https://example.com).
                @if ($page->slug === 'refund-policy') The refund percentages are added above the text automatically. @endif
                @if ($page->slug === 'contact') The support email from the platform rules is added below the text. @endif
            </p>
            <x-button>Save and publish</x-button>
        </form>
    </x-card>
</x-layouts.admin>
