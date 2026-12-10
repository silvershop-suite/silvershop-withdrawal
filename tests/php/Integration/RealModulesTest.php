<?php

declare(strict_types=1);

namespace SilverShop\Withdrawal\Tests\Integration;

use SilverShop\Model\Order;
use SilverShop\Model\OrderItem;
use SilverShop\Page\Product;
use SilverShop\Withdrawal\Extension\OrderItemExemptionExtension;
use SilverShop\Withdrawal\Extension\OrderWithdrawalExtension;
use SilverStripe\Control\Email\Email;
use SilverStripe\Core\Config\Config;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\ORM\FieldType\DBDatetime;
use SilverStripe\SiteConfig\SiteConfig;

/**
 * The same as with the stubs, but with the real modules. They are optional, so each test only runs when its module is
 * installed:
 *
 *   composer require silvershop-suite/click-and-collect silvershop-suite/delivery-scheduling \
 *     silvershop-suite/vat-compliance silvershop-suite/personalisation silvershop-suite/product-status \
 *     silvershop-suite/order-confirmation silvershop-suite/store-profile
 */
class RealModulesTest extends SapphireTest
{
    protected $usesDatabase = true;

    protected function setUp(): void
    {
        parent::setUp();
        Config::modify()->set(Email::class, 'admin_email', 'shop@example.com');
        DBDatetime::set_mock_now('2026-12-10 12:00:00');
    }

    protected function tearDown(): void
    {
        DBDatetime::clear_mock_now();
        parent::tearDown();
    }

    private function needs(string $class): void
    {
        if (!class_exists($class)) {
            $this->markTestSkipped($class . ' is not installed');
        }
    }

    private function makeOrder(): Order
    {
        $order = Order::create();
        $order->update(['Status' => 'Paid', 'Placed' => '2026-09-01 12:00:00', 'Email' => 'guest@example.com']);
        $order->write();
        $item = OrderItem::create();
        $item->OrderID = $order->ID;
        $item->write();

        return $order;
    }

    public function testClickAndCollect(): void
    {
        $this->needs('SilverShop\ClickAndCollect\Extension\OrderPickupExtension');
        $order = $this->makeOrder();
        $order->markReadyForPickup();
        $this->assertNull($order->WithdrawalReceivedAt(), 'Ready isn\'t received');

        $order->markCollected();
        $this->assertSame('2026-12-24', $order->WithdrawalLastDay()->getValue());
    }

    public function testDeliveryScheduling(): void
    {
        $this->needs('SilverShop\DeliveryScheduling\Extension\OrderSchedulingExtension');
        $order = $this->makeOrder();
        $order->RequestedDate = '2026-10-01';
        $order->write();
        $this->assertNull($order->WithdrawalSentAt(), 'A wish isn\'t a delivery');

        $order->markOutForDelivery();
        $this->assertSame('2026-12-10 12:00:00', $order->WithdrawalSentAt()->getValue());
        $this->assertTrue($order->WithdrawalDeadlineIsEstimate());
    }

    public function testVatCompliance(): void
    {
        $this->needs('SilverShop\VatCompliance\Extension\OrderVatExtension');
        $order = $this->makeOrder();
        $order->IsBusiness = true;
        $this->assertTrue($order->CanWithdraw(), 'Only a company name proves little');

        $order->VATNumber = 'NL123456789B01';
        $order->VATNumberStatus = 'unavailable';
        $this->assertSame(OrderWithdrawalExtension::STATE_BUSINESS, $order->WithdrawalState());
    }

    public function testPersonalisation(): void
    {
        $this->needs('SilverShop\Personalisation\Service\PersonalisationService');
        $json = \SilverShop\Personalisation\Service\PersonalisationService::snapshotJson([
            ['key' => 'pf1', 'label' => 'Name', 'type' => 'Text', 'value' => 'Sanne'],
            ['key' => 'pf2', 'label' => 'Font', 'type' => 'Select', 'value' => 'Script'],
        ]);
        $item = OrderItem::create();
        $item->PersonalisationData = $json;
        $item->write();
        $item->onPlacement();

        $this->assertFalse($item->IsWithdrawable());
    }

    public function testProductStatus(): void
    {
        $this->needs('SilverShop\ProductStatus\Extension\ProductStatusExtension');
        $product = Product::create();
        $product->update(['Title' => 'Table', 'BasePrice' => 10, 'MadeToOrder' => true]);
        $product->write();
        $product->publishSingle();

        $item = $product->createItem(1);
        $item->write();
        $item->onPlacement();
        $this->assertTrue($item->IsWithdrawable(), 'Not excluded by law just for that');

        Config::modify()->set(OrderItemExemptionExtension::class, 'made_to_order', true);
        $item = $product->createItem(1);
        $item->write();
        $item->onPlacement();
        $this->assertFalse($item->IsWithdrawable());
    }

    public function testOrderConfirmation(): void
    {
        $this->needs('SilverShop\OrderConfirmation\Extension\OrderConfirmationExtension');
        $this->assertMatchesRegularExpression('~/withdraw/\d+\?t=[0-9a-f]{32}$~', $this->makeOrder()->WithdrawalLink());
    }

    public function testStoreProfile(): void
    {
        $this->needs('SilverShop\StoreProfile\Extension\StoreProfileExtension');
        $this->assertTrue(SiteConfig::current_site_config()->hasField('ContactEmail'));
    }
}
