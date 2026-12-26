<?php

namespace App\Http\Controllers\Paypal;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\ReportPurchase;

use Srmklive\PayPal\Services\PayPal as PayPalClient;
class PaypalController extends Controller
{
    public function createOrder(Request $request)
    {
        try {
            $request->validate([
                'pricing_id' => 'required|exists:pricings,id',
                'report_detail_id' => 'required|exists:report_details,id',
            ]);

            $pricing = \App\Models\Pricing::findOrFail($request->pricing_id);
            $formatted_cost = number_format((float) $pricing->cost, 2, '.', '');

            $provider = new PayPalClient;
            $provider->setApiCredentials(config('paypal'));
            $token = $provider->getAccessToken();
            $provider->setAccessToken($token);

            $order = $provider->createOrder([
                "intent" => "CAPTURE",
                "purchase_units" => [
                    [
                        "amount" => [
                            "currency_code" => config('paypal.currency', 'USD'),
                            "value" => $formatted_cost
                        ]
                    ]
                ]
            ]);

            if (!empty($order['id'])) {
                // Remember what was priced on the server so capture cannot be pointed at a different item.
                \Illuminate\Support\Facades\Cache::put('paypal_order:' . $order['id'], [
                    'pricing_id' => $pricing->id,
                    'report_detail_id' => (int) $request->report_detail_id,
                    'amount' => $formatted_cost,
                    'currency' => config('paypal.currency', 'USD'),
                ], now()->addHours(2));
            }

            return response()->json($order);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('PayPal createOrder failed: ' . $e->getMessage());
            return response()->json(['error' => 'Unable to start the payment. Please try again.'], 500);
        }
    }

    public function captureOrder($orderId, Request $request)
    {
        $request->validate([
            'report_detail_id' => 'required|exists:report_details,id',
            'pricing_id' => 'required|exists:pricings,id',
            'full_name' => 'required|string|max:255',
            'business_email' => 'required|email|max:255',
            'phone_number' => 'required|string|max:255',
            'company_name' => 'required|string|max:255',
            'country' => 'required|string|max:255',
        ]);

        $expected = \Illuminate\Support\Facades\Cache::get('paypal_order:' . $orderId);
        if (!$expected) {
            return response()->json(['error' => 'Unknown or expired order.'], 422);
        }

        $provider = new PayPalClient;

        $provider->setApiCredentials(config('paypal'));

        $token = $provider->getAccessToken();

        $provider->setAccessToken($token);

        $response = $provider->capturePaymentOrder($orderId);

        if (isset($response['status']) && $response['status'] == 'COMPLETED') {
            $capture = $response['purchase_units'][0]['payments']['captures'][0] ?? null;
            $paid = $capture['amount']['value'] ?? null;
            $cur = $capture['amount']['currency_code'] ?? null;
            if ($paid === null || abs((float) $paid - (float) $expected['amount']) > 0.001 || $cur !== $expected['currency']) {
                \Illuminate\Support\Facades\Log::warning('PayPal amount mismatch', ['order' => $orderId, 'paid' => $paid, 'expected' => $expected['amount']]);
                return response()->json(['error' => 'Payment amount did not match. Please contact support.'], 422);
            }
            \Illuminate\Support\Facades\Cache::forget('paypal_order:' . $orderId);
            ReportPurchase::create([
                'paypal_order_id' => $orderId,
                'report_detail_id' => $expected['report_detail_id'],
                'pricing_id' => $expected['pricing_id'],
                'payment_status' => $response['status'],
                'full_name' => $request->full_name,
                'business_email' => $request->business_email,
                'phone_number' => $request->phone_number,
                'company_name' => $request->company_name,
                'country' => $request->country,
            ]);
        }

        return response()->json($response);
    }
}
