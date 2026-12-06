<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentAttempt extends Model
{
    use HasFactory;

    public const PROVIDER_SEPAY = 'sepay';

    public const STATUS_PENDING = 'pending';
    public const STATUS_PAID = 'paid';
    public const STATUS_FAILED = 'failed';
    public const STATUS_EXPIRED = 'expired';

    protected $fillable = [
        'order_id',
        'provider',
        'merchant_reference',
        'provider_transaction_id',
        'expected_amount',
        'received_amount',
        'status',
        'payload_hash',
        'provider_reference',
        'transfer_content',
        'paid_at',
        'expires_at',
    ];

    protected $hidden = [
        'payload_hash',
        'transfer_content',
    ];

    protected function casts(): array
    {
        return [
            'order_id' => 'integer',
            'expected_amount' => 'integer',
            'received_amount' => 'integer',
            'paid_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
