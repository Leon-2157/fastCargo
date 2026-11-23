@extends('layouts.dashboard')

@section('title', 'System Health — FastCargo')

@section('content')
<div class="space-y-5">
    <x-layout.page-header title="System Health" subtitle="Service availability, queue diagnostics and AI usage." />
    @if (session('success'))
      <x-ui.alert type="success">{{ session('success') }}</x-ui.alert>
    @endif
    @if ($errors->any())
      <x-ui.alert type="danger">{{ $errors->first() }}</x-ui.alert>
    @endif

    <div id="systemHealth" data-url="{{ route('admin.health.json', [], false) }}" class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
      @foreach (['mysql' => 'MySQL', 'redis' => 'Redis', 'queue_worker' => 'Queue Worker', 'scheduler' => 'Scheduler',
        'soketi' => 'Soketi', 'payg' => 'Payment Gateway', 'wag' => 'WhatsApp Gateway', 'ai' => 'AI Engine'] as $key => $title)
        <x-ui.card :title="$title" :data-health-check="$key">
          <p data-status class="font-mono text-cyan-glow">Checking</p>
          <p data-detail class="mt-1 text-xs text-ink-muted"></p>
        </x-ui.card>
      @endforeach
    </div>
    <p id="systemHealthUpdated" class="text-xs text-ink-muted" role="status"></p>

    <x-ui.card title="Failed Jobs" padding="p-4">
      @if ($jobs->total() > 0)
        <div class="mb-3 flex flex-wrap gap-3">
          <form action="{{ route('admin.health.jobs.retry-all') }}" method="POST" onsubmit="return confirm('Retry all failed jobs?')">
            @csrf
            <input type="hidden" name="confirm" value="1">
            <x-ui.button type="submit" variant="secondary">Retry All</x-ui.button>
          </form>
          <form action="{{ route('admin.health.jobs.flush') }}" method="POST" onsubmit="return confirm('Remove all failed job records?')">
            @csrf
            <input type="hidden" name="confirm" value="1">
            <x-ui.button type="submit" variant="crimson">Flush Failed Jobs</x-ui.button>
          </form>
        </div>
      @endif
      <x-ui.table card-mobile>
        <x-slot:head><tr><th>Job</th><th>Queue</th><th>Failed At</th><th>Action</th></tr></x-slot:head>
        @forelse ($jobs as $job)
          <tr>
            <td class="break-all font-mono">{{ $job->uuid }}</td>
            <td>{{ $job->connection }} / {{ $job->queue }}</td>
            <td>{{ $job->failed_at }}</td>
            <td>
              <form action="{{ route('admin.health.jobs.retry', $job->uuid) }}" method="POST">
                @csrf
                <x-ui.button type="submit" size="sm" variant="secondary">Retry</x-ui.button>
              </form>
            </td>
          </tr>
        @empty
          <tr><td colspan="4" class="text-ink-muted">No failed jobs.</td></tr>
        @endforelse
      </x-ui.table>
      {{ $jobs->links() }}
    </x-ui.card>
</div>
@endsection
