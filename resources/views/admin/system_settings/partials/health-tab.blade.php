<div class="space-y-4 min-w-0">
  <section class="adm-panel p-4 sm:p-5 space-y-3.5 min-w-0" aria-label="{{ __('Service Health') }}">
    <header class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-slate-400/15 min-w-0">
      <div class="flex flex-wrap items-center gap-2.5 min-w-0">
        <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-cyan-glow/30 bg-cyan-glow/10 text-cyan-glow">
          <x-icon name="radar" :size="16" />
        </span>
        <div class="min-w-0">
          <h2 class="font-display text-sm font-semibold text-slate-100 truncate m-0">{{ __('Service Health') }}</h2>
          <p id="systemHealthUpdated" class="font-mono text-[11px] text-slate-400 tabular-nums" role="status">{{ __('Checking') }}</p>
        </div>
      </div>

      <button
        type="button"
        data-health-refresh
        class="min-h-[40px] sm:min-h-[34px] inline-flex items-center gap-1.5 rounded-full border border-slate-400/20 bg-[#111B33] hover:border-sky-400/50 hover:text-sky-300 px-3 text-xs font-semibold text-slate-200 transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
      >
        <x-icon name="radar" :size="13" class="text-sky-400" />
        <span data-health-spinner class="hidden h-3 w-3 animate-spin rounded-full border border-current border-r-transparent" aria-hidden="true"></span>
        <span>{{ __('Refresh') }}</span>
      </button>
    </header>

    <div
      id="systemHealth"
      data-url="{{ route('admin.health.json', [], false) }}"
      class="grid grid-cols-2 sm:grid-cols-4 gap-2.5"
    >
      @foreach ([
        'mysql' => 'MySQL',
        'redis' => 'Redis',
        'queue_worker' => __('Queue Worker'),
        'scheduler' => __('Scheduler'),
        'soketi' => 'Soketi',
        'payg' => __('Payment Gateway'),
        'wag' => __('WhatsApp Gateway'),
        'ai' => __('AI Engine'),
      ] as $key => $title)
        <article class="adm-panel-elevated p-3 min-w-0 flex flex-col gap-1" data-health-check="{{ $key }}">
          <h3 class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 truncate m-0">{{ $title }}</h3>
          <p data-status class="font-mono text-sm font-semibold text-cyan-glow tabular-nums leading-tight">{{ __('Checking') }}</p>
          <p data-detail class="font-mono text-[11px] text-slate-400 tabular-nums truncate min-h-[1rem]"></p>
        </article>
      @endforeach
    </div>
  </section>

  <section class="adm-table-shell min-w-0" aria-label="{{ __('Failed Jobs') }}">
    <header class="shrink-0 px-4 py-3 border-b border-slate-400/15 bg-[#09101E] flex flex-wrap items-center justify-between gap-2.5 min-w-0">
      <div class="flex flex-wrap items-center gap-2 min-w-0">
        <h2 class="font-display text-sm font-semibold text-slate-50 m-0">{{ __('Failed Jobs') }}</h2>
        <span class="inline-flex items-center justify-center rounded-full border border-slate-400/20 bg-slate-400/10 px-2 py-0.5 font-mono text-[11px] tabular-nums leading-none text-slate-200">{{ $failedJobs->total() }}</span>
      </div>

      @if ($failedJobs->total() > 0)
        <div class="flex flex-wrap items-center gap-2 shrink-0">
          <form action="{{ route('admin.health.jobs.retry-all') }}" method="POST" onsubmit="return confirm({{ json_encode(__('Retry all failed jobs?')) }})">
            @csrf
            <input type="hidden" name="confirm" value="1">
            <x-ui.button type="submit" variant="secondary" size="sm" class="sm:min-h-[34px]">{{ __('Retry All') }}</x-ui.button>
          </form>
          <form action="{{ route('admin.health.jobs.flush') }}" method="POST" onsubmit="return confirm({{ json_encode(__('Remove all failed job records?')) }})">
            @csrf
            <input type="hidden" name="confirm" value="1">
            <x-ui.button type="submit" variant="danger" size="sm" class="sm:min-h-[34px]">{{ __('Flush Failed Jobs') }}</x-ui.button>
          </form>
        </div>
      @endif
    </header>

    @if ($failedJobs->isEmpty())
      <div class="px-4 py-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3 min-w-0">
          <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-emerald-400/35 bg-emerald-500/12 text-emerald-300">
            <x-icon name="check" :size="17" />
          </span>
          <div class="min-w-0">
            <p class="text-sm font-semibold text-slate-100">{{ __('No failed jobs.') }}</p>
            <p class="text-xs text-slate-400">{{ __('All background queue workers are healthy with zero failed jobs.') }}</p>
          </div>
        </div>
        <span class="shrink-0 rounded-full border border-emerald-400/40 bg-emerald-500/18 px-2.5 py-0.5 font-mono text-[10px] font-bold tracking-wider text-emerald-300">
          {{ __('NOMINAL') }}
        </span>
      </div>
    @else
      <div class="overflow-x-auto adm-thin-scroll">
        <table class="cockpit-table-card w-full text-left text-xs text-slate-300 [&_th]:px-3 [&_td]:px-3">
          <thead>
            <tr>
              <th>{{ __('Job') }}</th>
              <th>{{ __('Queue') }}</th>
              <th>{{ __('Failed At') }}</th>
              <th class="text-right">{{ __('Action') }}</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($failedJobs as $job)
              <tr>
                <td data-label="{{ __('Job') }}" class="break-all font-mono text-slate-100">
                  <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Job') }}</span>
                  <span>{{ $job->job_name ?: $job->uuid }}</span>
                  @if ($job->exception_summary)
                    <span class="mt-1 block break-words text-xs text-slate-400">{{ $job->exception_summary }}</span>
                  @endif
                </td>
                <td data-label="{{ __('Queue') }}" class="text-slate-300 whitespace-nowrap">
                  <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Queue') }}</span>
                  {{ $job->connection }} / {{ $job->queue }}
                </td>
                <td data-label="{{ __('Failed At') }}" class="font-mono tabular-nums text-slate-400 whitespace-nowrap">
                  <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Failed At') }}</span>
                  {{ $job->failed_at }}
                </td>
                <td data-label="{{ __('Action') }}" class="text-right">
                  <form action="{{ route('admin.health.jobs.retry', $job->uuid) }}" method="POST" class="inline-flex">
                    @csrf
                    <x-ui.button type="submit" size="sm" variant="secondary" class="sm:min-h-[34px] sm:py-1.5">{{ __('Retry') }}</x-ui.button>
                  </form>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>

      @if ($failedJobs->hasPages())
        <footer class="shrink-0 px-4 py-2.5 lg:pr-[225px] border-t border-slate-400/15 bg-[#09101E]">
          {{ $failedJobs->links() }}
        </footer>
      @endif
    @endif
  </section>
</div>

