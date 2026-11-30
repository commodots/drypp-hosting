<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdminRefundRequest extends Model
{
    protected $fillable = [
        'service_order_id',
        'requested_by',
        'amount_minor',
        'currency',
        'reason',
        'status',
        'provider_reference',
        'resolution_note',
        'reviewed_by',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'reviewed_at' => 'datetime',
            'reason' => 'encrypted',
            'resolution_note' => 'encrypted',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class, 'service_order_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
