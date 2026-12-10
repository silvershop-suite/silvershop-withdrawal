<?php

declare(strict_types=1);

namespace SilverShop\Withdrawal\Tests\Control;

use Psr\SimpleCache\CacheInterface;
use SilverShop\Model\Order;
use SilverShop\Model\OrderItem;
use SilverShop\Withdrawal\Control\WithdrawalController;
use SilverShop\Withdrawal\Extension\OrderWithdrawalExtension;
use SilverShop\Withdrawal\Form\WithdrawalStartForm;
use SilverShop\Withdrawal\Model\WithdrawalRequest;
use SilverShop\Withdrawal\Service\WithdrawalLimits;
use SilverShop\Withdrawal\Tests\Stub\FailingMailer;
use SilverShop\Withdrawal\Tests\Stub\ShopContactStub;
use SilverStripe\Control\Email\Email;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Core\Config\Config;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Dev\FunctionalTest;
use SilverStripe\i18n\i18n;
use SilverStripe\ORM\FieldType\DBDatetime;
use SilverStripe\SiteConfig\SiteConfig;
use Symfony\Component\Mailer\MailerInterface;

/**
 * The start page for everybody: form, confirmation, done. With and without an order that belongs to it.
 */
class WithdrawalStartPageTest extends FunctionalTest
{
    use ReadsHtml;

    protected $usesDatabase = true;

    protected static $required_extensions = [
        SiteConfig::class => [ShopContactStub::class],
    ];

    private const CUSTOMER = 'sanne@example.com';

    private const SHOP = 'shop@example.com';

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();
        i18n::set_locale('en_GB');
        Config::modify()->set(Email::class, 'admin_email', self::SHOP);
        DBDatetime::set_mock_now('2026-12-10 14:05:00');
        Injector::inst()->get(CacheInterface::class . '.RateLimiter')->clear();

