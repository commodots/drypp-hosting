<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdminSupportNote extends Model
{
    protected $fillable = [
        'ticket_id',
        'user_id',
        'service_order_id',
        'service_order_item_id',
        'admin_id',
        'body',
    ];

    protected function casts(): array
    {
        return ['body' => 'encrypted'];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(AdminSupportTicket::class, 'ticket_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class, 'service_order_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(ServiceOrderItem::class, 'service_order_item_id');
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }
}
