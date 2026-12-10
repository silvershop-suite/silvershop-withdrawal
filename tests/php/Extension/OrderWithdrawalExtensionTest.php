<?php

declare(strict_types=1);

namespace SilverShop\Withdrawal\Tests\Extension;

use SilverShop\Model\Order;
use SilverShop\Model\OrderStatusLog;
use SilverShop\Model\OrderTransition;
use SilverShop\Model\Product\OrderItem;
use SilverShop\Withdrawal\Extension\OrderWithdrawalExtension as Withdrawal;
use SilverShop\Withdrawal\Model\WithdrawalRequest;
use SilverStripe\Control\Email\Email;
use SilverStripe\Core\Config\Config;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\i18n\i18n;
use SilverStripe\Omnipay\Model\Payment;
use SilverStripe\ORM\FieldType\DBDatetime;

/**
 * Until when an order can be withdrawn, and every case in which there is no button. With core only: none of the
 * optional modules is there.
 */
class OrderWithdrawalExtensionTest extends SapphireTest
{
    protected $usesDatabase = true;

    protected function setUp(): void
    {
        parent::setUp();
        i18n::set_locale('en_GB');
        Config::modify()->set(Email::class, 'admin_email', 'shop@example.com');
        DBDatetime::set_mock_now('2026-12-10 12:00:00');
    }

    protected function tearDown(): void
    {
        DBDatetime::clear_mock_now();
        parent::tearDown();
    }

    public function testNotPlaced(): void
    {
        $order = $this->makeOrder(['Status' => 'Cart', 'Placed' => null]);

        $this->assertSame(Withdrawal::STATE_NONE, $order->WithdrawalState());
        $this->assertFalse($order->CanWithdraw());
        $this->assertFalse($order->IsWithinWithdrawalPeriod());
        $this->assertNull($order->WithdrawalInfo());
        $this->assertSame('', $order->WithdrawalText());
    }

    public function testOpenWithoutAnyDate(): void
    {
        $order = $this->makeOrder(['Placed' => '2026-01-05 12:00:00']);

        $this->assertNull($order->WithdrawalDeadline());
        $this->assertNull($order->WithdrawalLastDay());
        $this->assertFalse($order->WithdrawalPeriodExpired());
        $this->assertSame(Withdrawal::STATE_OPEN, $order->WithdrawalState());
        $this->assertSame('You can withdraw until 14 days after you receive the order.', $order->WithdrawalText());
    }

    /**
     * Received on Thursday 26 November: the last day is Thursday 10 December, until midnight.
     */
    public function testReceived(): void
    {
        $order = $this->makeOrder(['DeliveredAt' => '2026-11-26 09:00:00']);

        $this->assertSame('2026-12-10 23:59:59', $order->WithdrawalDeadline()->getValue());
        $this->assertSame('2026-12-10', $order->WithdrawalLastDay()->getValue());
        $this->assertMatchesRegularExpression(
            '/^You can withdraw until the end of Thursday,? 10 December 2026\.$/',
            $order->WithdrawalText()
        );

        DBDatetime::set_mock_now('2026-12-10 23:59:59');
        $this->assertTrue($order->CanWithdraw(), 'The last day counts in full, whatever the hour of receipt');

        DBDatetime::set_mock_now('2026-12-11 00:00:00');
        $this->assertFalse($order->CanWithdraw());
        $this->assertSame(Withdrawal::STATE_EXPIRED, $order->WithdrawalState());
        $this->assertSame('The withdrawal period ended on 10 December 2026.', $order->WithdrawalText());
    }

    public function testExtraDaysOfTheShop(): void
    {
        Config::modify()->set(Withdrawal::class, 'cooling_off_days', 30);
        Config::modify()->set(Withdrawal::class, 'grace_days', 1);
        $order = $this->makeOrder(['DeliveredAt' => '2026-11-16 09:00:00']);

        $this->assertSame('2026-12-17', $order->WithdrawalLastDay()->getValue());
    }

