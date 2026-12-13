<?php

namespace Tests\Feature;

use App\Services\CurrencyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontConfigTest extends TestCase
{
    use RefreshDatabase;

    public function test_config_returns_the_same_rate_and_fees_as_the_blade_layout(): void
    {
        $currency = app(CurrencyService::class);

        $res = $this->getJson('/api/v1/config')->assertOk();

        // JSON drops ".0" from whole numbers, so compare as numbers
        $this->assertEquals((float) $currency->currentAedToSypRate(), (float) $res->json('currency.aed_to_syp'));
        $this->assertEquals((float) $currency->productFeeAed(), (float) $res->json('currency.product_fee_aed'));
        $this->assertEquals((float) $currency->accessoryFeeAed(), (float) $res->json('currency.accessory_fee_aed'));

        $res->assertJsonPath('payments.methods', config('payments.methods'))
            ->assertJsonPath('shipping.methods.standard.label', config('shipping.methods.standard.label'))
            ->assertJsonStructure(['currency', 'payments' => ['methods', 'rules', 'accounts'], 'shipping' => ['methods', 'gift_wrapping_fee'], 'auth', 'store']);
    }

    public function test_config_needs_no_login(): void
    {
        $this->getJson('/api/v1/config')->assertOk();
    }
}
