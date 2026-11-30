<section class="adm-table-shell lg:flex-1 lg:min-h-0" aria-label="{{ __('Inbound Candidate Roster') }}">
  <header class="shrink-0 px-3.5 sm:px-4 py-2.5 border-b border-slate-400/15 bg-[#09101E] flex flex-col xl:flex-row xl:items-center xl:justify-between gap-2.5 min-w-0">
    <nav class="flex flex-wrap items-center gap-1.5 min-w-0" aria-label="{{ __('Filter applications by status') }}">
      <a
        href="{{ route('admin.invitations.index', $activeSearch ? ['search' => $activeSearch] : []) }}"
        @if($isAllActive) aria-current="page" @endif
        class="adm-tab-pill min-h-[44px] sm:min-h-[34px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400 {{ $isAllActive ? 'is-active' : '' }}"
      >
        <span>{{ __('All') }}</span>
        <span class="inline-flex items-center justify-center rounded-full px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none {{ $isAllActive ? 'bg-sky-400/20 text-sky-200' : 'bg-slate-400/15 text-slate-300' }}">{{ $totalCount }}</span>
      </a>

      <a
        href="{{ route('admin.invitations.index', array_filter(['status' => 'PENDING_REVIEW', 'search' => $activeSearch])) }}"
        @if($activeStatus === 'PENDING_REVIEW') aria-current="page" @endif
        class="adm-tab-pill min-h-[44px] sm:min-h-[34px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400 {{ $activeStatus === 'PENDING_REVIEW' ? 'is-active' : '' }}"
      >
        <span>{{ __('Pending Review') }}</span>
        <span class="inline-flex items-center justify-center rounded-full px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none {{ $activeStatus === 'PENDING_REVIEW' ? 'bg-sky-400/20 text-sky-200' : 'bg-slate-400/15 text-slate-300' }}">{{ $stats['pending'] ?? 0 }}</span>
      </a>

      <a
        href="{{ route('admin.invitations.index', array_filter(['status' => 'INVITATION_SENT', 'search' => $activeSearch])) }}"
        @if($activeStatus === 'INVITATION_SENT') aria-current="page" @endif
        class="adm-tab-pill min-h-[44px] sm:min-h-[34px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400 {{ $activeStatus === 'INVITATION_SENT' ? 'is-active' : '' }}"
      >
        <span>{{ __('Invitation Sent') }}</span>
        <span class="inline-flex items-center justify-center rounded-full px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none {{ $activeStatus === 'INVITATION_SENT' ? 'bg-sky-400/20 text-sky-200' : 'bg-slate-400/15 text-slate-300' }}">{{ $stats['invited'] ?? 0 }}</span>
      </a>

      <a
        href="{{ route('admin.invitations.index', array_filter(['status' => 'EXPIRED', 'search' => $activeSearch])) }}"
        @if($activeStatus === 'EXPIRED') aria-current="page" @endif
        class="adm-tab-pill min-h-[44px] sm:min-h-[34px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400 {{ $activeStatus === 'EXPIRED' ? 'is-active' : '' }}"
      >
        <span>{{ __('Expired') }}</span>
        <span class="inline-flex items-center justify-center rounded-full px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none {{ $activeStatus === 'EXPIRED' ? 'bg-sky-400/20 text-sky-200' : 'bg-slate-400/15 text-slate-300' }}">{{ $stats['expired'] ?? 0 }}</span>
      </a>

      <a
        href="{{ route('admin.invitations.index', array_filter(['status' => 'REGISTERED', 'search' => $activeSearch])) }}"
        @if($activeStatus === 'REGISTERED') aria-current="page" @endif
        class="adm-tab-pill min-h-[44px] sm:min-h-[34px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400 {{ $activeStatus === 'REGISTERED' ? 'is-active' : '' }}"
      >
        <span>{{ __('Registered') }}</span>
        <span class="inline-flex items-center justify-center rounded-full px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none {{ $activeStatus === 'REGISTERED' ? 'bg-sky-400/20 text-sky-200' : 'bg-slate-400/15 text-slate-300' }}">{{ $stats['registered'] ?? 0 }}</span>
      </a>

      <a
        href="{{ route('admin.invitations.index', array_filter(['status' => 'REJECTED', 'search' => $activeSearch])) }}"
        @if($activeStatus === 'REJECTED') aria-current="page" @endif
        class="adm-tab-pill min-h-[44px] sm:min-h-[34px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400 {{ $activeStatus === 'REJECTED' ? 'is-active' : '' }}"
      >
        <span>{{ __('Rejected') }}</span>
        <span class="inline-flex items-center justify-center rounded-full px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none {{ $activeStatus === 'REJECTED' ? 'bg-sky-400/20 text-sky-200' : 'bg-slate-400/15 text-slate-300' }}">{{ $stats['rejected'] ?? 0 }}</span>
      </a>

      @if(! $isAllActive || $activeSearch)
        <a
          href="{{ route('admin.invitations.index') }}"
          class="inline-flex min-h-[44px] sm:min-h-[34px] items-center rounded-full border border-slate-400/20 px-3 py-1 text-xs font-medium text-slate-300 hover:border-sky-400/40 hover:text-slate-50 transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
        >
          {{ __('Clear filter') }}
        </a>
      @endif
    </nav>

    <form method="GET" action="{{ route('admin.invitations.index') }}" class="flex items-center gap-2 w-full xl:w-80 min-w-0 shrink-0">
      @if(! $isAllActive)
        <input type="hidden" name="status" value="{{ $activeStatus }}">
      @endif
      <label for="invitationQueueSearch" class="sr-only">{{ __('Search operator applications') }}</label>
      <input
        id="invitationQueueSearch"
        name="search"
        type="search"
        value="{{ $activeSearch }}"
        class="fc-input flex-1 min-w-0 min-h-[44px] sm:min-h-[36px] text-xs"
        placeholder="{{ __('Search applicant, email, hub...') }}"
      >
      <x-ui.button type="submit" variant="primary" size="sm" icon="search" class="sm:min-h-[36px] shrink-0">
        {{ __('Filter') }}
      </x-ui.button>
    </form>
  </header>

  @if($invitations->isEmpty())
    <div class="flex-1 min-h-0 flex items-center justify-center p-6">
      <x-ui.empty-state
        icon="clipboard"
        :title="__('No operator applications')"
        :description="__('No operator applications currently pending.')"
      />
    </div>
  @else
    <div class="lg:flex-1 lg:min-h-0 overflow-x-auto lg:overflow-y-auto adm-thin-scroll">
      <table class="cockpit-table-card w-full text-left text-xs text-slate-300 [&_th]:px-3 [&_td]:px-3">
        <thead class="lg:sticky lg:top-0 lg:z-10">
          <tr>
            <th>{{ __('Applicant Name') }}</th>
            <th>{{ __('Email & Phone') }}</th>
            <th>{{ __('Scope & Assignment') }}</th>
            <th>{{ __('Status') }}</th>
            <th>{{ __('Token Expiration') }}</th>
            <th class="text-right">{{ __('Actions') }}</th>
          </tr>
        </thead>

        <tbody>
          @foreach($invitations as $inv)
            @php
              $cc = strtoupper((string) ($inv->assigned_country_code ?? ''));
              $slotOccupied = $cc !== '' && in_array($cc, $occupiedCountries ?? [], true);
              $countryName = app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($inv->assigned_country_code) ?: '-';
              $searchText = strtolower(trim(implode(' ', [
                (string) $inv->name,
                (string) $inv->email,
                (string) ($inv->phone ?? ''),
                (string) ($inv->hub_name ?? ''),
                (string) ($inv->city ?? ''),
                $countryName,
                $cc,
                (string) $inv->status,
              ])));
            @endphp
            <tr data-invitation-row data-invitation-search="{{ $searchText }}">
              <td data-label="{{ __('Applicant Name') }}" class="font-semibold text-slate-50 min-w-0">
                <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Applicant Name') }}</span>
                <a
                  href="{{ route('admin.invitations.show', $inv->id) }}"
                  class="inline-flex min-h-[44px] sm:min-h-0 items-center font-semibold text-slate-50 hover:text-sky-300 transition rounded focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
                >
                  {{ $inv->name }}
                </a>
              </td>

              <td data-label="{{ __('Email & Phone') }}" class="min-w-0">
                <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Email & Phone') }}</span>
                <div class="text-xs text-slate-100 truncate max-w-[220px]">{{ $inv->email }}</div>
                <div class="font-mono text-xs text-slate-400 tabular-nums">{{ $inv->phone }}</div>
              </td>

              <td data-label="{{ __('Scope & Assignment') }}" class="min-w-0">
                <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Scope & Assignment') }}</span>
                <div class="flex flex-wrap items-center gap-1.5">
                  <x-ui.badge tone="indigo" size="xs">{{ __('COUNTRY_OPERATOR (ON)') }}</x-ui.badge>
                  @if($slotOccupied && $inv->status !== 'REGISTERED')
                    <x-ui.badge tone="amber" size="xs">{{ __('Slot Occupied') }}</x-ui.badge>
                  @endif
                </div>
                <div class="mt-1 text-xs text-slate-400">
                  {{ $countryName }} &middot; {{ $inv->hub_name }} ({{ $inv->city }})
                </div>
              </td>

              <td data-label="{{ __('Status') }}">
                <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Status') }}</span>
                @if($inv->status === 'PENDING_REVIEW')
                  <x-ui.badge tone="amber" size="xs" dot>{{ __('PENDING REVIEW') }}</x-ui.badge>
                @elseif($inv->status === 'INVITATION_SENT')
                  @if($inv->isExpired())
                    <x-ui.badge tone="slate" size="xs">{{ __('EXPIRED') }}</x-ui.badge>
                  @else
                    <x-ui.badge tone="emerald" size="xs" dot>{{ __('INVITATION SENT') }}</x-ui.badge>
                  @endif
                @elseif($inv->status === 'REGISTERED')
                  <x-ui.badge tone="cyan" size="xs" dot>{{ __('REGISTERED') }}</x-ui.badge>
                @elseif($inv->status === 'EXPIRED')
                  <x-ui.badge tone="slate" size="xs">{{ __('EXPIRED') }}</x-ui.badge>
                @else
                  <x-ui.badge tone="crimson" size="xs">{{ __($inv->status) }}</x-ui.badge>
                @endif
              </td>

              <td data-label="{{ __('Token Expiration') }}">
                <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Token Expiration') }}</span>
                @if($inv->invitation_token)
                  @if($inv->expires_at)
                    <div class="font-mono text-xs font-semibold tabular-nums {{ $inv->isExpired() ? 'text-[#FDA4AF]' : 'text-[#6EE7B7]' }}">
                      {{ $inv->isExpired() ? __('Expired:') : __('Expires:') }} {{ $inv->expires_at->format('d M Y') }}
                    </div>
                  @endif
                  <div class="font-mono text-[11px] text-slate-400 truncate max-w-[140px]">
                    {{ $inv->invitation_token }}
                  </div>
                @else
                  <span class="text-slate-400">-</span>
                @endif
              </td>

              <td data-label="{{ __('Actions') }}" class="text-right">
                <div class="inline-flex flex-wrap items-center justify-start sm:justify-end gap-1.5">
                  <x-ui.button
                    :href="route('admin.invitations.show', $inv->id)"
                    variant="secondary"
                    size="sm"
                    class="sm:min-h-[34px] sm:py-1.5"
                    :aria-label="__('Review application for :name', ['name' => $inv->name])"
                    :title="__('Review Application')"
                  >
                    {{ __('Review') }}
                  </x-ui.button>

                  @if($inv->status === 'PENDING_REVIEW')
                    <form
                      method="POST"
                      action="{{ route('admin.invitations.approve', $inv->id) }}"
                      onsubmit="return confirm({{ json_encode(__('Approve operator application for :name (:country)?', ['name' => $inv->name, 'country' => $cc ?: '-'])) }});"
                    >
                      @csrf
                      <input type="hidden" name="initialize_gateway" value="1">
                      <x-ui.button type="submit" variant="emerald" size="sm" icon="check" class="sm:min-h-[34px] sm:py-1.5">
                        {{ __('Approve') }}
                      </x-ui.button>
                    </form>
                    <form
                      method="POST"
                      action="{{ route('admin.invitations.reject', $inv->id) }}"
                      onsubmit="return confirm({{ json_encode(__('Reject operator application for :name?', ['name' => $inv->name])) }});"
                    >
                      @csrf
                      <x-ui.button
                        type="submit"
                        variant="danger"
                        size="sm"
                        icon="close"
                        class="sm:min-h-[34px] sm:py-1.5"
                        :aria-label="__('Reject application for :name', ['name' => $inv->name])"
                        :title="__('Reject Application')"
                      />
                    </form>
                  @elseif(in_array($inv->status, ['INVITATION_SENT', 'EXPIRED'], true))
                    <form method="POST" action="{{ route('admin.invitations.resend', $inv->id) }}">
                      @csrf
                      <x-ui.button type="submit" variant="primary" size="sm" class="sm:min-h-[34px] sm:py-1.5" :title="__('Renew Token +7 Days')">
                        {{ __('Renew Token') }}
                      </x-ui.button>
                    </form>
                  @endif
                </div>
              </td>
            </tr>
          @endforeach

          <tr id="invitationFilterEmptyRow" class="hidden" hidden style="display: none;">
            <td colspan="6" class="py-8 text-center text-xs text-slate-400">
              {{ __('No applications match the current filter.') }}
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    @if($invitations->hasPages())
      <footer class="shrink-0 px-4 py-2.5 lg:pr-[225px] border-t border-slate-400/15 bg-[#09101E]">
        {{ $invitations->links() }}
      </footer>
    @endif
  @endif
</section>
