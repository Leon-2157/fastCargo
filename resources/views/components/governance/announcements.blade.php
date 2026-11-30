@props(['audience'])

@php($announcements = \App\Modules\Shared\Models\SystemAnnouncement::forAudience($audience)->latest()->limit(5)->get())
@if ($announcements->isNotEmpty())
    <div @class([
        'w-full min-w-0 shrink-0 max-h-32 overflow-y-auto space-y-1.5 pt-2',
        'px-3.5 sm:px-4' => strtoupper((string) $audience) !== 'CUSTOMER',
    ])>
        @foreach ($announcements as $announcement)
            <div data-announcement="{{ $announcement->severity === 'INFO' ? $announcement->id.'-'.$announcement->updated_at->timestamp : '' }}" class="w-full min-w-0">
                <x-ui.alert :type="match($announcement->severity) { 'CRITICAL' => 'danger', 'WARNING' => 'warning', default => 'info' }"
                    :title="$announcement->title" :dismissible="$announcement->severity === 'INFO'" class="py-2 text-xs">
                    <p class="whitespace-pre-line break-words text-xs">{{ $announcement->message }}</p>
                </x-ui.alert>
            </div>
        @endforeach
    </div>
@endif
