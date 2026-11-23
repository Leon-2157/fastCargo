@extends('layouts.dashboard')

@section('title', 'Network User Directory')

@section('content')
@php
  $currentAdminId = (string) auth('admin')->id();
  $activeRole = request('role');
@endphp

<div class="space-y-5 min-w-0">
  <x-layout.page-header
    title="System User Directory"
    subtitle="Governance oversight across shippers, terminal operators, and compliance administrators."
    :badge="$users->total() . ' Accounts'"
    badge-tone="cyan"
  />

  <x-ui.card title="All Registered Users" icon="users" padding="p-4 sm:p-5">
    <x-slot:actions>
      <div class="flex flex-wrap items-center gap-2">
        <form method="GET" action="{{ route('admin.users.index') }}" class="flex flex-wrap items-center gap-2">
          @if($activeRole)
            <input type="hidden" name="role" value="{{ $activeRole }}">
          @endif
          <label for="user_search" class="sr-only">Search users by name, email, or phone</label>
          <input type="text" id="user_search" name="search" value="{{ request('search') }}"
            class="fc-input min-h-[44px] w-44 sm:w-52 text-xs" placeholder="Search name, email, phone...">
          <select name="status" class="fc-select min-h-[44px] w-auto text-xs" aria-label="Filter by status">
            <option value="ALL">All Status</option>
            @foreach(['ACTIVE', 'SUSPENDED', 'BLACKLISTED'] as $st)
              <option value="{{ $st }}" @selected(request('status') === $st)>{{ $st }}</option>
            @endforeach
          </select>
          <select name="two_factor" class="fc-select min-h-[44px] w-auto text-xs" aria-label="Filter by 2FA">
            <option value="">All 2FA</option>
            <option value="enabled" @selected(request('two_factor') === 'enabled')>2FA Active</option>
            <option value="disabled" @selected(request('two_factor') === 'disabled')>2FA Disabled</option>
          </select>
          <x-ui.button type="submit" variant="primary" size="sm" icon="search" aria-label="Search users" />
          @if(request('search') || request('status') || request('two_factor'))
            <x-ui.button :href="route('admin.users.index', ['role' => $activeRole])" variant="secondary" size="sm" icon="close" aria-label="Clear search" />
          @endif
        </form>

        <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="Filter users by role">
          <x-ui.button
            :href="route('admin.users.index', array_filter(['search' => request('search'), 'status' => request('status'), 'two_factor' => request('two_factor')]))"
            :variant="!$activeRole || $activeRole === 'ALL' ? 'primary' : 'secondary'"
            size="sm"
          >All</x-ui.button>
          <x-ui.button
            :href="route('admin.users.index', array_filter(['role' => 'RETAIL_CUSTOMER', 'search' => request('search'), 'status' => request('status'), 'two_factor' => request('two_factor')]))"
            :variant="$activeRole === 'RETAIL_CUSTOMER' ? 'primary' : 'secondary'"
            size="sm"
          >Customer</x-ui.button>
          <x-ui.button
            :href="route('admin.users.index', array_filter(['role' => 'OPERATOR_USER', 'search' => request('search'), 'status' => request('status'), 'two_factor' => request('two_factor')]))"
            :variant="$activeRole === 'OPERATOR_USER' ? 'amber' : 'secondary'"
            size="sm"
          >Operator</x-ui.button>
          <x-ui.button
            :href="route('admin.users.index', array_filter(['role' => 'ADMIN_USER', 'search' => request('search'), 'status' => request('status'), 'two_factor' => request('two_factor')]))"
            :variant="$activeRole === 'ADMIN_USER' ? 'danger' : 'secondary'"
            size="sm"
          >Admin</x-ui.button>
        </div>
      </div>
    </x-slot:actions>

    @if($users->isEmpty())
      <x-ui.empty-state
        icon="users"
        title="No matching users found"
        description="No matching users found for the current filter."
      />
    @else
      <x-ui.table card-mobile>
        <x-slot:head>
          <tr>
            <th>User Name</th>
            <th>Email</th>
            <th>Role / Classification</th>
            <th>2FA Security</th>
            <th>Account Status</th>
            <th>Joined</th>
            <th class="text-right">Actions</th>
          </tr>
        </x-slot:head>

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
            <td class="min-w-0">
              <div class="flex flex-wrap items-center gap-1.5">
                <a href="{{ route('admin.users.show', $u->id) }}" class="inline-flex min-h-[44px] sm:min-h-0 items-center font-semibold text-ink-primary hover:text-cyan-glow transition">
                  {{ $u->name }}
                </a>
                @if($isSelf)
                  <x-ui.badge tone="cyan" size="xs">You</x-ui.badge>
                @endif
              </div>
            </td>
            <td class="text-xs text-ink-secondary">{{ $u->email }}</td>
            <td>
              <x-ui.badge :tone="$roleTone" size="xs">{{ str_replace('_', ' ', $u->user_type) }}</x-ui.badge>
            </td>
            <td>
              @if($u->hasTwoFactorEnabled())
                <x-ui.badge tone="cyan" size="xs" dot title="2FA enabled at {{ $u->two_factor_enabled_at?->format('d M Y H:i') }}">
                  ACTIVE
                </x-ui.badge>
              @else
                <x-ui.badge tone="slate" size="xs">DISABLED</x-ui.badge>
              @endif
            </td>
            <td>
              <x-ui.badge :status="$u->status" size="xs" dot>{{ $u->status }}</x-ui.badge>
            </td>
            <td class="font-mono text-xs tabular-nums text-ink-muted">
              {{ $u->created_at?->format('d M Y') ?? '—' }}
            </td>
            <td class="text-right">
              <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                <x-ui.button :href="route('admin.users.show', $u->id)" variant="secondary" size="sm">
                  Inspect
                </x-ui.button>

                @if($u->hasTwoFactorEnabled())
                  <form
                    method="POST"
                    action="{{ route('admin.users.reset-2fa', $u->id) }}"
                    onsubmit="return confirm('Reset 2FA for {{ $u->email }}? The user will be required to scan a new authenticator QR upon their next login.');"
                  >
                    @csrf
                    <x-ui.button type="submit" variant="danger" size="sm" icon="shield" aria-label="Reset 2FA for {{ $u->email }}" title="Reset 2FA (Lost Device)" />
                  </form>
                @endif

                @if(!$isSelf)
                  @if($u->status === 'ACTIVE')
                    <form
                      method="POST"
                      action="{{ route('admin.users.suspend', $u->id) }}"
                      onsubmit="return confirm('Suspend user access for {{ $u->email }}?');"
                    >
                      @csrf
                      <x-ui.button type="submit" variant="amber" size="sm" aria-label="Suspend {{ $u->email }}" title="Suspend User">
                        Suspend
                      </x-ui.button>
                    </form>
                  @elseif($u->status === 'SUSPENDED' || $u->status === 'BLACKLISTED')
                    <form method="POST" action="{{ route('admin.users.restore', $u->id) }}">
                      @csrf
                      <x-ui.button type="submit" variant="emerald" size="sm" aria-label="Restore {{ $u->email }}" title="Restore User">
                        Restore
                      </x-ui.button>
                    </form>
                  @endif
                @endif
              </div>
            </td>
          </tr>
        @endforeach

        @if($users->hasPages())
          <x-slot:pagination>
            {{ $users->links() }}
          </x-slot:pagination>
        @endif
      </x-ui.table>
    @endif
  </x-ui.card>
</div>
@endsection
