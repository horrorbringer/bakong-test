<?php

namespace Tests\Feature;

use Tests\TestCase;

class BakongPaymentTest extends TestCase
{
    public function test_checkout_page_is_available(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Pay with Bakong');
    }

    public function test_payment_can_be_created_with_the_sdk(): void
    {
        config()->set('services.bakong.account_id', 'demo@bank');
        config()->set('services.bakong.merchant_name', 'Demo Store');
        config()->set('services.bakong.merchant_city', 'PHNOM PENH');

        $this->postJson('/bakong/payment', [
            'amount' => 1,
            'currency' => 'USD',
        ])->assertOk()
            ->assertJsonStructure(['qr', 'md5', 'reference', 'amount', 'currency'])
            ->assertJsonPath('currency', 'USD');
    }

    public function test_payment_input_is_validated(): void
    {
        $this->postJson('/bakong/payment', [
            'amount' => 0,
            'currency' => 'EUR',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['amount', 'currency']);
    }
}
