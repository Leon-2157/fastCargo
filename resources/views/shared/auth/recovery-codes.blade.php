@extends('layouts.auth')

@section('title', 'Recovery Codes — FastCargo')

@section('content')
<div class="mx-auto max-w-md">
  <x-ui.card title="Recovery Codes" icon="shield" padding="p-6">
    <p class="text-sm text-ink-secondary">Save these codes in a secure place. Each code can be used once. This is the only time they are displayed.</p>
    <ul class="my-5 grid grid-cols-2 gap-2 font-mono text-sm text-cyan-glow">
      @foreach ($codes as $code)
        <li class="rounded-lg border border-border-hairline px-3 py-2">{{ $code }}</li>
      @endforeach
    </ul>
    <x-ui.button :href="$continue">Continue</x-ui.button>
  </x-ui.card>
</div>
@endsection
