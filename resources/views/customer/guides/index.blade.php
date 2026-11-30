@extends('layouts.dashboard')

@section('title', __('Shipment guides'))

@section('content')
    <section class="w-full min-w-0 space-y-4">
        <h1 class="text-2xl font-semibold">{{ __('Shipment guides') }}</h1>
        @forelse ($articles as $article)
            <article id="{{ $article->slug }}" class="rounded-xl border border-border-subtle bg-surface-0 p-4 sm:p-5">
                <h2 class="text-lg font-semibold text-ink-primary">{{ $article->title }}</h2>
                <p class="mt-1 text-sm text-ink-secondary">{{ __($article->category) }}</p>
                <div class="mt-3 space-y-3 break-words text-sm text-ink-secondary [&_a]:underline [&_ul]:list-disc [&_ul]:pl-5 [&_ol]:list-decimal [&_ol]:pl-5">
                    {!! \Illuminate\Support\Str::markdown($article->body_markdown, ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}
                </div>
            </article>
        @empty
            <x-ui.empty-state icon="info" :title="__('There are no published guides in this language.')" />
        @endforelse
        {{ $articles->links() }}
    </section>
@endsection
