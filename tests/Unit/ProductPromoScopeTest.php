<?php

namespace Tests\Unit;

use App\Models\Product;
use PHPUnit\Framework\TestCase;

class ProductPromoScopeTest extends TestCase
{
    public function test_amount_promo_applies_only_to_selected_channels(): void
    {
        $product = $this->product([
            'promo_store' => true,
            'promo_store_type' => Product::PROMO_AMOUNT,
            'promo_store_value' => 14.99,
            'promo_shipping' => false,
            'promo_web' => false,
        ]);

        $this->assertTrue($product->hasActivePromo());
        $this->assertTrue($product->promoAppliesTo(Product::PROMO_CHANNEL_STORE));
        $this->assertFalse($product->promoAppliesTo(Product::PROMO_CHANNEL_SHIPPING));
        $this->assertFalse($product->promoAppliesTo(Product::PROMO_CHANNEL_WEB));
        $this->assertTrue($product->promoAppliesTo(null));

        $this->assertSame(14.99, $product->effectiveSalePriceWithVat(Product::PROMO_CHANNEL_STORE));
        $this->assertSame(17.99, $product->effectiveSalePriceWithVat(Product::PROMO_CHANNEL_SHIPPING));
        $this->assertSame(17.99, $product->effectiveSalePriceWithVat(Product::PROMO_CHANNEL_WEB));
        $this->assertSame(14.99, $product->effectiveSalePriceWithVat());
        $this->assertSame('HUB', $product->promoChannelsLabel());
    }

    public function test_channels_can_have_different_promo_prices(): void
    {
        $product = $this->product([
            'promo_store' => true,
            'promo_store_type' => Product::PROMO_AMOUNT,
            'promo_store_value' => 12.99,
            'promo_shipping' => false,
            'promo_web' => true,
            'promo_web_type' => Product::PROMO_AMOUNT,
            'promo_web_value' => 14.99,
        ]);

        $this->assertSame(12.99, $product->effectiveSalePriceWithVat(Product::PROMO_CHANNEL_STORE));
        $this->assertSame(17.99, $product->effectiveSalePriceWithVat(Product::PROMO_CHANNEL_SHIPPING));
        $this->assertSame(14.99, $product->effectiveSalePriceWithVat(Product::PROMO_CHANNEL_WEB));
        $this->assertSame(12.99, $product->effectiveSalePriceWithVat());
        $this->assertSame('HUB, web', $product->promoChannelsLabel());
    }

    public function test_all_channels_same_percent_keeps_a_single_badge(): void
    {
        $product = $this->product([
            'promo_store' => true,
            'promo_store_type' => Product::PROMO_PERCENT,
            'promo_store_value' => 10,
            'promo_shipping' => true,
            'promo_shipping_type' => Product::PROMO_PERCENT,
            'promo_shipping_value' => 10,
            'promo_web' => true,
            'promo_web_type' => Product::PROMO_PERCENT,
            'promo_web_value' => 10,
        ]);

        $this->assertSame(16.19, $product->effectiveSalePriceWithVat(Product::PROMO_CHANNEL_WEB));
        $this->assertSame('Promo -10%', $product->promoBadgeLabel());
        $this->assertSame('Promo -10%', $product->promoBadgeLabel(Product::PROMO_CHANNEL_WEB));
        $this->assertSame('todos los canales', $product->promoChannelsLabel());
        $this->assertSame(10.0, $product->promoDiscountPercent(Product::PROMO_CHANNEL_WEB));
    }

    public function test_amount_promo_exposes_equivalent_discount_percent(): void
    {
        $product = $this->product([
            'promo_store' => true,
            'promo_store_type' => Product::PROMO_AMOUNT,
            'promo_store_value' => 14.99,
            'promo_shipping' => false,
            'promo_web' => false,
        ]);

        $this->assertSame(16.68, $product->promoDiscountPercent(Product::PROMO_CHANNEL_STORE));
        $this->assertNull($product->promoDiscountPercent(Product::PROMO_CHANNEL_WEB));
        $this->assertTrue($product->hasVisiblePromo(Product::PROMO_CHANNEL_STORE));
        $this->assertFalse($product->hasVisiblePromo(Product::PROMO_CHANNEL_WEB));
    }

