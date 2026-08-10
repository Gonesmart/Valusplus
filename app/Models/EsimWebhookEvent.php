<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'source', 'event_type', 'provider_reference', 'transaction_id',
    'payload', 'verified', 'processed',
])]
class EsimWebhookEvent extends Model
{
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'verified' => 'boolean',
            'processed' => 'boolean',
        ];
    }
}
