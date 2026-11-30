@extends('layouts.auth')

@section('title', __('Verify Your Email | FastCargo'))

@section('content')
<div class="w-full max-w-md mx-auto">
  <section class="rounded-2xl border border-[#DCE5F0] bg-white shadow-sm overflow-hidden">
    <div class="p-6 sm:p-8">
      <div class="flex items-center justify-between gap-3 pb-5 mb-6 border-b border-[#E2E8F0]">
        <div class="flex items-center gap-3 min-w-0">
          <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-[#FDE68A] bg-[#FFFBEB] text-[#B45309]">
            <x-icon name="bell" :size="20" />
          </span>
          <span class="font-display text-sm font-semibold tracking-tight text-[#0F172A] truncate">FastCargo</span>
        </div>
        <x-ui.badge tone="amber" size="sm">{{ __('Verification Pending') }}</x-ui.badge>
      </div>

      <div class="mb-6">
        <h1 class="font-display text-xl sm:text-2xl font-semibold tracking-tight text-[#0F172A]">
          {{ __('Verify your email') }}
        </h1>
        <p class="mt-2 text-sm text-[#334155] leading-relaxed">
          {{ __('Check the verification link sent to') }}
          <span class="font-mono text-xs sm:text-sm font-semibold text-[#1D4ED8] break-all">{{ auth('customer')->user()->email }}</span>
          {{ __('before signing in.') }}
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
          {{ __('Resend verification link') }}
        </x-ui.button>
      </form>
    </div>

    <div class="border-t border-[#E2E8F0] bg-[#F8FAFC] px-6 py-4 text-center">
      <form method="POST" action="{{ route('customer.logout', [], false) }}">
        @csrf
        <button
          type="submit"
          class="inline-flex min-h-[44px] items-center px-3 text-xs font-semibold text-[#475569] hover:text-[#BE123C] transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#BE123C] rounded-md"
        >
          {{ __('Sign out') }}
        </button>
      </form>
    </div>
  </section>
</div>
@endsection
