@props(['status'])
@php
    $label = ucfirst($status->value);
    $class = match ($status) {
        \App\Enums\OrderStatus::Pending => 'pill pill-amber',
        \App\Enums\OrderStatus::Completed => 'pill pill-green',
        \App\Enums\OrderStatus::Refunded => 'pill pill-blue',
        \App\Enums\OrderStatus::Cancelled, \App\Enums\OrderStatus::Expired => 'pill pill-rose',
    };
@endphp
<span class="{{ $class }}">{{ $label }}</span>
