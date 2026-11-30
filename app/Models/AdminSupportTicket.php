<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AdminSupportTicket extends Model
{
    protected $fillable = [
        'user_id',
        'service_order_id',
        'subject',
        'description',
        'status',
        'created_by',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'description' => 'encrypted',
            'resolved_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class, 'service_order_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(AdminSupportNote::class, 'ticket_id');
    }
}
