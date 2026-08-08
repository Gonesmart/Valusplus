<?php

namespace App\Models;

use App\Enums\WebhookSource;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['source', 'payload', 'verified', 'processed'])]
class WebhookLog extends Model
{
    protected function casts(): array
    {
        return [
            'source' => WebhookSource::class,
            'payload' => 'array',
            'verified' => 'boolean',
            'processed' => 'boolean',
        ];
    }
}
