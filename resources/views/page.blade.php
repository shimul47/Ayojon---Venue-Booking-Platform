{{-- A content page: terms, refund policy, privacy, about, contact. --}}
<x-layouts.public :title="$page->title()">
    <article class="mx-auto max-w-3xl">
        <h1 class="text-2xl font-bold sm:text-3xl">{{ $page->title() }}</h1>
        <x-card class="mt-6">
            @if ($rules->isNotEmpty())
                <h2 class="text-lg font-semibold">What you get back</h2>
                <ul class="mb-6 mt-2 list-disc space-y-1 pl-5 text-sm">
                    @foreach ($rules as $rule) <li>{{ $rule->sentence() }}</li> @endforeach
                </ul>
            @endif
            <div class="markdown">{{ $page->html() }}</div>
            @if ($email)
                <p class="mt-6 text-sm"><span class="font-semibold">Email:</span> <a href="mailto:{{ $email }}" class="underline underline-offset-4">{{ $email }}</a></p>
            @endif
        </x-card>
    </article>
</x-layouts.public>