    public function test_zero_or_higher_promo_price_is_not_visible(): void
    {
        $samePrice = $this->product([
            'promo_store' => true,
            'promo_store_type' => Product::PROMO_AMOUNT,
            'promo_store_value' => 17.99,
            'promo_shipping' => false,
            'promo_web' => false,
        ]);
        $this->assertFalse($samePrice->hasVisiblePromo(Product::PROMO_CHANNEL_STORE));

        $higherPrice = $this->product([
            'promo_store' => true,
            'promo_store_type' => Product::PROMO_AMOUNT,
            'promo_store_value' => 19.99,
            'promo_shipping' => false,
            'promo_web' => false,
        ]);
        $this->assertFalse($higherPrice->hasVisiblePromo(Product::PROMO_CHANNEL_STORE));

        $oneCent = $this->product([
            'promo_store' => true,
            'promo_store_type' => Product::PROMO_AMOUNT,
            'promo_store_value' => 17.98,
            'promo_shipping' => false,
            'promo_web' => false,
        ]);
        $this->assertSame(0.06, $oneCent->promoDiscountPercent(Product::PROMO_CHANNEL_STORE));
        $this->assertTrue($oneCent->hasVisiblePromo(Product::PROMO_CHANNEL_STORE));
    }

    public function test_legacy_sync_copies_the_first_active_channel(): void
    {
        $data = Product::legacyPromoFromChannels([
            'promo_store' => false,
            'promo_shipping' => true,
            'promo_shipping_type' => Product::PROMO_AMOUNT,
            'promo_shipping_value' => 9.99,
            'promo_web' => true,
            'promo_web_type' => Product::PROMO_PERCENT,
            'promo_web_value' => 15,
        ]);

        $this->assertTrue($data['promo_active']);
        $this->assertSame(Product::PROMO_AMOUNT, $data['promo_type']);
        $this->assertSame(9.99, $data['promo_shipping_value']);
        $this->assertFalse($data['promo_store']);
        $this->assertNull($data['promo_store_type']);
    }

    public function test_clear_promo_channel_keeps_other_channels(): void
    {
        $product = $this->product([
            'promo_store' => true,
            'promo_store_type' => Product::PROMO_AMOUNT,
            'promo_store_value' => 12.99,
            'promo_shipping' => true,
            'promo_shipping_type' => Product::PROMO_PERCENT,
            'promo_shipping_value' => 10,
            'promo_web' => false,
        ]);

        $this->assertTrue($product->clearPromoChannel(Product::PROMO_CHANNEL_STORE));
        $this->assertFalse($product->promoAppliesTo(Product::PROMO_CHANNEL_STORE));
        $this->assertTrue($product->promoAppliesTo(Product::PROMO_CHANNEL_SHIPPING));
        $this->assertSame(10.0, (float) $product->promo_shipping_value);
        $this->assertTrue($product->promo_active);
        $this->assertSame(Product::PROMO_PERCENT, $product->promo_type);
    }

    public function test_apply_channel_actions_can_set_and_keep(): void
    {
        $product = $this->product([
            'promo_store' => true,
            'promo_store_type' => Product::PROMO_AMOUNT,
            'promo_store_value' => 12.99,
            'promo_shipping' => false,
            'promo_web' => false,
        ]);

        $product->applyChannelPromoActions([
            Product::PROMO_CHANNEL_STORE => ['action' => 'keep'],
            Product::PROMO_CHANNEL_SHIPPING => [
                'action' => 'on',
                'type' => Product::PROMO_PERCENT,
                'value' => 15,
            ],
            Product::PROMO_CHANNEL_WEB => ['action' => 'off'],
        ]);

        $this->assertTrue($product->promoAppliesTo(Product::PROMO_CHANNEL_STORE));
        $this->assertSame(12.99, (float) $product->promo_store_value);
        $this->assertTrue($product->promoAppliesTo(Product::PROMO_CHANNEL_SHIPPING));
        $this->assertSame(15.0, (float) $product->promo_shipping_value);
        $this->assertFalse($product->promoAppliesTo(Product::PROMO_CHANNEL_WEB));
    }

    public function test_clear_last_promo_channel_disables_legacy_flag(): void
    {
        $product = $this->product([
            'promo_store' => true,
            'promo_store_type' => Product::PROMO_AMOUNT,
            'promo_store_value' => 14.99,
            'promo_shipping' => false,
            'promo_web' => false,
        ]);

        $this->assertTrue($product->clearPromoChannel(Product::PROMO_CHANNEL_STORE));
        $this->assertFalse($product->hasActivePromo());
        $this->assertFalse($product->promo_active);
        $this->assertNull($product->promo_type);
        $this->assertNull($product->promo_value);
        $this->assertFalse($product->clearPromoChannel(Product::PROMO_CHANNEL_STORE));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function product(array $attributes): Product
    {
        return new class($attributes) extends Product
        {
            public function salePriceWithVat(): float
            {
                return 17.99;
            }

            public function save(array $options = []): bool
            {
                return true;
            }
        };
    }
}
