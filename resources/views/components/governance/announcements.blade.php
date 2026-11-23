@props(['audience'])

@php($announcements = \App\Modules\Shared\Models\SystemAnnouncement::forAudience($audience)->latest()->limit(5)->get())
@foreach ($announcements as $announcement)
    <div data-announcement="{{ $announcement->severity === 'INFO' ? $announcement->id.'-'.$announcement->updated_at->timestamp : '' }}" class="mx-auto w-full px-4 py-1 sm:px-5">
        <x-ui.alert :type="match($announcement->severity) { 'CRITICAL' => 'danger', 'WARNING' => 'warning', default => 'info' }"
            :title="$announcement->title" :dismissible="$announcement->severity === 'INFO'" class="py-2">
            <p class="whitespace-pre-line break-words">{{ $announcement->message }}</p>
        </x-ui.alert>
    </div>
@endforeach
