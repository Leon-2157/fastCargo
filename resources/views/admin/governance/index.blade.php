@extends('layouts.dashboard')

@section('title', $title)

@section('content')
    <div class="space-y-5">
        <x-layout.page-header :title="$title" />
        <nav aria-label="Customer governance" class="flex flex-wrap gap-2">
            @foreach (\App\Modules\Admin\Controllers\CustomerGovernanceController::CATALOGS as $key => [$label, $model])
                <x-ui.button :href="route('admin.governance.index', $key)" :variant="$catalog === $key ? 'primary' : 'secondary'" size="sm">{{ $label }}</x-ui.button>
            @endforeach
        </nav>
        @if ($errors->any())
            <x-ui.alert type="error" :dismissible="false">{{ $errors->first() }}</x-ui.alert>
        @endif
        <x-ui.card :telemetry-code="null">
            <details class="mb-4 rounded-lg border border-border-subtle p-3">
                <summary class="cursor-pointer font-semibold text-cyan-glow">Add entry</summary>
                @include('admin.governance.form', ['record' => null])
            </details>
            @foreach ($records as $record)
                <details class="mb-3 rounded-lg border border-border-subtle p-3">
                    <summary class="cursor-pointer text-ink-primary">
                        {{ $record->title ?? $record->code }}
                        @if ($catalog === 'promos') · {{ $record->used_count }} used @endif
                    </summary>
                    @include('admin.governance.form')
                </details>
            @endforeach
            {{ $records->links() }}
        </x-ui.card>
    </div>
@endsection
