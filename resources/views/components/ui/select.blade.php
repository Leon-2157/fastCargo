@props([
    'name' => null,
    'id' => null,
    'label' => null,
    'options' => [],
    'selected' => null,
    'placeholder' => null,
    'hint' => null,
    'error' => null,
    'required' => false,
])

@php
    $selectId = $id ?? ($name ? trim(str_replace(['[', ']'], ['-', ''], (string) $name), '-') : 'fc-select-' . uniqid());
    $hasError = filled($error);
    $describedBy = collect([
        filled($hint) ? $selectId . '-hint' : null,
        $hasError ? $selectId . '-error' : null,
    ])->filter()->implode(' ');
    $selectClasses = trim('fc-select min-h-[44px] w-full ' . ($hasError ? 'is-invalid' : ''));
    $isSelected = function ($optValue) use ($selected): bool {
        if ($selected === null) {
            return false;
        }
        if (is_array($selected)) {
            return in_array((string) $optValue, array_map('strval', $selected), true);
        }

        return (string) $selected === (string) $optValue;
    };
@endphp

<div class="min-w-0">
    @if($label)
        <label for="{{ $selectId }}" class="fc-label">
            <span>{{ $label }}</span>
            @if($required)
                <span class="ml-0.5 text-crimson-glow" aria-hidden="true">*</span>
            @endif
        </label>
    @endif

    <select
        id="{{ $selectId }}"
        @if($name) name="{{ $name }}" @endif
        @if($required) required aria-required="true" @endif
        @if($hasError) aria-invalid="true" @endif
        @if($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
        {{ $attributes->merge(['class' => $selectClasses]) }}
    >
        @if($placeholder !== null)
            <option value="">{{ $placeholder }}</option>
        @endif

        @foreach($options as $optValue => $optLabel)
            <option value="{{ $optValue }}" @selected($isSelected($optValue))>
                {{ $optLabel }}
            </option>
        @endforeach

        {{ $slot }}
    </select>

    @if($hint)
        <p id="{{ $selectId }}-hint" class="mt-1.5 text-xs text-ink-muted">
            {{ $hint }}
        </p>
    @endif

    @if($hasError)
        <p id="{{ $selectId }}-error" role="alert" class="mt-1.5 flex items-center gap-1.5 text-xs font-medium text-[#FDA4AF]">
            <x-icon name="alert" :size="14" class="text-crimson-glow" />
            <span>{{ $error }}</span>
        </p>
    @endif
</div>
