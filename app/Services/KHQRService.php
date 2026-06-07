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

        $payment = new IndividualInfo(
            bakongAccountID: $accountId,
            merchantName: (string) config('services.bakong.merchant_name', 'My Store'),
            merchantCity: (string) config('services.bakong.merchant_city', 'PHNOM PENH'),
            currency: $currency === 'KHR' ? KHQRData::CURRENCY_KHR : KHQRData::CURRENCY_USD,
            amount: $amount,
            billNumber: $reference,
            purposeOfTransaction: 'Checkout payment',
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

        return [
            'paid' => ($response['responseCode'] ?? null) === 0 && ! empty($response['data']),
            'message' => $response['responseMessage'] ?? 'Waiting for payment.',
        ];
    }
}
