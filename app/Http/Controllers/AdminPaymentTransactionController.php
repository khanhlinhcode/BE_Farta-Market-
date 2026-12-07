<?php

namespace App\Http\Controllers;

use App\Models\PaymentTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Review queue for transfers that did not simply pay an order. Refunds are sent by hand and recorded here. */
class AdminPaymentTransactionController extends Controller
{
    public function index(Request $request)
    {
        return PaymentTransaction::query()
            ->with('order:id,payment_reference,status,payment_status,grand_total')
            ->when($request->boolean('open'), fn ($query) => $query->where('needs_review', true))
            ->latest('id')
            ->paginate(25);
    }

    public function resolve(Request $request, PaymentTransaction $paymentTransaction)
    {
        $data = $request->validate([
            'resolution' => ['required', Rule::in(['refunded', 'dismissed', 'handled'])],
            'note' => ['required', 'string', 'max:1000'],
            'refund_amount' => ['required_if:resolution,refunded', 'integer', 'min:1', 'max:'.$paymentTransaction->amount],
            'refund_reference' => ['required_if:resolution,refunded', 'string', 'max:100'],
        ]);

        $record = DB::transaction(function () use ($data, $paymentTransaction, $request) {
            $record = PaymentTransaction::query()->lockForUpdate()->findOrFail($paymentTransaction->id);
            abort_unless($record->needs_review, 409, 'Giao dịch này không còn chờ xử lý.');

            $refunded = $data['resolution'] === 'refunded';
            $record->update([
                'needs_review' => false,
                'resolution' => $data['resolution'],
                'resolution_note' => $data['note'],
                'refund_amount' => $refunded ? $data['refund_amount'] : null,
                'refund_reference' => $refunded ? $data['refund_reference'] : null,
                'resolved_by' => $request->user()->id,
                'resolved_at' => now(),
            ]);

            return $record;
        });

        return response()->json(['data' => $record]);
    }
}
