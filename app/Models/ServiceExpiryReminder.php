<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceExpiryReminder extends Model
{
    protected $fillable = [
        'user_service_id',
        'expiry_date',
        'days_before_expiry',
        'status',
        'attempted_at',
        'sent_at',
        'last_error_code',
    ];

    protected function casts(): array
    {
        return [
            'expiry_date' => 'date',
            'attempted_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    public function userService(): BelongsTo
    {
        return $this->belongsTo(UserService::class);
    }
}
