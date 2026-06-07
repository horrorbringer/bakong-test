<?php

namespace App\Services;

use KHQR\BakongKHQR;
use KHQR\Helpers\KHQRData;
use KHQR\Models\IndividualInfo;
use RuntimeException;

class KHQRService
{
    public function createPayment(float $amount, string $currency): array
    {
        $accountId = (string) config('services.bakong.account_id');

        if ($accountId === '') {
            throw new RuntimeException('BAKONG_ACCOUNT_ID is not configured.');
        }

        $currency = strtoupper($currency);
        $reference = 'INV-'.now()->format('YmdHis');
        $expirationTimestamp = (string) floor(
            (microtime(true) + (int) config('services.bakong.qr_lifetime_minutes', 5) * 60) * 1000
        );

        $payment = new IndividualInfo(
            bakongAccountID: $accountId,
            merchantName: (string) config('services.bakong.merchant_name', 'My Store'),
            merchantCity: (string) config('services.bakong.merchant_city', 'PHNOM PENH'),
            currency: $currency === 'KHR' ? KHQRData::CURRENCY_KHR : KHQRData::CURRENCY_USD,
            amount: $amount,
            billNumber: $reference,
            purposeOfTransaction: 'Checkout payment',
            expirationTimestamp: $expirationTimestamp,
        );

        $result = BakongKHQR::generateIndividual($payment);

        if ($result->status['code'] !== 0 || empty($result->data['qr']) || empty($result->data['md5'])) {
            throw new RuntimeException($result->status['message'] ?? 'Could not generate KHQR.');
        }

        return [
            'qr' => $result->data['qr'],
            'md5' => $result->data['md5'],
            'reference' => $reference,
            'amount' => $amount,
            'currency' => $currency,
            'expires_at' => now()
                ->addMinutes((int) config('services.bakong.qr_lifetime_minutes', 5))
                ->toIso8601String(),
        ];
    }

    public function checkPayment(string $md5): array
    {
        $token = (string) config('services.bakong.token');

        if ($token === '') {
            throw new RuntimeException('BAKONG_API_TOKEN is not configured.');
        }

        $bakong = new BakongKHQR($token);
        $response = $bakong->checkTransactionByMD5(
            $md5,
            (bool) config('services.bakong.test_mode', false),
        );
        $paid = ($response['responseCode'] ?? null) === 0 && ! empty($response['data']);
        $transaction = $response['data'] ?? [];

        return [
            'paid' => $paid,
            'message' => $response['responseMessage'] ?? 'Waiting for payment.',
            'transaction' => $paid ? [
                'id' => $transaction['hash'] ?? null,
                'amount' => $transaction['amount'] ?? null,
                'currency' => $transaction['currency'] ?? null,
                'paid_at' => $transaction['createdDateMs'] ?? $transaction['createdDate'] ?? null,
            ] : null,
        ];
    }
}
