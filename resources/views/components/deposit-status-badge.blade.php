@props(['status'])
@php
    $label = ucwords(str_replace('_', ' ', $status->value));
    $class = match ($status) {
        \App\Enums\DepositStatus::Completed => 'pill pill-green',
        \App\Enums\DepositStatus::Pending, \App\Enums\DepositStatus::PartiallyPaid => 'pill pill-amber',
        \App\Enums\DepositStatus::Failed, \App\Enums\DepositStatus::Expired => 'pill pill-rose',
        \App\Enums\DepositStatus::Refunded => 'pill pill-blue',
    };
@endphp
<span class="{{ $class }}">{{ $label }}</span>
