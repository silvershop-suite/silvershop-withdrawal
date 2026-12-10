<?php

declare(strict_types=1);

namespace SilverShop\Withdrawal\Tests\Control;

use SilverShop\Extension\OrderManipulationExtension;
use SilverShop\Model\Order;
use SilverShop\Model\OrderItem;
use SilverShop\Withdrawal\Extension\OrderWithdrawalExtension;
use SilverShop\Withdrawal\Model\WithdrawalRequest;
use SilverShop\Withdrawal\Tests\Stub\FailingMailer;
use SilverShop\Withdrawal\Tests\Stub\OrderGuestTokenStub;
use SilverStripe\Control\Email\Email;
use SilverStripe\Core\Config\Config;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Dev\FunctionalTest;
use SilverStripe\i18n\i18n;
use SilverStripe\ORM\FieldType\DBDatetime;
use Symfony\Component\Mailer\MailerInterface;

/**
 * The page of one order: who can open it, the form, and what happens after the confirmation.
 *
 * order-confirmation, which gives an order its GuestToken, isn't installed here; {@link OrderGuestTokenStub} adds the
 * field.
 */
class WithdrawalControllerTest extends FunctionalTest
{
    use ReadsHtml;

    protected $usesDatabase = true;

    protected static $required_extensions = [
        Order::class => [
            OrderGuestTokenStub::class,
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        i18n::set_locale('en_GB');
        Config::modify()->set(Email::class, 'admin_email', 'shop@example.com');
        DBDatetime::set_mock_now('2026-10-14 12:00:00');
    }

    protected function tearDown(): void
    {
        DBDatetime::clear_mock_now();
        parent::tearDown();
    }

    /**
     * The address as it is in emails that were sent with version 1.
     */
    public function testLinkFromAnOldEmail(): void
    {
        $order = $this->makeOrder();
        $this->assertStringEndsWith('/withdraw/' . $order->ID . '?t=' . $order->GuestToken, $order->WithdrawalLink());

        $response = $this->get('withdraw/' . $order->ID . '?t=' . $order->GuestToken);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('00007', $response->getBody());
        $this->assertStringContainsString('no-store', (string) $response->getHeader('Cache-Control'));
        $this->assertSame('noindex', $response->getHeader('X-Robots-Tag'));
        $this->assertSame('same-origin', $response->getHeader('Referrer-Policy'));
    }

    /**
     * A wrong token, no token and an order that doesn't exist: the same answer, and it helps.
     */
    public function testOtherLinksLeadToTheStartPage(): void
    {
        $order = $this->makeOrder();
        $this->autoFollowRedirection = false;
        $links = [$order->ID . '?t=not-the-token', (string) $order->ID, $order->ID . '?t=', '999999?t=whatever'];
        foreach ($links as $link) {
            $response = $this->get('withdraw/' . $link);
            $this->assertSame(302, $response->getStatusCode(), $link);
            $this->assertStringEndsWith('withdraw?link=unknown', (string) $response->getHeader('Location'), $link);
        }

        $response = $this->get('withdraw?link=unknown');
        $this->assertStringContainsString('open an order here', $response->getBody());
        $this->byId('StartForm');
    }

    public function testEmptyTokenOpensNothing(): void
    {
        $order = $this->makeOrder(['GuestToken' => '']);
        $this->autoFollowRedirection = false;

        $this->assertSame(302, $this->get('withdraw/' . $order->ID . '?t=')->getStatusCode());
    }

    public function testCustomerOpensOwnOrderOnly(): void
    {
        $member = $this->createMemberWithPermission('SOMETHING');
        $own = $this->makeOrder(['MemberID' => $member->ID]);
        $other = $this->makeOrder(['Reference' => '00008']);
        $this->logInAs($member);
        $this->autoFollowRedirection = false;

        $this->assertSame(200, $this->get('withdraw/' . $own->ID)->getStatusCode());
        $this->assertSame(302, $this->get('withdraw/' . $other->ID)->getStatusCode());
    }

    public function testBrowserThatPlacedTheOrder(): void
    {
        $order = $this->makeOrder();
        $this->session()->set('OrderManipulation.historicalorders', [$order->ID => $order->ID]);

        $this->assertSame(
            'OrderManipulation.historicalorders',
            OrderManipulationExtension::config()->get('sessname')
        );
        $this->assertStringContainsString('00007', $this->get('withdraw/' . $order->ID)->getBody());
    }

    public function testNameAndEmailAreFilledInAndCanBeChanged(): void
    {
        $order = $this->makeOrder();
        $this->get($order->WithdrawalLink());
        $this->assertSame('Sanne de Vries', $this->valueOf('Name'));
        $this->assertSame('guest@example.com', $this->valueOf('ContactEmail'));
        $this->assertCount(1, $this->elements('//form[@id="WithdrawalForm"]//*[@type="submit"]'));

        $this->submitForm('WithdrawalForm', 'action_doWithdrawal', [
            'Name' => 'S. de Vries',
            'ContactEmail' => 'other@example.com',
            'ReasonCode' => 'changed-mind',
            'Reason' => 'Too small',
        ]);

        $request = $order->LatestWithdrawalRequest();
        $this->assertSame('S. de Vries', $request->Name);
        $this->assertSame('00007', $request->OrderNumber);
        $this->assertSame(WithdrawalRequest::SOURCE_ORDER, $request->Source);
        $this->assertSame(WithdrawalRequest::STATUS_ACKNOWLEDGED, $request->Status);
        $this->assertNotEmpty($request->ConfirmedAt);
        $this->assertTrue((bool) $request->WithinWindow);
        $this->assertEmailSent('other@example.com', null, '/order 00007/', '/Changed my mind: Too small/');
        $this->assertEmailSent('shop@example.com', null, '/order 00007/');

        $body = $this->mainSession->lastContent();
        $this->assertStringContainsString('Withdrawal received', $body);
        $this->assertStringContainsString('A copy has been emailed to', $body);
        $this->assertStringContainsString('other@example.com', $body);
    }

    public function testMissingNameKeepsTheRest(): void
    {
        $order = $this->makeOrder();
        $this->get($order->WithdrawalLink());
        $this->submitForm('WithdrawalForm', 'action_doWithdrawal', [
            'Name' => '',
            'ContactEmail' => 'other@example.com',
        ]);

        $this->assertSame('Fill in your name.', $this->byId('WithdrawalForm_Name_error')->textContent);
        $this->assertSame('', $this->valueOf('Name'));
        $this->assertSame('other@example.com', $this->valueOf('ContactEmail'));
        $this->assertCount(0, WithdrawalRequest::get());

        $this->submitForm('WithdrawalForm', 'action_doWithdrawal', ['Name' => 'Sanne']);
        $this->assertSame('other@example.com', $order->LatestWithdrawalRequest()->ContactEmail);
    }

    public function testConfirmingTwiceGivesTheFirstAnswer(): void
    {
        $order = $this->makeOrder();
        $data = [
            'OrderID' => $order->ID,
            'Token' => $order->GuestToken,
            'Name' => 'Sanne',
            'ContactEmail' => 'guest@example.com',
            'action_doWithdrawal' => 1,
        ];
        $this->post('withdraw/WithdrawalForm', $data);
        $response = $this->post('withdraw/WithdrawalForm', $data);

        $this->assertStringContainsString('Withdrawal received', $response->getBody());
        $this->assertCount(1, WithdrawalRequest::get());
    }

    public function testWrongTokenInTheForm(): void
    {
        $order = $this->makeOrder();
        $response = $this->post('withdraw/WithdrawalForm', [
            'OrderID' => $order->ID,
            'Token' => 'not-the-token',
            'Name' => 'Sanne',
            'ContactEmail' => 'guest@example.com',
            'action_doWithdrawal' => 1,
        ]);

        $this->assertCount(0, WithdrawalRequest::get());
        $this->assertStringContainsString('StartForm', $response->getBody());
    }

    public function testExpiredOrderHasNoFormButAWayOut(): void
    {
        $order = $this->makeOrder(['DeliveredAt' => '2026-09-01 12:00:00']);
        $body = $this->get($order->WithdrawalLink())->getBody();
        $this->assertStringContainsString('The withdrawal period ended on 15 September 2026.', $body);
        $this->assertCount(0, $this->elements('//form'));
        $this->assertCount(1, $this->elements('//a[@href="/withdraw"]'));

        $this->post('withdraw/WithdrawalForm', [
            'OrderID' => $order->ID,
            'Token' => $order->GuestToken,
            'Name' => 'Sanne',
            'ContactEmail' => 'guest@example.com',
            'action_doWithdrawal' => 1,
        ]);
        $this->assertCount(0, WithdrawalRequest::get());
    }

    public function testExcludedProductsWithTheirReason(): void
    {
        $order = $this->makeOrder();
        $item = OrderItem::create();
        $item->update(['OrderID' => $order->ID, 'WithdrawalExempt' => 1, 'WithdrawalExemptReason' => 'personalised']);
        $item->write();

        $body = $this->get($order->WithdrawalLink())->getBody();
        $this->assertSame(1, substr_count($body, 'Made with your own text'));
        $this->byId('WithdrawalForm');
    }

    public function testMailServerDown(): void
    {
        Injector::inst()->registerService(new FailingMailer(), MailerInterface::class);
        $order = $this->makeOrder();
        $this->get($order->WithdrawalLink());
        $response = $this->submitForm('WithdrawalForm', 'action_doWithdrawal');

        $this->assertStringNotContainsString('has been emailed', $response->getBody());
        $this->assertStringContainsString('Print or save this page', $response->getBody());
        $this->assertTrue($order->HasConfirmedWithdrawal());
    }

    public function testCancelsTheOrderOnlyWhenTheShopWantsThat(): void
    {
        $order = $this->makeOrder();
        $this->get($order->WithdrawalLink());
        $this->submitForm('WithdrawalForm', 'action_doWithdrawal');
        $this->assertSame('Paid', Order::get()->byID($order->ID)->Status);

        Config::modify()->set(OrderWithdrawalExtension::class, 'cancel_order_on_withdrawal', true);
        $order = $this->makeOrder(['Reference' => '00008']);
        $this->get($order->WithdrawalLink());
        $this->submitForm('WithdrawalForm', 'action_doWithdrawal');
        $this->assertSame('MemberCancelled', Order::get()->byID($order->ID)->Status);
    }

    private function valueOf(string $field): string
    {
        return $this->byId('WithdrawalForm_' . $field)->getAttribute('value');
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function makeOrder(array $fields = []): Order
    {
        $order = Order::create();
        $order->update($fields + [
            'Status' => 'Paid',
            'Reference' => '00007',
            'Placed' => '2026-08-31 12:00:00',
            'FirstName' => 'Sanne',
            'Surname' => 'de Vries',
            'Email' => 'guest@example.com',
            'GuestToken' => bin2hex(random_bytes(16)),
        ]);
        $order->write();

        $item = OrderItem::create();
        $item->OrderID = $order->ID;
        $item->Quantity = 1;
        $item->write();

        return $order;
    }
}
