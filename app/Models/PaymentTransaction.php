<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** One row per bank transfer SePay reported, matched or not. */
class PaymentTransaction extends Model
{
    public const OUTCOME_MATCHED = 'matched';

    public const OUTCOME_NEEDS_REVIEW = 'needs_review';

    /** Result of the delivery being processed; not stored. */
    public string $attemptOutcome = '';

    /** simplified: assumed zone of SePay's naive timestamps; confirm with one real transfer. */
    public const BANK_TIMEZONE = 'Asia/Ho_Chi_Minh';

    protected $fillable = [
        'provider_transaction_id',
        'sepay_uuid',
        'order_id',
        'account_number',
        'amount',
        'content',
        'reference_code',
        'bank_at',
        'outcome',
        'needs_review',
        'resolution',
        'resolution_note',
        'refund_amount',
        'refund_reference',
        'resolved_by',
        'resolved_at',
    ];

    protected $casts = [
        'order_id' => 'integer', 'amount' => 'integer', 'bank_at' => 'datetime',
        'needs_review' => 'boolean', 'refund_amount' => 'integer', 'resolved_by' => 'integer', 'resolved_at' => 'datetime',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** Returns the time in the app timezone, or null when SePay sent something unreadable. */
    public static function bankTime(mixed $value): ?Carbon
    {
        if (! is_string($value) || ! Carbon::hasFormatWithModifiers($value, 'Y-m-d H:i:s')) {
            return null;
        }
        $time = Carbon::createFromFormat('Y-m-d H:i:s', $value, self::BANK_TIMEZONE);

        // PHP rolls an impossible date over instead of failing.
        return $time->format('Y-m-d H:i:s') === $value ? $time->setTimezone(config('app.timezone')) : null;
    }
}
