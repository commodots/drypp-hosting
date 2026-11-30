<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransactionalNotification extends Model
{
    protected $fillable = [
        'user_id',
        'event_key',
        'event_type',
        'subject',
        'payload',
        'status',
        'attempts',
        'last_error_code',
        'queued_at',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'encrypted:array',
            'queued_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
