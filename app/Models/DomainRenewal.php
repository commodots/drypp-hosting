<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DomainRenewal extends Model
{
    protected $fillable = [
        'service_order_item_id',
        'domain_registration_id',
        'user_id',
        'status',
        'old_expires_at',
        'new_expires_at',
        'attempted_at',
        'registrar_order_id',
        'registrar_request_id',
        'last_error_code',
        'last_error_message',
        'registrar_metadata',
        'notification_sent_at',
    ];

    protected function casts(): array
    {
        return [
            'old_expires_at' => 'datetime',
            'new_expires_at' => 'datetime',
            'attempted_at' => 'datetime',
            'registrar_metadata' => 'array',
            'notification_sent_at' => 'datetime',
        ];
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(ServiceOrderItem::class, 'service_order_item_id');
    }

    public function domainRegistration(): BelongsTo
    {
        return $this->belongsTo(DomainRegistration::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
