@extends('layouts.dashboard')

@section('title', __('notifications.title'))
@section('align-dashboard-content', '1')

@php
    $tz = app(\App\Modules\Shared\Services\UserTimezoneService::class);
    $currentUser = auth('customer')->user();
@endphp

@section('content')
<div class="flex min-w-0 flex-1 flex-col gap-3 pb-6">
    <div class="fc-glass-panel flex flex-wrap items-center justify-between gap-3 px-4 py-3.5">
        <div class="min-w-0 space-y-1">
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="font-display text-lg font-bold tracking-tight text-ink-primary">{{ __('notifications.title') }}</h2>
                <x-ui.badge :tone="$unreadCount > 0 ? 'cyan' : 'slate'" size="xs" dot>
                    {{ __('notifications.unread_badge', ['count' => $unreadCount]) }}
                </x-ui.badge>
            </div>
            <p class="text-xs text-ink-muted">{{ __('View and manage your shipment alerts and account notifications.') }}</p>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <a
                href="{{ route('customer.profile.show') }}#notification-preferences"
                class="inline-flex min-h-[38px] items-center gap-1.5 rounded-lg border border-border-hairline bg-surface-1 px-3 py-1.5 text-xs font-semibold text-blue-700 hover:border-blue-300 hover:bg-slate-50 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
            >
                <x-icon name="bell" :size="14" />
                <span>{{ __('Manage Notification Preferences') }} &rarr;</span>
            </a>

            @if ($unreadCount > 0)
                <form method="POST" action="{{ route('customer.notifications.read-all') }}">
                    @csrf
                    <x-ui.button type="submit" variant="primary" size="sm" icon="check">
                        {{ __('notifications.mark_all_read') }}
                    </x-ui.button>
                </form>
            @endif
        </div>
    </div>

    <x-ui.card :title="__('Notification History')" icon="bell" padding="p-4">
        @if ($notifications->isEmpty())
            <x-ui.empty-state icon="bell" :title="__('notifications.empty')" :description="__('View and manage your shipment alerts and account notifications.')">
                <x-slot:actions>
                    <a
                        href="{{ route('customer.profile.show') }}#notification-preferences"
                        class="inline-flex min-h-[40px] items-center gap-1.5 rounded-lg border border-blue-200 bg-blue-50 px-3.5 py-2 text-xs font-semibold text-blue-700 hover:bg-blue-100 transition"
                    >
                        <span>{{ __('Manage Notification Preferences') }} &rarr;</span>
                    </a>
                </x-slot:actions>
            </x-ui.empty-state>
        @else
            <ul class="divide-y divide-border-subtle">
                @foreach ($notifications as $note)
                    @php
                        $data = (array) $note->data;
                        $rawTitle = (string) ($data['title'] ?? __('notifications.title'));
                        $rawMessage = (string) ($data['message'] ?? '');
                        $title = isset($activity) ? $activity->localizeNotificationText($rawTitle) : $rawTitle;
                        $message = isset($activity) ? $activity->localizeNotificationText($rawMessage) : $rawMessage;
                        $rawUrl = (string) ($data['url'] ?? '');
                        $parsedUrl = parse_url($rawUrl);
                        $path = $parsedUrl['path'] ?? '';
                        $query = isset($parsedUrl['query']) && $parsedUrl['query'] !== '' ? '?' . $parsedUrl['query'] : '';
                        $fragment = isset($parsedUrl['fragment']) && preg_match('/^[a-zA-Z0-9_-]+$/', $parsedUrl['fragment'])
                            ? '#' . $parsedUrl['fragment']
                            : '';
                        $href = preg_match('~^/(?:invoices|bookings|tracking)(?:/[a-zA-Z0-9_-]+)?/?$~D', $path)
                            ? $path . $query . $fragment
                            : null;
                        $isUnread = $note->read_at === null;
                        $formattedTime = $note->created_at ? $tz->format($note->created_at, $currentUser, 'd M Y, H:i T') : '-';
                    @endphp
                    <li class="flex flex-col gap-2 py-3 first:pt-0 last:pb-0 sm:flex-row sm:items-start sm:justify-between">
                        <div class="flex min-w-0 items-start gap-3">
                            <span @class([
                                'mt-0.5 inline-flex size-8 shrink-0 items-center justify-center rounded-lg border',
                                'border-blue-200 bg-blue-50 text-blue-700' => $isUnread,
                                'border-slate-200 bg-slate-50 text-slate-500' => ! $isUnread,
                            ])>
                                <x-icon name="bell" :size="15" />
                            </span>

                            <div class="min-w-0 space-y-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    @if ($isUnread)
                                        <span class="inline-block size-2 rounded-full bg-blue-600" aria-hidden="true"></span>
                                    @endif
                                    @if ($href)
                                        <a
                                            href="{{ $href }}"
                                            @if ($isUnread) data-mark-read-on-click="{{ route('customer.notifications.read', $note->id) }}" @endif
                                            class="text-sm font-semibold text-blue-700 hover:underline"
                                        >{{ $title }}</a>
                                    @else
                                        <strong class="text-sm font-semibold text-ink-primary">{{ $title }}</strong>
                                    @endif
                                    <time datetime="{{ $note->created_at?->toIso8601String() }}" class="font-mono text-[11px] text-ink-muted tabular-nums">
                                        {{ $formattedTime }}
                                    </time>
                                </div>
                                @if ($message !== '')
                                    <p class="text-xs leading-relaxed text-ink-secondary break-words">{{ $message }}</p>
                                @endif
                            </div>
                        </div>

                        @if ($isUnread)
                            <form method="POST" action="{{ route('customer.notifications.read', $note->id) }}" class="shrink-0">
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
                <div class="mt-4 border-t border-border-subtle pt-3">
                    {{ $notifications->links() }}
                </div>
            @endif
        @endif
    </x-ui.card>
</div>
@endsection
