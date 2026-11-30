<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DomainRegistration extends Model
{
    protected $fillable = [
        'service_order_item_id',
        'user_id',
        'status',
        'contact_data',
        'registrar_order_id',
        'registrar_request_id',
        'registered_at',
        'expires_at',
        'attempted_at',
        'consent_at',
        'last_error_code',
        'last_error_message',
        'registrar_metadata',
        'notification_sent_at',
    ];

    protected function casts(): array
    {
        return [
            'contact_data' => 'encrypted:array',
            'registered_at' => 'datetime',
            'expires_at' => 'datetime',
            'attempted_at' => 'datetime',
            'consent_at' => 'datetime',
            'registrar_metadata' => 'array',
            'notification_sent_at' => 'datetime',
        ];
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(ServiceOrderItem::class, 'service_order_item_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
