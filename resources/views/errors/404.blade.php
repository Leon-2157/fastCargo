<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Page not found') }} | FastCargo</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-dvh bg-[#0B0D10] text-slate-50">
    <main class="mx-auto flex min-h-dvh w-full max-w-xl flex-col items-start justify-center gap-5 px-6 py-12">
        <p class="font-semibold">FastCargo</p>
        <h1 class="text-3xl font-bold">{{ __('Page not found') }}</h1>
        <p class="text-slate-300">{{ __('Check the address or return to your portal home page.') }}</p>
        <a href="{{ url('/') }}" class="inline-flex min-h-11 items-center rounded-full bg-[#065CE5] px-5 font-semibold text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4">
            {{ __('Return to home page') }}
        </a>
    </main>
</body>
</html>
