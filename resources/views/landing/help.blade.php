@extends('layouts.landing')

@section('title', __('Help Center'))
@section('body-attrs', 'data-global-starfield')

@section('content')
    <section class="mx-auto max-w-4xl space-y-5 px-4 py-12 sm:py-16" data-help-center>
        <header class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="font-display text-3xl font-semibold text-ink-primary">{{ __('Help Center') }}</h1>
                <p class="mt-2 text-ink-secondary">{{ __('Find guidance on booking, customs, payments, and claims.') }}</p>
            </div>
            <x-ui.button :href="route('customer.dashboard', ['tour' => 1])" variant="secondary">{{ __('Replay Tour') }}</x-ui.button>
        </header>
        <x-ui.input name="article_search" :label="__('Search articles')" type="search" data-help-search />
        <p class="text-sm text-ink-secondary" data-help-empty hidden role="status">{{ __('No articles match your search.') }}</p>
        <div class="grid gap-3">
            @foreach ($articles as $article)
                <details id="{{ $article->slug }}" data-help-article class="fc-glass-panel fc-spacex-frame rounded-xl p-4">
                    <summary class="cursor-pointer font-semibold text-cyan-glow">{{ $article->title }}</summary>
                    <p class="mt-3 text-xs font-semibold text-ink-muted">{{ __(ucfirst(strtolower($article->category))) }}</p>
                    <div class="mt-2 space-y-2 break-words text-sm leading-relaxed text-ink-secondary">
                        {!! \Illuminate\Support\Str::markdown($article->body_markdown, ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}
                    </div>
                </details>
            @endforeach
        </div>
    </section>
@endsection
