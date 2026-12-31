@props(['variant' => 'secondary', 'type' => 'button'])
@php
    $variants = [
        'secondary' => 'border border-line bg-surface text-ink hover:bg-soft focus-visible:outline-primary',
        'primary' => 'bg-primary text-white hover:bg-primary-hover focus-visible:outline-primary',
        'danger' => 'bg-red-600 text-white hover:bg-red-700 focus-visible:outline-red-600',
    ];
@endphp
<button type="{{ $type }}" {{ $attributes->class(['inline-flex h-10 max-sm:h-11 items-center justify-center gap-2 rounded-lg px-4 text-sm font-semibold focus-visible:outline-2 focus-visible:outline-offset-2 disabled:cursor-not-allowed disabled:opacity-60', $variants[$variant] ?? $variants['secondary']]) }}>{{ $slot }}</button>
