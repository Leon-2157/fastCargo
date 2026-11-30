@extends('layouts.dashboard')

@section('title', __('notifications.title'))

@section('content')
@php
    $tz = app(\App\Modules\Shared\Services\UserTimezoneService::class);
    $currentAdmin = auth('admin')->user();
@endphp
<div class="w-full min-w-0 flex flex-col gap-4 pb-20">
    <header class="adm-panel px-4 py-3.5 sm:px-5 flex flex-wrap items-center justify-between gap-3">
        <div class="min-w-0 space-y-1">
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="font-display text-lg font-bold tracking-tight text-slate-50">{{ __('notifications.title') }}</h2>
                <x-ui.badge :tone="$unreadCount > 0 ? 'cyan' : 'slate'" size="xs" dot>
                    {{ __('notifications.unread_badge', ['count' => $unreadCount]) }}
                </x-ui.badge>
            </div>
            <p class="text-xs text-slate-300">
                {{ __('Governance alerts for escalations, hub proposals, operator onboarding, and financial actions.') }}
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <a
                href="{{ route('admin.profile.show') }}#notification-preferences"
                class="inline-flex min-h-[44px] sm:min-h-[38px] items-center gap-1.5 rounded-xl border border-slate-400/20 bg-[#111B33] px-3.5 py-1.5 text-xs font-semibold text-slate-100 hover:border-sky-400/50 hover:text-sky-200 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
            >
                <x-icon name="bell" :size="14" class="text-sky-400" />
                <span>{{ __('Manage Notification Preferences') }} &rarr;</span>
            </a>

            @if ($unreadCount > 0)
                <form method="POST" action="{{ route('admin.notifications.read-all') }}">
                    @csrf
                    <x-ui.button type="submit" variant="primary" size="sm" icon="check">
                        {{ __('notifications.mark_all_read') }}
                    </x-ui.button>
                </form>
            @endif
        </div>
    </header>

    <section class="adm-panel p-4 sm:p-5" aria-label="{{ __('notifications.title') }}">
        @if ($notifications->isEmpty())
            <x-ui.empty-state
                icon="bell"
                :title="__('notifications.empty')"
                :description="__('Governance alerts for escalations, hub proposals, operator onboarding, and financial actions.')"
            >
                <x-slot:actions>
                    <a
                        href="{{ route('admin.profile.show') }}#notification-preferences"
                        class="inline-flex min-h-[44px] items-center gap-1.5 rounded-xl border border-sky-400/40 bg-sky-400/15 px-4 py-2 text-xs font-semibold text-sky-300 hover:bg-sky-400/25 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
                    >
                        <span>{{ __('Manage Notification Preferences') }} &rarr;</span>
                    </a>
                </x-slot:actions>
            </x-ui.empty-state>
        @else
            <ul class="divide-y divide-slate-400/15">
                @foreach ($notifications as $note)
                    @php
                        $data = (array) $note->data;
                        $rawTitle = (string) ($data['title'] ?? __('notifications.title'));
                        $rawMessage = (string) ($data['message'] ?? '');
                        $title = isset($activity) ? $activity->localizeNotificationText($rawTitle) : $rawTitle;
                        $message = isset($activity) ? $activity->localizeNotificationText($rawMessage) : $rawMessage;
                        $rawUrl = (string) ($data['url'] ?? '');
                        $parsedUrl = $rawUrl !== '' ? parse_url($rawUrl) : false;
                        $urlPath = is_array($parsedUrl) ? (string) ($parsedUrl['path'] ?? '') : '';
                        $urlHost = is_array($parsedUrl) ? (string) ($parsedUrl['host'] ?? '') : '';
                        $isLocalPath = $urlPath !== ''
                            && str_starts_with($urlPath, '/')
                            && ! str_starts_with($urlPath, '//')
                            && ($urlHost === '' || $urlHost === request()->getHost());
                        $href = $isLocalPath
                            ? $urlPath
                                . (isset($parsedUrl['query']) ? '?' . $parsedUrl['query'] : '')
                                . (isset($parsedUrl['fragment']) ? '#' . $parsedUrl['fragment'] : '')
                            : null;
                        $isUnread = $note->read_at === null;
                        $formattedTime = $note->created_at ? $tz->format($note->created_at, $currentAdmin) : '-';
                    @endphp
                    <li class="flex flex-col gap-3 py-3.5 first:pt-0 last:pb-0 sm:flex-row sm:items-start sm:justify-between">
                        <div class="flex min-w-0 items-start gap-3">
                            <span @class([
                                'mt-0.5 inline-flex size-9 shrink-0 items-center justify-center rounded-xl border',
                                'border-sky-400/40 bg-sky-400/15 text-sky-300' => $isUnread,
                                'border-slate-400/15 bg-[#09101E] text-slate-400' => ! $isUnread,
                            ])>
                                <x-icon name="bell" :size="15" />
                            </span>

                            <div class="min-w-0 space-y-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    @if ($isUnread)
                                        <span class="inline-block size-2 rounded-full bg-sky-400" aria-hidden="true"></span>
                                    @endif
                                    @if ($href)
                                        <a href="{{ $href }}" class="text-sm font-semibold text-sky-300 hover:text-sky-200 hover:underline break-words">
                                            {{ $title }}
                                        </a>
                                    @else
                                        <strong class="text-sm font-semibold text-slate-50 break-words">{{ $title }}</strong>
                                    @endif
                                    @if (! empty($data['tracking_number']))
                                        <span class="rounded-md border border-slate-400/20 bg-[#09101E] px-1.5 py-0.5 font-mono text-[11px] text-slate-300 tabular-nums">
                                            {{ $data['tracking_number'] }}
                                        </span>
                                    @endif
                                    <time datetime="{{ $note->created_at?->toIso8601String() }}" class="font-mono text-[11px] text-slate-400 tabular-nums">
                                        {{ $formattedTime }} ({{ $note->created_at?->diffForHumans() ?? '-' }})
                                    </time>
                                </div>
                                @if ($message !== '')
                                    <p class="text-xs leading-relaxed text-slate-300 break-words">{{ $message }}</p>
                                @endif
                            </div>
                        </div>

                        @if ($isUnread)
                            <form method="POST" action="{{ route('admin.notifications.read', $note->id) }}" class="shrink-0">
                                @csrf
                                <x-ui.button type="submit" variant="secondary" size="sm">
                                    {{ __('notifications.mark_read') }}
                                </x-ui.button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>

            @if ($notifications->hasPages())
                <div class="mt-4 border-t border-slate-400/15 pt-3">
                    {{ $notifications->links() }}
                </div>
            @endif
        @endif
    </section>
</div>
@endsection