        $this->order = Order::create();
        $this->order->update([
            'Status' => 'Paid',
            'Placed' => '2026-12-08 12:00:00',
            'Reference' => '00132',
            'FirstName' => 'Secret',
            'Surname' => 'Person',
            'Email' => self::CUSTOMER,
        ]);
        $this->order->write();
        $item = OrderItem::create();
        $item->OrderID = $this->order->ID;
        $item->write();
    }

    protected function tearDown(): void
    {
        DBDatetime::clear_mock_now();
        parent::tearDown();
    }

    public function testWholeFlowWithAnOrder(): void
    {
        $response = $this->get('withdraw');
        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('no-store', (string) $response->getHeader('Cache-Control'));

        $response = $this->fillIn(['Reason' => "Too small\nand too red"]);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('Check and confirm', $response->getBody());
        $this->assertStringContainsString('Too small', $response->getBody());
        $this->assertCount(1, $this->elements('//*[@type="submit"]'));
        $this->assertCount(0, WithdrawalRequest::get(), 'Nothing is kept before the confirmation');
        $this->assertNull($this->findEmail(self::CUSTOMER));

        $response = $this->confirm();
        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('Withdrawal received', $response->getBody());
        $this->assertStringContainsString('10 Dec 2026, 14:05', $response->getBody());
        $this->assertStringContainsString('A copy has been emailed to ' . self::CUSTOMER, $this->text($response));

        $request = WithdrawalRequest::get()->first();
        $this->assertSame((int) $this->order->ID, (int) $request->OrderID);
        $this->assertSame(WithdrawalRequest::SOURCE_START, $request->Source);
        $this->assertSame(WithdrawalRequest::STATUS_ACKNOWLEDGED, $request->Status);
        $this->assertSame('2026-12-10 14:05:00', $request->ConfirmedAt);
        $this->assertTrue((bool) $request->WithinWindow);
        $this->assertNotEmpty($request->ShopNotifiedAt);
        $this->assertEmailSent(self::CUSTOMER);
        $this->assertEmailSent(self::SHOP, null, '/order 00132/');
        $this->assertSame(OrderWithdrawalExtension::STATE_WITHDRAWN, $this->order->WithdrawalState());
    }

    /**
     * The heart of it: a visitor can't find out whether an order exists. Page, status code and email are the same,
     * apart from what the visitor typed.
     */
    public function testSameAnswerWithAndWithoutAnOrder(): void
    {
        $answers = [];
        foreach (['match' => '00132', 'no such order' => '00999'] as $case => $number) {
            $this->clearEmails();
            $this->get('withdraw');
            $confirm = $this->fillIn(['OrderNumber' => $number]);
            $this->autoFollowRedirection = false;
            $post = $this->confirm();
            $this->autoFollowRedirection = true;
            $done = $this->get('withdraw/done');
            $reference = WithdrawalRequest::get()->sort('ID', 'DESC')->first()->Reference;
            $email = $this->findEmail(self::CUSTOMER);
            $same = static fn (string $text): string => (string) preg_replace(
                '/(name="(Key|SecurityID)" value=")\w+|' . $reference . '|' . $number . '/',
                '*',
                $text
            );
            $answers[$case] = [
                $confirm->getStatusCode(),
                $same($confirm->getBody()),
                $post->getStatusCode(),
                $post->getHeader('Location'),
                $done->getStatusCode(),
                $same($done->getBody()),
                $same($email['Subject'] . $email['Content'] . $email['PlainContent']),
            ];
        }

        $this->assertSame($answers['match'], $answers['no such order']);
        $this->assertStringNotContainsString('Secret', implode('', $answers['match']), 'Nothing of the order itself');
        $this->assertSame(
            [(int) $this->order->ID, 0],
            array_map('intval', WithdrawalRequest::get()->sort('ID')->column('OrderID'))
        );
    }

    public function testTypingMistakeIsKeptForTheShop(): void
    {
        $this->get('withdraw');
        $this->fillIn(['ContactEmail' => 'sane@example.com']);
        $this->confirm();

        $request = WithdrawalRequest::get()->first();
        $this->assertSame(0, (int) $request->OrderID);
        $this->assertSame('00132', $request->OrderNumber);
        $this->assertSame('Check by hand: 00132', $request->getOrderSummary());
        $this->assertEmailSent('sane@example.com');
        $this->assertEmailSent(self::SHOP, null, '/order not found/');
        $this->assertTrue($this->order->CanWithdraw(), 'The order itself is untouched');
    }

    public function testStartPageNeverChangesTheOrder(): void
    {
        Config::modify()->set(OrderWithdrawalExtension::class, 'cancel_order_on_withdrawal', true);
        $this->get('withdraw');
        $this->fillIn();
        $this->confirm();

        $this->assertSame('Paid', Order::get()->byID($this->order->ID)->Status);
    }

    public function testAcceptsLateWithdrawals(): void
    {
        $this->order->DeliveredAt = '2026-10-01 12:00:00';
        $this->order->Placed = '2026-09-28 12:00:00';
        $this->order->write();
        $this->get('withdraw');
        $this->fillIn();
        $this->confirm();

        $request = WithdrawalRequest::get()->first();
        $this->assertSame((int) $this->order->ID, (int) $request->OrderID);
        $this->assertFalse((bool) $request->WithinWindow);
        $this->assertSame('No', $request->getPeriodSummary());
    }

    public function testErrorsAtTheField(): void
    {
        $this->get('withdraw');
        $response = $this->fillIn(['Name' => '', 'ContactEmail' => 'sanne@', 'OrderNumber' => 'two mugs']);

        $this->assertSame(200, $response->getStatusCode());
        $name = $this->byId('StartForm_Name');
        $this->assertSame('true', $name->getAttribute('aria-invalid'));
        $this->assertSame('StartForm_Name_error', $name->getAttribute('aria-describedby'));
        $this->assertTrue($name->hasAttribute('autofocus'));
        $this->assertSame('Fill in your name.', $this->byId('StartForm_Name_error')->textContent);
        $email = $this->byId('StartForm_ContactEmail');
        $this->assertSame(
            'StartForm_ContactEmail_hint StartForm_ContactEmail_error',
            $email->getAttribute('aria-describedby')
        );
        $this->assertNotSame('', trim($this->byId('StartForm_ContactEmail_error')->textContent));
        $this->assertFalse($email->hasAttribute('autofocus'), 'Only the first error gets the focus');
        $this->assertSame('sanne@', $email->getAttribute('value'), 'What was typed stays');
        $number = $this->byId('StartForm_OrderNumber');
        $this->assertSame('two mugs', $number->getAttribute('value'));
        $this->assertFalse($number->hasAttribute('aria-invalid'));

        $this->assertStringNotContainsString('_error"', $this->get('withdraw')->getBody(), 'The error shows once');
    }

    /**
     * For sites with a script of their own that checks a form and only colours the field.
     */
    public function testRequiredFieldsCarryTheirOwnText(): void
    {
        $this->get('withdraw');
        $texts = [];
        foreach ($this->elements('//form//*[@required]') as $field) {
            $texts[$field->getAttribute('name')] = $field->getAttribute('data-msg-required');
        }

        $this->assertSame(['Name', 'OrderNumber', 'ContactEmail'], array_keys($texts));
        $this->assertNotContains('', $texts);
        $this->assertSame('Fill in your name.', $texts['Name']);
    }

    public function testChangingTheDetails(): void
    {
        $this->get('withdraw');
        $this->fillIn(['Name' => 'Sane']);
        $this->get('withdraw');
        $this->assertSame('Sane', $this->byId('StartForm_Name')->getAttribute('value'));

        $this->fillIn(['Name' => 'Sanne']);
        $this->confirm();
        $this->assertSame(['Sanne'], WithdrawalRequest::get()->column('Name'));
    }

    public function testConfirmingTwice(): void
    {
        $this->get('withdraw');
        $this->fillIn();
        $page = $this->mainSession->lastContent();
        preg_match('/name="Key" value="(\w+)"/', $page, $key);
        $this->confirm();
        $response = $this->post('withdraw/ConfirmForm', ['Key' => $key[1], 'action_doConfirm' => 1]);

        $this->assertStringContainsString('Withdrawal received', $response->getBody());
        $this->assertCount(1, WithdrawalRequest::get());
    }

    public function testSecondWindowWithOtherDetails(): void
    {
        $this->get('withdraw');
        $this->fillIn();
        $response = $this->post('withdraw/ConfirmForm', ['Key' => 'of-the-other-window', 'action_doConfirm' => 1]);

        $this->assertStringContainsString('changed in another window', $response->getBody());
        $this->assertCount(0, WithdrawalRequest::get());
    }

    public function testConfirmWithoutDetails(): void
    {
        $response = $this->get('withdraw/confirm');
        $this->assertStringContainsString('Nothing has been sent yet', $response->getBody());

        $this->get('withdraw');
        $this->fillIn();
        DBDatetime::set_mock_now('2026-12-10 15:06:00');
        $response = $this->confirm();
        $this->assertStringContainsString('Nothing has been sent yet', $response->getBody());
        $this->assertCount(0, WithdrawalRequest::get());
    }

    public function testDoneIsOnlyForThisVisitor(): void
    {
        $this->get('withdraw');
        $this->fillIn();
        $this->confirm();
        $this->assertStringContainsString('Withdrawal received', $this->get('withdraw/done')->getBody());

        $this->session()->clear('SilverShopWithdrawal');
        $response = $this->get('withdraw/done');
        $this->assertStringNotContainsString('Withdrawal received', $response->getBody());
        $this->assertStringNotContainsString(self::CUSTOMER, $response->getBody());
    }

    public function testMailServerDown(): void
    {
        Injector::inst()->registerService(new FailingMailer(), MailerInterface::class);
        $this->get('withdraw');
        $this->fillIn();
        $response = $this->confirm();

        $this->assertStringContainsString('Withdrawal received', $response->getBody());
        $this->assertStringNotContainsString('has been emailed', $response->getBody());
        $this->assertStringContainsString('Print or save this page', $response->getBody());
        $request = WithdrawalRequest::get()->first();
        $this->assertSame(WithdrawalRequest::STATUS_CONFIRMED, $request->Status);
        $this->assertEmpty($request->AcknowledgedAt);
        $this->assertEmpty($request->ShopNotifiedAt);
        $this->assertTrue($request->IsOperative());
    }

    /**
     * The hidden field can also be filled in by a browser. So the statement is kept and the shop knows, but nobody else
     * gets an email.
     */
    public function testSpamFieldFilledIn(): void
    {
        $this->get('withdraw');
        $this->fillIn([WithdrawalStartForm::SPAM_FIELD => 'buy now']);
        $response = $this->confirm();

        $this->assertStringContainsString('Print or save this page', $response->getBody());
        $this->assertTrue((bool) WithdrawalRequest::get()->first()->Suspect);
        $this->assertNull($this->findEmail(self::CUSTOMER));
        $this->assertEmailSent(self::SHOP);
    }

    public function testSpamFieldIsHiddenForPeople(): void
    {
        $this->get('withdraw');
        $field = $this->byId('StartForm_' . WithdrawalStartForm::SPAM_FIELD);
        $this->assertSame('-1', $field->getAttribute('tabindex'));
        $this->assertSame('off', $field->getAttribute('autocomplete'));
        $this->assertFalse($field->hasAttribute('required'));
        $this->assertCount(1, $this->elements(
            '//*[@class="silvershop-withdrawal__extra" and @aria-hidden="true"]//input'
        ));
    }

    /**
     * Somebody fills in another person's address again and again: five emails a day, and everything is still kept.
     */
    public function testLimitPerRecipient(): void
    {
        Config::modify()->set(WithdrawalLimits::class, 'recipient_emails', 2);
        foreach ([1, 2, 3] as $time) {
            $this->clearEmails();
            $this->get('withdraw');
            $this->fillIn(['ContactEmail' => $time === 3 ? 'SANNE@example.com' : self::CUSTOMER]);
            $response = $this->confirm();
            $this->assertSame(
                $time < 3,
                str_contains($this->text($response), 'has been emailed'),
                'The page only says so when it is true'
            );
        }

        $this->assertNull($this->findEmail('SANNE@example.com'));
        $this->assertCount(3, WithdrawalRequest::get());
    }

    public function testLimitPerVisitor(): void
    {
        Config::modify()->set(WithdrawalLimits::class, 'visitor_emails', 1);
        Config::modify()->set(WithdrawalLimits::class, 'visitor_statements', 2);
        SiteConfig::current_site_config()->update(['ContactEmail' => 'hello@example.com'])->write();

        foreach ([1, 2] as $time) {
            $this->get('withdraw');
            $this->fillIn(['ContactEmail' => $time . '@example.com']);
            $this->assertSame(200, $this->confirm()->getStatusCode());
        }
        $this->assertNotNull($this->findEmail('1@example.com'));
        $this->assertNull($this->findEmail('2@example.com'), 'Above the first limit: kept, without an email');
        $this->assertCount(2, WithdrawalRequest::get());

        $this->get('withdraw');
        $this->fillIn(['ContactEmail' => '3@example.com']);
        $response = $this->confirm();
        $this->assertSame(429, $response->getStatusCode());
        $this->assertStringContainsString('Not sent yet', $response->getBody());
        $this->assertStringContainsString('hello@example.com', $response->getBody(), 'Another way to reach the shop');
        $this->assertStringContainsString('3@example.com', $response->getBody(), 'What was typed stays');
        $this->assertCount(2, WithdrawalRequest::get());

        // An hour later. (The limiter's cache runs on the real clock.)
        Injector::inst()->get(CacheInterface::class . '.RateLimiter')->clear();
        $this->get('withdraw/confirm');
        $this->assertSame(200, $this->confirm()->getStatusCode(), 'The details were still there');
        $this->assertCount(3, WithdrawalRequest::get());
    }

    public function testLimitOfEmailsToTheShop(): void
    {
        Config::modify()->set(WithdrawalLimits::class, 'shop_emails', 2);
        $last = [];
        foreach ([1, 2, 3] as $time) {
            $this->clearEmails();
            $this->get('withdraw');
            $this->fillIn(['ContactEmail' => $time . '@example.com']);
            $this->confirm();
            $email = $this->findEmail(self::SHOP);
            $last[] = $email === null ? null : str_contains($email['Content'], 'no more emails about them for an hour');
        }

        $this->assertSame([false, true, null], $last);
        $this->assertCount(3, WithdrawalRequest::get());
    }

    public function testTextsAreEscapedAndOnOneLine(): void
    {
        $this->get('withdraw');
        $response = $this->fillIn([
            'Name' => "<b>O'Brien</b> & co\r\nBcc: x@example.com",
            'Reason' => '<script>alert(1)</script>',
        ]);
        $this->assertStringNotContainsString('<script>alert', $response->getBody());
        $response = $this->confirm();
        $this->assertStringNotContainsString('<script>alert', $response->getBody());

        $this->assertSame("<b>O'Brien</b> & co Bcc: x@example.com", WithdrawalRequest::get()->first()->Name);
        foreach ([self::CUSTOMER, self::SHOP] as $to) {
            $email = $this->findEmail($to);
            $this->assertStringNotContainsString('<script>alert', $email['Content']);
            $this->assertStringNotContainsString('<b>O', $email['Content']);
        }
    }

    public function testSignedInCustomerSeesOwnNameAndAddress(): void
    {
        $member = $this->createMemberWithPermission('SOMETHING');
        $member->update(['FirstName' => 'Sanne', 'Surname' => 'de Vries', 'Email' => self::CUSTOMER])->write();
        $this->logInAs($member);
        $this->get('withdraw');

        $this->assertSame('Sanne de Vries', $this->byId('StartForm_Name')->getAttribute('value'));
        $this->assertSame('', $this->byId('StartForm_OrderNumber')->getAttribute('value'));
    }

    public function testNoScriptOrStyleInThePage(): void
    {
        $bodies = [$this->get('withdraw')->getBody(), $this->fillIn()->getBody(), $this->confirm()->getBody()];
        foreach ($bodies as $body) {
            $this->assertDoesNotMatchRegularExpression('/<style|<script(?![^>]+src=)| style="/', $body);
            $this->assertStringContainsString('client/css/withdrawal.css', $body);
            $this->assertSame(1, substr_count($body, '<h1'));
        }

        Config::modify()->set(WithdrawalController::class, 'include_css', false);
        $this->assertStringNotContainsString('withdrawal.css', $this->get('withdraw')->getBody());
    }

    public function testUnknownPage(): void
    {
        $this->assertSame(404, $this->get('withdraw/something')->getStatusCode());
    }

    /**
     * @param array<string, string> $fields
     */
    private function fillIn(array $fields = []): HTTPResponse
    {
        return $this->submitForm('StartForm', 'action_doStart', $fields + [
            'Name' => 'Sanne de Vries',
            'OrderNumber' => '00132',
            'ContactEmail' => self::CUSTOMER,
        ]);
    }

    private function confirm(): HTTPResponse
    {
        return $this->submitForm('ConfirmForm', 'action_doConfirm');
    }

    private function text(HTTPResponse $response): string
    {
        return (string) preg_replace('/\s+/', ' ', strip_tags($response->getBody()));
    }
}