    /**
     * Sent on 12 November, date of receipt unknown: the button closes after 28 days, Thursday 10 December. That isn't
     * shown as the customer's last day, because it is a guess.
     */
    public function testSentButReceiptUnknown(): void
    {
        $order = $this->makeOrder(['Dispatched' => '2026-11-12 16:00:00']);

        $this->assertTrue($order->WithdrawalDeadlineIsEstimate());
        $this->assertSame('2026-12-10 23:59:59', $order->WithdrawalDeadline()->getValue());
        $this->assertNull($order->WithdrawalLastDay());
        $this->assertTrue($order->CanWithdraw());

        DBDatetime::set_mock_now('2026-12-11 00:00:00');
        $this->assertFalse($order->CanWithdraw());
        $this->assertSame(
            'This order was sent more than 28 days ago. Received it less than 14 days ago? '
            . 'Then you can still withdraw.',
            $order->WithdrawalText()
        );
        $this->assertStringEndsWith('/withdraw', $order->WithdrawalInfo()->Link, 'The way out for a late parcel');

        Config::modify()->set(Withdrawal::class, 'assumed_transit_days', 21);
        $this->assertTrue($order->CanWithdraw());

        Config::modify()->set(Withdrawal::class, 'assumed_transit_days', 14);
        Config::modify()->set(Withdrawal::class, 'auto_close_without_delivery', false);
        $this->assertTrue($order->CanWithdraw(), 'As in version 1: never closes without a date of receipt');
    }

    public function testReceiptGoesBeforeSending(): void
    {
        $order = $this->makeOrder(['Dispatched' => '2026-11-02 12:00:00', 'DeliveredAt' => '2026-12-07 12:00:00']);

        $this->assertSame('2026-12-21', $order->WithdrawalLastDay()->getValue());
    }

    public function testSentFromCoresHistory(): void
    {
        if (!class_exists(OrderTransition::class)) {
            $this->markTestSkipped('core before 6.3 keeps no history');
        }

        $order = $this->makeOrder();
        $this->move($order, 'Processing', '2026-10-01 12:00:00');
        $this->assertNull($order->WithdrawalSentAt());

        $this->move($order, 'Sent', '2026-10-05 12:00:00');
        $this->assertSame('2026-10-05 12:00:00', $order->WithdrawalSentAt()->getValue());

        $this->move($order, 'Complete', '2026-11-20 12:00:00');
        $this->assertSame('2026-10-05 12:00:00', $order->WithdrawalSentAt()->getValue(), 'Complete is later than sent');
        $this->assertFalse($order->CanWithdraw());

        $this->move($order, 'Processing', '2026-11-21 12:00:00');
        $this->assertNull($order->WithdrawalSentAt(), 'The shop took "sent" back');
        $this->assertTrue($order->CanWithdraw());

        $this->move($order, 'Sent', '2026-12-01 12:00:00');
        $this->assertSame('2026-12-01 12:00:00', $order->WithdrawalSentAt()->getValue(), 'The last time counts');
    }

    public function testPaidAfterSendingIsStillSent(): void
    {
        if (!class_exists(OrderTransition::class)) {
            $this->markTestSkipped('core before 6.3 keeps no history');
        }

        $order = $this->makeOrder(['Status' => 'Unpaid']);
        $this->move($order, 'Sent', '2026-10-05 12:00:00');
        DBDatetime::set_mock_now('2026-10-20 12:00:00');
        $order->setStatus('Paid', 'payment_received');
        $order->write();
        DBDatetime::set_mock_now('2026-12-10 12:00:00');

        $this->assertSame('2026-10-05 12:00:00', $order->WithdrawalSentAt()->getValue());
    }

    public function testStraightToCompleteCountsAsSent(): void
    {
        if (!class_exists(OrderTransition::class)) {
            $this->markTestSkipped('core before 6.3 keeps no history');
        }

        $order = $this->makeOrder();
        $this->move($order, 'Complete', '2026-10-05 12:00:00');

        $this->assertSame(Withdrawal::STATE_EXPIRED, $order->WithdrawalState());
    }

