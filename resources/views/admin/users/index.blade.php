@extends('layouts.dashboard')

@section('title', __('Network User Directory'))
@section('admin-viewport-lock', '1')

@section('content')
@php
  $currentAdminId = (string) auth('admin')->id();
  $activeRole = request('role');
  $activeStatus = request('status');
  $searchQuery = request('search');
  $isAllRole = ! $activeRole || $activeRole === 'ALL';
  $hasFilters = filled($searchQuery) || (filled($activeStatus) && $activeStatus !== 'ALL');
  $preservedFilters = array_filter([
    'search' => $searchQuery,
    'status' => ($activeStatus && $activeStatus !== 'ALL') ? $activeStatus : null,
  ]);
@endphp

<div class="w-full min-w-0 flex flex-col gap-3 lg:flex-1 lg:min-h-0">
  <span class="sr-only">{{ __('Network User Directory') }}</span>

  <section class="adm-table-shell lg:flex-1 lg:min-h-0" aria-label="{{ __('All Registered Users') }}">
    <header class="shrink-0 px-3.5 sm:px-4 py-2.5 border-b border-slate-400/15 bg-[#09101E] flex flex-col xl:flex-row xl:items-center xl:justify-between gap-2.5 min-w-0">
      <div class="flex flex-wrap items-center gap-1.5 min-w-0" role="group" aria-label="{{ __('Filter users by role') }}">
        <a
          href="{{ route('admin.users.index', $preservedFilters) }}"
          @if($isAllRole) aria-current="page" @endif
          class="adm-tab-pill min-h-[44px] sm:min-h-[34px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400 {{ $isAllRole ? 'is-active' : '' }}"
        >
          <span>{{ __('All') }}</span>
          @if($isAllRole)
            <span class="inline-flex items-center justify-center rounded-full bg-sky-400/20 px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none text-sky-200">{{ $users->total() }}</span>
          @endif
        </a>

        <a
          href="{{ route('admin.users.index', array_merge(['role' => 'RETAIL_CUSTOMER'], $preservedFilters)) }}"
          @if($activeRole === 'RETAIL_CUSTOMER') aria-current="page" @endif
          class="adm-tab-pill min-h-[44px] sm:min-h-[34px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400 {{ $activeRole === 'RETAIL_CUSTOMER' ? 'is-active' : '' }}"
        >
          <span>{{ __('Customer') }}</span>
          @if($activeRole === 'RETAIL_CUSTOMER')
            <span class="inline-flex items-center justify-center rounded-full bg-sky-400/20 px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none text-sky-200">{{ $users->total() }}</span>
          @endif
        </a>

        <a
          href="{{ route('admin.users.index', array_merge(['role' => 'OPERATOR_USER'], $preservedFilters)) }}"
          @if($activeRole === 'OPERATOR_USER') aria-current="page" @endif
          class="adm-tab-pill min-h-[44px] sm:min-h-[34px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400 {{ $activeRole === 'OPERATOR_USER' ? 'is-active' : '' }}"
        >
          <span>{{ __('Operator') }}</span>
          @if($activeRole === 'OPERATOR_USER')
            <span class="inline-flex items-center justify-center rounded-full bg-sky-400/20 px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none text-sky-200">{{ $users->total() }}</span>
          @endif
        </a>

        <a
          href="{{ route('admin.users.index', array_merge(['role' => 'ADMIN_USER'], $preservedFilters)) }}"
          @if($activeRole === 'ADMIN_USER') aria-current="page" @endif
          class="adm-tab-pill min-h-[44px] sm:min-h-[34px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400 {{ $activeRole === 'ADMIN_USER' ? 'is-active' : '' }}"
        >
          <span>{{ __('Admin') }}</span>
          @if($activeRole === 'ADMIN_USER')
            <span class="inline-flex items-center justify-center rounded-full bg-sky-400/20 px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none text-sky-200">{{ $users->total() }}</span>
          @endif
        </a>
      </div>

      <form method="GET" action="{{ route('admin.users.index') }}" class="flex flex-wrap sm:flex-nowrap items-center gap-2 min-w-0 shrink-0">
        @if(! $isAllRole)
          <input type="hidden" name="role" value="{{ $activeRole }}">
        @endif

        <label for="user_search" class="sr-only">{{ __('Search users by name, email, or phone') }}</label>
        <input
          type="text"
          id="user_search"
          name="search"
          value="{{ $searchQuery }}"
          class="fc-input min-h-[44px] sm:min-h-[36px] w-full sm:w-52 lg:w-56 text-xs"
          placeholder="{{ __('Search name, email, phone...') }}"
        >

        <select
          name="status"
          class="fc-select min-h-[44px] sm:min-h-[36px] w-full sm:w-auto text-xs"
          aria-label="{{ __('Filter by status') }}"
        >
          <option value="ALL">{{ __('All Status') }}</option>
          @foreach(['ACTIVE' => __('ACTIVE'), 'SUSPENDED' => __('SUSPENDED'), 'BLACKLISTED' => __('BLACKLISTED')] as $st => $stLabel)
            <option value="{{ $st }}" @selected($activeStatus === $st)>{{ $stLabel }}</option>
          @endforeach
        </select>

        <div class="flex items-center gap-1.5 shrink-0">
          <x-ui.button
            type="submit"
            variant="primary"
            size="sm"
            icon="search"
            class="sm:min-h-[36px]"
            :aria-label="__('Search users')"
          >{{ __('Search') }}</x-ui.button>

          @if($hasFilters)
            <x-ui.button
              :href="route('admin.users.index', array_filter(['role' => ! $isAllRole ? $activeRole : null]))"
              variant="secondary"
              size="sm"
              icon="close"
              class="sm:min-h-[36px]"
              :aria-label="__('Clear search')"
              :title="__('Clear search')"
            />
          @endif
        </div>
      </form>
    </header>

    @if($users->isEmpty())
      <div class="flex-1 min-h-0 flex items-center justify-center p-6">
        <x-ui.empty-state
          icon="users"
          :title="__('No matching users found')"
          :description="__('No matching users found for the current filter.')"
        />
      </div>
    @else
      <div class="lg:flex-1 lg:min-h-0 overflow-x-auto lg:overflow-y-auto adm-thin-scroll">
        <table class="cockpit-table-card w-full text-left text-xs text-slate-300 [&_th]:px-3 [&_td]:px-3">
          <thead class="lg:sticky lg:top-0 lg:z-10">
            <tr>
              <th>{{ __('User Name') }}</th>
              <th>{{ __('Email') }}</th>
              <th>{{ __('Role / Classification') }}</th>
              <th>{{ __('Account Status') }}</th>
              <th>{{ __('Joined') }}</th>
              <th class="text-right">{{ __('Actions') }}</th>
            </tr>
          </thead>

          <tbody>
            @foreach($users as $u)
              @php
                $isSelf = (string) $u->id === $currentAdminId;
                $roleTone = match($u->user_type) {
                  'ADMIN_USER' => 'crimson',
                  'OPERATOR_USER' => 'amber',
                  default => 'slate',
                };
              @endphp
              <tr>
                <td data-label="{{ __('User Name') }}" class="min-w-0">
                  <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('User Name') }}</span>
                  <div class="flex flex-wrap items-center gap-1.5">
                    <a
                      href="{{ route('admin.users.show', $u->id) }}"
                      class="inline-flex min-h-[44px] sm:min-h-0 items-center font-semibold text-slate-50 hover:text-sky-300 transition rounded focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
                    >
                      {{ $u->name }}
                    </a>
                    @if($isSelf)
                      <x-ui.badge tone="cyan" size="xs">{{ __('You') }}</x-ui.badge>
                    @endif
                  </div>
                </td>

                <td data-label="{{ __('Email') }}" class="text-xs text-slate-300 min-w-0">
                  <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Email') }}</span>
                  <span class="block truncate max-w-[240px]">{{ $u->email }}</span>
                </td>

                <td data-label="{{ __('Role / Classification') }}">
                  <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Role / Classification') }}</span>
                  <x-ui.badge :tone="$roleTone" size="xs">{{ __(str_replace('_', ' ', (string) $u->user_type)) }}</x-ui.badge>
                </td>

                <td data-label="{{ __('Account Status') }}">
                  <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Account Status') }}</span>
                  <x-ui.badge :status="$u->status" size="xs" dot>{{ __(str_replace('_', ' ', (string) $u->status)) }}</x-ui.badge>
                </td>

                <td data-label="{{ __('Joined') }}" class="font-mono text-xs tabular-nums text-slate-400 whitespace-nowrap">
                  <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Joined') }}</span>
                  {{ $u->created_at?->format('d M Y') ?? '-' }}
                </td>

                <td data-label="{{ __('Actions') }}" class="text-right">
                  <div class="inline-flex flex-wrap items-center justify-start sm:justify-end gap-1.5">
                    <x-ui.button :href="route('admin.users.show', $u->id)" variant="secondary" size="sm" class="sm:min-h-[34px] sm:py-1.5">
                      {{ __('Inspect') }}
                    </x-ui.button>

                    @if(!$isSelf)
                      @if($u->status === 'ACTIVE')
                        <form
                          method="POST"
                          action="{{ route('admin.users.suspend', $u->id) }}"
                          onsubmit="return confirm({{ json_encode(__('Suspend user access for :email?', ['email' => $u->email])) }});"
                        >
                          @csrf
                          <x-ui.button
                            type="submit"
                            variant="amber"
                            size="sm"
                            class="sm:min-h-[34px] sm:py-1.5"
                            :aria-label="__('Suspend :email', ['email' => $u->email])"
                            :title="__('Suspend User')"
                          >
                            {{ __('Suspend') }}
                          </x-ui.button>
                        </form>
                      @elseif($u->status === 'SUSPENDED' || $u->status === 'BLACKLISTED')
                        <form method="POST" action="{{ route('admin.users.restore', $u->id) }}">
                          @csrf
                          <x-ui.button
                            type="submit"
                            variant="emerald"
                            size="sm"
                            class="sm:min-h-[34px] sm:py-1.5"
                            :aria-label="__('Restore :email', ['email' => $u->email])"
                            :title="__('Restore User')"
                          >
                            {{ __('Restore') }}
                          </x-ui.button>
                        </form>
                      @endif
                    @endif
                  </div>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>

      @if($users->hasPages())
        <footer class="shrink-0 px-4 py-2.5 lg:pr-[225px] border-t border-slate-400/15 bg-[#09101E]">
          {{ $users->links() }}
        </footer>
      @endif
    @endif
  </section>
</div>
@endsection
