@props([
    'name' => null,
    'id' => null,
    'label' => null,
    'type' => 'text',
    'value' => null,
    'hint' => null,
    'error' => null,
    'required' => false,
])

@php
    $inputId = $id ?? ($name ? trim(str_replace(['[', ']'], ['-', ''], (string) $name), '-') : 'fc-input-' . uniqid());
    $hasError = filled($error);
    $describedBy = collect([
        filled($hint) ? $inputId . '-hint' : null,
        $hasError ? $inputId . '-error' : null,
    ])->filter()->implode(' ');
    $isTextarea = $type === 'textarea';
    $baseClass = $isTextarea ? 'fc-textarea' : 'fc-input';
    $inputClasses = trim($baseClass . ' min-h-[44px] w-full ' . ($hasError ? 'is-invalid' : ''));
@endphp

<div class="min-w-0">
    @if($label)
        <label for="{{ $inputId }}" class="fc-label flex items-center gap-1.5">
            <span>{{ $label }}</span>
            @if($required)
                <span class="text-crimson-glow" aria-hidden="true">*</span>
            @endif
        </label>
    @endif

    @if($isTextarea)
        <textarea
            id="{{ $inputId }}"
            @if($name) name="{{ $name }}" @endif
            @if($required) required aria-required="true" @endif
            @if($hasError) aria-invalid="true" @endif
            @if($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
            {{ $attributes->merge(['class' => $inputClasses]) }}
        >@if($value !== null){{ $value }}@else{{ $slot }}@endif</textarea>
    @else
        <input
            id="{{ $inputId }}"
            type="{{ $type }}"
            @if($name) name="{{ $name }}" @endif
            @if($value !== null) value="{{ $value }}" @endif
            @if($required) required aria-required="true" @endif
            @if($hasError) aria-invalid="true" @endif
            @if($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
            {{ $attributes->merge(['class' => $inputClasses]) }}
        >
    @endif

    @if($hint)
        <p id="{{ $inputId }}-hint" class="mt-1.5 text-xs text-ink-muted">
            {{ $hint }}
        </p>
    @endif

    @if($hasError)
        <p id="{{ $inputId }}-error" role="alert" class="mt-1.5 flex items-center gap-1.5 text-xs font-medium text-[#FDA4AF]">
            <x-icon name="alert" :size="14" class="text-crimson-glow" />
            <span>{{ $error }}</span>
        </p>
    @endif
</div>
