<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One row per bank transfer SePay reported, matched or not. */
class PaymentTransaction extends Model
{
    public const OUTCOME_MATCHED = 'matched';

    protected $fillable = [
        'provider_transaction_id',
        'order_id',
        'account_number',
        'amount',
        'content',
        'outcome',
    ];

    protected $casts = ['order_id' => 'integer', 'amount' => 'integer'];
}