    public function testSentFromTheStatusLog(): void
    {
        $order = $this->makeOrder();
        $log = OrderStatusLog::create();
        $log->OrderID = $order->ID;
        $log->DispatchedOn = '2026-11-01';
        $log->write();

        $this->assertStringStartsWith('2026-11-01', $order->WithdrawalSentAt()->getValue());
    }

    public function testServicesAndDownloadsStartAtTheOrder(): void
    {
        Config::modify()->set(Withdrawal::class, 'default_basis', Withdrawal::BASIS_PLACED);

        $order = $this->makeOrder(['Placed' => '2026-11-26 12:00:00']);
        $this->assertSame('2026-12-10', $order->WithdrawalLastDay()->getValue());
        $this->assertTrue($order->CanWithdraw());

        $late = $this->makeOrder(['Placed' => '2026-11-25 12:00:00']);
        $this->assertSame(Withdrawal::STATE_EXPIRED, $late->WithdrawalState());
    }

    public function testCancelled(): void
    {
        $order = $this->makeOrder();
        $this->move($order, 'AdminCancelled', '2026-12-03 12:00:00');
        $this->assertSame(Withdrawal::STATE_CANCELLED, $order->WithdrawalState());
        $this->assertFalse($order->CanWithdraw());
        $this->assertSame(
            class_exists(OrderTransition::class) ? 'Cancelled on 3 December 2026.' : 'This order is cancelled.',
            $order->WithdrawalText()
        );

        $this->assertSame(
            'This order is cancelled.',
            $this->makeOrder(['Status' => 'MemberCancelled'])->WithdrawalText(),
            'Without a history there is no date'
        );
    }

    public function testRefunded(): void
    {
        $order = $this->makeOrder();
        $this->pay($order, 'Captured');
        $this->assertTrue($order->CanWithdraw());

        $this->pay($order, 'Refunded');
        $this->assertTrue($order->CanWithdraw(), 'A part is paid back, the rest can still be withdrawn');

        $refunded = $this->makeOrder();
        $this->pay($refunded, 'Refunded');
        $this->assertSame(Withdrawal::STATE_REFUNDED, $refunded->WithdrawalState());
        $this->assertSame('This order is refunded.', $refunded->WithdrawalText());
    }

    public function testUnpaidHasTheButton(): void
    {
        $this->assertTrue($this->makeOrder(['Status' => 'Unpaid'])->CanWithdraw());
    }

    public function testWithdrawn(): void
    {
        $order = $this->makeOrder();
        $request = WithdrawalRequest::create();
        $request->OrderID = $order->ID;
        $request->confirm();
        DBDatetime::set_mock_now('2027-06-01 12:00:00');

        $this->assertTrue($order->HasConfirmedWithdrawal());
        $this->assertSame(Withdrawal::STATE_WITHDRAWN, $order->WithdrawalState(), 'Goes before "expired"');
        $this->assertStringStartsWith('Withdrawn on 10 Dec 2026, 12:00', $order->WithdrawalText());
        $this->assertSame('', $order->WithdrawalInfo()->Link);

        $request->Status = WithdrawalRequest::STATUS_REJECTED;
        $request->write();
        $this->assertTrue($order->CanWithdraw(), 'Rejected by the shop: the button is back');
    }

    public function testSomeProductsExcluded(): void
    {
        $order = $this->makeOrder();
        $this->addItem($order, 'Goes off quickly');

        $this->assertTrue($order->CanWithdraw());
        $this->assertCount(1, $order->WithdrawableItems());
        $this->assertCount(1, $order->WithdrawalExemptItems());
        $this->assertFalse($order->IsFullyWithdrawalExempt());
        $lines = $order->WithdrawalInfo()->Lines->column('Text');
        $this->assertCount(2, $lines);
        $this->assertStringEndsWith('can\'t be withdrawn: Goes off quickly', $lines[1]);
    }

