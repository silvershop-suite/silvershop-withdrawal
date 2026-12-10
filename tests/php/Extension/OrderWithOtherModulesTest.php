<?php

declare(strict_types=1);

namespace SilverShop\Withdrawal\Tests\Extension;

use SilverShop\Model\Order;
use SilverShop\Model\OrderItem;
use SilverShop\Withdrawal\Extension\OrderItemExemptionExtension;
use SilverShop\Withdrawal\Extension\OrderWithdrawalExtension as Withdrawal;
use SilverShop\Withdrawal\Tests\Stub\OrderItemSuiteFieldsStub;
use SilverShop\Withdrawal\Tests\Stub\OrderSuiteFieldsStub;
use SilverStripe\Core\Config\Config;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\i18n\i18n;
use SilverStripe\ORM\FieldType\DBDatetime;

/**
 * What the optional modules know is used when it is there. Stubs stand in for their fields.
 */
class OrderWithOtherModulesTest extends SapphireTest
{
    protected $usesDatabase = true;

    protected static $required_extensions = [
        Order::class => [OrderSuiteFieldsStub::class],
        OrderItem::class => [OrderItemSuiteFieldsStub::class],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        i18n::set_locale('en_GB');
        DBDatetime::set_mock_now('2026-12-10 12:00:00');
    }

    protected function tearDown(): void
    {
        DBDatetime::clear_mock_now();
        parent::tearDown();
    }

    public function testPickedUpCountsAsReceived(): void
    {
        $order = $this->makeOrder(['Dispatched' => '2026-11-02 12:00:00', 'Collected' => '2026-12-07 17:30:00']);

        $this->assertFalse($order->WithdrawalDeadlineIsEstimate());
        $this->assertSame('2026-12-21', $order->WithdrawalLastDay()->getValue());
    }

    public function testLatestReceiptCounts(): void
    {
        $order = $this->makeOrder(['Collected' => '2026-12-01 12:00:00', 'DeliveredAt' => '2026-12-07 12:00:00']);

        $this->assertSame('2026-12-21', $order->WithdrawalLastDay()->getValue());
    }

    public function testOutForDeliveryCountsAsSent(): void
    {
        $order = $this->makeOrder(['OutForDelivery' => '2026-11-11 08:00:00']);

        $this->assertSame('2026-12-09 23:59:59', $order->WithdrawalDeadline()->getValue());
        $this->assertSame(Withdrawal::STATE_EXPIRED, $order->WithdrawalState());
    }

    public function testBusinessOrder(): void
    {
        $order = $this->makeOrder(['VATNumber' => 'NL123456789B01', 'VATNumberStatus' => 'valid']);
        $this->assertSame(Withdrawal::STATE_BUSINESS, $order->WithdrawalState());
        $this->assertStringContainsString('VAT number', $order->WithdrawalText());

        $order = $this->makeOrder(['VATNumber' => 'NL123456789B01', 'VATNumberStatus' => 'unavailable']);
        $this->assertSame(Withdrawal::STATE_BUSINESS, $order->WithdrawalState());

        $order = $this->makeOrder(['VATNumber' => 'NL000000000B00', 'VATNumberStatus' => 'invalid']);
        $this->assertTrue($order->CanWithdraw(), 'A number that doesn\'t exist proves no business');
    }

    public function testOwnTextIsExcluded(): void
    {
        $item = $this->placed(['PersonalisationData' => $this->personalisation('Text', 'Sanne')]);

        $this->assertFalse($item->IsWithdrawable());
        $this->assertSame('personalised', $item->WithdrawalExemptReason);
        $this->assertSame('Made with your own text', $item->WithdrawalExemptReasonText());
        i18n::set_locale('nl_NL');
        $this->assertSame('Gemaakt met eigen tekst', $item->WithdrawalExemptReasonText());

        Config::modify()->set(OrderItemExemptionExtension::class, 'personalised_text', false);
        $item = $this->placed(['PersonalisationData' => $this->personalisation('Text', 'Sanne')]);
        $this->assertTrue($item->IsWithdrawable());
    }

    public function testChoiceFromAListIsOnlyExcludedWhenTheShopWantsThat(): void
    {
        $choice = ['PersonalisationData' => $this->personalisation('Select', 'Script font')];
        $this->assertTrue($this->placed($choice)->IsWithdrawable());

        Config::modify()->set(OrderItemExemptionExtension::class, 'personalised_choice', true);
        $this->assertFalse($this->placed($choice)->IsWithdrawable());
    }

    public function testMadeToOrderIsOnlyExcludedWhenTheShopWantsThat(): void
    {
        $this->assertTrue($this->placed(['StatusCode' => 'made-to-order'])->IsWithdrawable());

        Config::modify()->set(OrderItemExemptionExtension::class, 'made_to_order', true);
        $item = $this->placed(['StatusCode' => 'made-to-order']);
        $this->assertFalse($item->IsWithdrawable());
        $this->assertSame('Made specially for you', $item->WithdrawalExemptReasonText());
    }

    public function testBrokenOrEmptyPersonalisation(): void
    {
        foreach ([null, '', '[]', '{broken', '"text"', '[{"type":"Text","value":" "}]'] as $data) {
            $this->assertTrue($this->placed(['PersonalisationData' => $data])->IsWithdrawable(), (string) $data);
        }
    }

    private function personalisation(string $type, string $value): string
    {
        return (string) json_encode([['key' => 'pf1', 'label' => 'Engraving', 'type' => $type, 'value' => $value]]);
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function placed(array $fields): OrderItem
    {
        $item = OrderItem::create();
        $item->update($fields);
        $item->write();
        $item->onPlacement();
        $item->write();

        return $item;
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function makeOrder(array $fields): Order
    {
        $order = Order::create();
        $order->update($fields + ['Status' => 'Paid', 'Placed' => '2026-09-01 12:00:00']);
        $order->write();
        $item = OrderItem::create();
        $item->OrderID = $order->ID;
        $item->write();

        return $order;
    }
}
