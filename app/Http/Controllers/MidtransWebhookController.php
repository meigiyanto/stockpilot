<?php

namespace App\Http\Controllers;

use App\Services\MidtransService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MidtransWebhookController extends Controller
{
    public function __invoke(Request $request, MidtransService $midtrans): JsonResponse
    {
        $notification = $request->validate([
            'order_id' => ['required', 'string', 'max:64'],
            'status_code' => ['required', 'string', 'max:10'],
            'gross_amount' => ['required', 'numeric', 'min:0'],
            'signature_key' => ['required', 'string', 'size:128'],
            'transaction_status' => ['required', 'string', 'max:32'],
            'transaction_id' => ['nullable', 'string', 'max:100'],
            'transaction_time' => ['nullable', 'string', 'max:40'],
            'settlement_time' => ['nullable', 'string', 'max:40'],
            'status_message' => ['nullable', 'string', 'max:255'],
            'payment_type' => ['nullable', 'string', 'max:40'],
            'fraud_status' => ['nullable', 'string', 'max:32'],
            'status_message' => ['nullable', 'string', 'max:255'],
            'settlement_time' => ['nullable', 'string', 'max:40'],
            'transaction_time' => ['nullable', 'string', 'max:40'],
            'currency' => ['nullable', 'string', 'size:3'],
            'refund_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999999.99'],
            'bank_confirmed_at' => ['nullable', 'string', 'max:40'],
        ]);

        $payment = $midtrans->handleNotification($notification);

        return response()->json(['received' => true, 'payment_status' => $payment->status]);
    }
}
