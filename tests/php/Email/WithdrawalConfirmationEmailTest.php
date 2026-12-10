<?php

declare(strict_types=1);

namespace SilverShop\Withdrawal\Tests\Email;

use SilverShop\Extension\ShopConfigExtension;
use SilverShop\Model\Order;
use SilverShop\Withdrawal\Email\WithdrawalConfirmationEmail;
use SilverShop\Withdrawal\Email\WithdrawalShopEmail;
use SilverShop\Withdrawal\Model\WithdrawalRequest;
use SilverShop\Withdrawal\Tests\Stub\ShopContactStub;
use SilverStripe\Control\Email\Email;
use SilverStripe\Core\Config\Config;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\i18n\i18n;
use SilverStripe\ORM\FieldType\DBDatetime;
use SilverStripe\SiteConfig\SiteConfig;

/**
 * The email to the customer and the one to the shop.
 */
class WithdrawalConfirmationEmailTest extends SapphireTest
{
    protected $usesDatabase = true;

    protected static $required_extensions = [
        SiteConfig::class => [ShopContactStub::class],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        i18n::set_locale('en_GB');
        Config::modify()->set(Email::class, 'admin_email', 'shop@example.com');
        DBDatetime::set_mock_now('2026-12-10 14:05:00');
    }

    protected function tearDown(): void
    {
        DBDatetime::clear_mock_now();
        parent::tearDown();
    }

    public function testHasTheWholeStatement(): void
    {
        $this->assertTrue(WithdrawalConfirmationEmail::send_for($this->makeRequest(['Name' => "O'Brien & Zn"])));
        $email = $this->findEmail('guest@example.com');

        $this->assertStringContainsString('TEST123', $email['Subject']);
        foreach ([html_entity_decode($email['Content'], ENT_QUOTES), $email['PlainContent']] as $text) {
            foreach (['TEST123', "O'Brien & Zn", 'Too small', '10 Dec 2026, 14:05', 'I withdraw'] as $part) {
                $this->assertStringContainsString($part, $text);
            }
        }
    }

    public function testStampsNotificationLogHeaders(): void
    {
        $request = $this->makeRequest();
        foreach ([WithdrawalConfirmationEmail::class, WithdrawalShopEmail::class] as $class) {
            $headers = $class::create_for($request)->getHeaders();
            $this->assertSame(
                $class::NOTIFICATION_KEY,
                $headers->get('X-SilverShop-Notification-Key')->getBodyAsString()
            );
            $this->assertSame(
                (string) $request->OrderID,
                $headers->get('X-SilverShop-Order-ID')->getBodyAsString()
            );
        }
    }

    /**
     * Anybody can put any address on the start page. So no advertising with a link that works.
     */
    public function testNoWorkingLinksFromTheStartPage(): void
    {
        $fields = [
            'Name' => 'Win at evil.com',
            'OrderNumber' => 'www.evil.com/prize',
            'Reason' => 'See https://evil.com/x.Thanks, J.de Vries. It cost 3.50',
        ];
        $request = $this->makeRequest($fields + ['Source' => WithdrawalRequest::SOURCE_START]);
        WithdrawalConfirmationEmail::send_for($request);
        $email = $this->findEmail('guest@example.com');

        $this->assertStringNotContainsString('TEST123', $email['Content'] . $email['Subject'], 'Nothing of the order');
        foreach ([$email['Content'], $email['PlainContent'], $email['Subject']] as $text) {
            $this->assertStringNotContainsString('evil.com', $text);
            $this->assertStringNotContainsString('https://evil', $text);
        }
        $this->assertStringContainsString('J. de Vries. It cost 3.50', $email['PlainContent'], 'Still readable');

        $request = $this->makeRequest($fields);
        $this->assertStringContainsString('evil.com', WithdrawalConfirmationEmail::statement($request)->Name);
    }

    public function testSender(): void
    {
        $from = function (): string {
            return WithdrawalConfirmationEmail::create_for($this->makeRequest())->getFrom()[0]->getAddress();
        };
        $this->assertSame('shop@example.com', $from());

        Config::modify()->set(Email::class, 'admin_email', ['named@example.com' => 'The shop']);
        $this->assertSame('named@example.com', $from());

        SiteConfig::current_site_config()->update(['ContactEmail' => 'hello@example.com'])->write();
        $this->assertSame('hello@example.com', $from());

        Config::modify()->set(ShopConfigExtension::class, 'email_from', 'orders@example.com');
        $this->assertSame('orders@example.com', $from(), 'The same as core\'s order emails');
    }

    public function testShopEmail(): void
    {
        $request = $this->makeRequest();
        $this->assertTrue(WithdrawalShopEmail::send_for($request));
        $email = $this->findEmail('shop@example.com');

        $this->assertSame('Withdrawal for order TEST123', $email['Subject']);
        $this->assertStringContainsString('/admin/withdrawals/', $email['Content']);
        $this->assertStringContainsString('Send a confirmation yourself', $email['Content']);
        $replyTo = WithdrawalShopEmail::create_for($request)->getReplyTo()[0]->getAddress();
        $this->assertSame('guest@example.com', $replyTo);
    }

    public function testWhereTheShopEmailGoes(): void
    {
        $to = fn (): string => WithdrawalShopEmail::create_for($this->makeRequest())->getTo()[0]->getAddress();
        $this->assertSame('shop@example.com', $to());
        SiteConfig::current_site_config()->update(['ContactEmail' => 'hello@example.com'])->write();
        $this->assertSame('hello@example.com', $to());
        Config::modify()->set(WithdrawalShopEmail::class, 'to_email', 'returns@example.com');
        $this->assertSame('returns@example.com', $to());
    }

    public function testShopEmailInTheLanguageOfTheShopOrNotAtAll(): void
    {
        Config::modify()->set(WithdrawalShopEmail::class, 'locale', 'nl_NL');
        WithdrawalShopEmail::send_for($this->makeRequest());
        $this->assertSame('Herroeping van bestelling TEST123', $this->findEmail('shop@example.com')['Subject']);
        $this->assertSame('en_GB', i18n::get_locale());

        $this->clearEmails();
        Config::modify()->set(WithdrawalShopEmail::class, 'enabled', false);
        $this->assertFalse(WithdrawalShopEmail::send_for($this->makeRequest()));
        $this->assertNull($this->findEmail('shop@example.com'));
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function makeRequest(array $fields = []): WithdrawalRequest
    {
        $order = Order::create();
        $order->update(['Status' => 'Paid', 'Reference' => 'TEST123', 'Placed' => '2026-12-01']);
        $order->write();

        $request = WithdrawalRequest::create();
        $request->update($fields + [
            'OrderID' => $order->ID,
            'OrderNumber' => 'TEST123',
            'Name' => 'Sanne',
            'Reason' => 'Too small',
            'ContactEmail' => 'guest@example.com',
        ]);
        $request->confirm();

        return $request;
    }
}
