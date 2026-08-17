@props(['status', 'refunded' => false])
@php
    // When the wallet was actually refunded (refund_processed), show "Refunded"
    // for a cancelled/expired order too, the money went back, which is what
    // the admin and the customer care about. A completed/pending order always
    // shows its own status regardless.
    $showRefunded = $refunded
        && in_array($status, [\App\Enums\OrderStatus::Cancelled, \App\Enums\OrderStatus::Expired], true);

    $label = $showRefunded ? 'Refunded' : ucfirst($status->value);
    $class = $showRefunded ? 'pill pill-blue' : match ($status) {
        \App\Enums\OrderStatus::Pending => 'pill pill-amber',
        \App\Enums\OrderStatus::Completed => 'pill pill-green',
        \App\Enums\OrderStatus::Refunded => 'pill pill-blue',
        \App\Enums\OrderStatus::Cancelled, \App\Enums\OrderStatus::Expired => 'pill pill-rose',
    };
@endphp
<span class="{{ $class }}">{{ $label }}</span>