    public function testAllProductsExcluded(): void
    {
        $order = $this->makeOrder([], false);
        $this->addItem($order, 'Goes off quickly');
        $this->addItem($order, 'personalised');

        $this->assertTrue($order->IsFullyWithdrawalExempt());
        $this->assertFalse($order->HasWithdrawableItems());
        $this->assertSame(Withdrawal::STATE_EXEMPT, $order->WithdrawalState());
        $info = $order->WithdrawalInfo();
        $this->assertFalse($info->CanWithdraw);
        $this->assertSame('', $info->Link);
        $this->assertStringEndsWith('Made with your own text', $info->Lines->last()->Text);
    }

    public function testInfoOfAnOpenOrder(): void
    {
        $order = $this->makeOrder(['DeliveredAt' => '2026-12-07 12:00:00']);
        $info = $order->WithdrawalInfo();

        $this->assertSame('withdrawal', $info->Name);
        $this->assertTrue($info->CanWithdraw);
        $this->assertSame('2026-12-21', $info->LastDay->getValue());
        $this->assertSame('Withdraw from my purchase', $info->Label);
        $this->assertSame($order->WithdrawalLink(), $info->Link);
        $this->assertStringStartsWith('http', $info->Link, 'A full address, for emails');
    }

    /**
     * A server in UTC, a shop in Amsterdam: the end and the day that is shown are those of the shop.
     */
    public function testTimezoneOfTheShop(): void
    {
        $php = date_default_timezone_get();
        date_default_timezone_set('UTC');
        Config::modify()->set('SilverShop\Withdrawal\Period\WithdrawalPeriod', 'timezone', 'Europe/Amsterdam');
        try {
            $order = $this->makeOrder(['DeliveredAt' => '2026-11-30 23:30:00']);
            $this->assertSame('2026-12-15 22:59:59', $order->WithdrawalDeadline()->getValue());
            $this->assertSame('2026-12-15', $order->WithdrawalLastDay()->getValue());

            DBDatetime::set_mock_now('2026-12-10 23:30:00');
            $request = WithdrawalRequest::create();
            $request->OrderID = $order->ID;
            $request->confirm();
            $this->assertStringStartsWith('Withdrawn on 11 Dec 2026, 00:30', $order->WithdrawalText());
        } finally {
            date_default_timezone_set($php);
        }
    }

    public function testCmsFields(): void
    {
        $order = $this->makeOrder(['DeliveredAt' => '2026-12-07 12:00:00']);
        $fields = $order->getCMSFields();

        $this->assertNotNull($fields->dataFieldByName('DeliveredAt'));
        $this->assertNotNull($fields->dataFieldByName('WithdrawalRequests'));
        $summary = $fields->fieldByName('Root.Withdrawal.WithdrawalSummary')->getContent();
        $this->assertStringContainsString('21 December 2026', (string) $summary);
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function makeOrder(array $fields = [], bool $withItem = true): Order
    {
        $order = Order::create();
        $order->update($fields + [
            'Status' => 'Paid',
            'Placed' => '2026-09-01 12:00:00',
            'Email' => 'guest@example.com',
        ]);
        $order->write();
        if ($withItem) {
            $this->addItem($order);
        }

        return $order;
    }

    private function addItem(Order $order, string $exemptBecause = ''): void
    {
        $item = OrderItem::create();
        $item->OrderID = $order->ID;
        $item->Quantity = 1;
        $item->setField('WithdrawalExempt', $exemptBecause !== '');
        $item->setField('WithdrawalExemptReason', $exemptBecause);
        $item->write();
    }

    private function move(Order $order, string $status, string $when): void
    {
        DBDatetime::set_mock_now($when);
        $order->Status = $status;
        $order->write();
        DBDatetime::set_mock_now('2026-12-10 12:00:00');
    }

    private function pay(Order $order, string $status): void
    {
        $payment = Payment::create()->init('Manual', 10, 'EUR');
        $payment->OrderID = $order->ID;
        $payment->Status = $status;
        $payment->write();
    }
}
