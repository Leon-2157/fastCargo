@extends('layouts.auth')

@section('title', 'Verify Your Email | FastCargo')

@section('content')
<div class="w-full max-w-md mx-auto">
  <x-ui.card padding="p-6 sm:p-8">
    <div class="flex items-center justify-between gap-3 pb-5 mb-6 border-b border-border-subtle">
      <div class="flex items-center gap-3 min-w-0">
        <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-cyan-glow/35 bg-cyan-glow/10 text-cyan-glow">
          <x-icon name="bell" :size="20" />
        </span>
        <span class="font-display text-sm font-semibold tracking-tight text-ink-primary truncate">FastCargo</span>
      </div>
      <x-ui.badge tone="amber" dot size="sm">Verification Pending</x-ui.badge>
    </div>

    <div class="mb-6">
      <h1 class="font-display text-xl sm:text-2xl font-semibold tracking-tight text-ink-primary">
        Verify your email
      </h1>
      <p class="mt-2 text-sm text-ink-secondary leading-relaxed">
        Check the verification link sent to
        <span class="font-mono text-xs sm:text-sm font-semibold text-cyan-glow break-all">{{ auth('customer')->user()->email }}</span>
        before signing in.
      </p>
    </div>

    @if(session('status'))
      <x-ui.alert type="success" :dismissible="false" class="mb-5" role="status">
        {{ session('status') }}
      </x-ui.alert>
    @endif

    <form method="POST" action="{{ route('customer.verification.send', [], false) }}">
      @csrf
      <x-ui.button type="submit" variant="primary" size="lg" icon="send" class="w-full">
        Resend verification link
      </x-ui.button>
    </form>

    <x-slot:footer>
      <div class="text-center">
        <form method="POST" action="{{ route('customer.logout', [], false) }}">
          @csrf
          <button
            type="submit"
            class="inline-flex min-h-[44px] items-center px-3 text-xs font-semibold text-ink-muted hover:text-[#FDA4AF] transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-crimson-glow rounded-md"
          >
            Sign out
          </button>
        </form>
      </div>
    </x-slot:footer>
  </x-ui.card>
</div>
@endsection
