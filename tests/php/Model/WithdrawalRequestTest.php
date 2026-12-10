<?php

declare(strict_types=1);

namespace SilverShop\Withdrawal\Tests\Model;

use SilverShop\Admin\OrdersAdmin;
use SilverShop\Model\Order;
use SilverShop\Withdrawal\Admin\WithdrawalAdmin;
use SilverShop\Withdrawal\Model\WithdrawalRequest;
use SilverStripe\Core\Validation\ValidationException;
use SilverStripe\Dev\FunctionalTest;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\Form;
use SilverStripe\i18n\i18n;
use SilverStripe\ORM\FieldType\DBDatetime;

/**
 * The request in the CMS: who may see it, what the shop can change, and the list.
 */
class WithdrawalRequestTest extends FunctionalTest
{
    protected $usesDatabase = true;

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

    public function testOnlyForTheShop(): void
    {
        $request = $this->makeRequest();
        $this->logOut();
        $this->assertFalse($request->canView());
        $this->assertFalse($request->canEdit());

        $this->logInWithPermission('SOMETHING_ELSE');
        $this->assertFalse($request->canView());

        foreach ([WithdrawalAdmin::class, OrdersAdmin::class] as $section) {
            $this->logInWithPermission('CMS_ACCESS_' . $section);
            $this->assertTrue($request->canView());
            $this->assertTrue($request->canEdit());
            $this->assertFalse($request->canCreate());
        }
    }

    public function testDeleteOnlyAfterRejecting(): void
    {
        $this->logInWithPermission('ADMIN');
        $request = $this->makeRequest();
        foreach (WithdrawalRequest::OPERATIVE_STATUSES as $status) {
            $request->Status = $status;
            $this->assertTrue($request->IsOperative());
            $this->assertFalse($request->canDelete(), $status);
        }
        $request->Status = WithdrawalRequest::STATUS_REJECTED;
        $this->assertFalse($request->IsOperative());
        $this->assertTrue($request->canDelete());
    }

    public function testTheStatementItselfIsReadOnly(): void
    {
        $this->logInWithPermission('ADMIN');
        $request = $this->makeRequest();
        $editable = array_keys(array_filter(
            $request->getCMSFields()->saveableFields(),
            static fn ($field): bool => !$field->isReadonly()
        ));
        sort($editable);

        $this->assertSame(['LinkOrderNumber', 'ShopNote', 'Status'], $editable);
    }

    public function testLinkAnOrderByHand(): void
    {
        $order = Order::create();
        $order->update(['Reference' => '00132', 'Status' => 'Sent', 'Placed' => '2026-11-02']);
        $order->DeliveredAt = '2026-11-20 12:00:00'; // last day: Friday 4 December
        $order->write();

        DBDatetime::set_mock_now('2026-12-04 22:00:00');
        $request = $this->makeRequest();
        $this->assertSame('Unknown', $request->getPeriodSummary());

        DBDatetime::set_mock_now('2026-12-10 12:00:00');
        $this->save($request, ['LinkOrderNumber' => '132']);

        $request = WithdrawalRequest::get()->byID($request->ID);
        $this->assertSame((int) $order->ID, (int) $request->OrderID);
        $this->assertSame('Yes', $request->getPeriodSummary(), 'Judged at the moment of the statement, not now');
        $this->assertSame('2026-12-04 23:59:59', $request->DeadlineAt);
        $this->assertSame('two mugs', $request->OrderNumber, 'What the customer typed stays');
        $this->assertNull($request->getCMSFields()->dataFieldByName('LinkOrderNumber'));

        $this->logInWithPermission('ADMIN');
        $this->assertStringContainsString('>00132</a>', $this->get($request->CMSEditLink())->getBody());
    }

    public function testLinkToAnOrderThatDoesNotExist(): void
    {
        $this->expectException(ValidationException::class);
        $this->save($this->makeRequest(), ['LinkOrderNumber' => '404']);
    }

    public function testSavingWithoutANumberChangesNothing(): void
    {
        $request = $this->makeRequest();
        $this->save($request, ['LinkOrderNumber' => '', 'ShopNote' => 'Called her']);

        $this->assertSame('Called her', WithdrawalRequest::get()->byID($request->ID)->ShopNote);
    }

    public function testList(): void
    {
        $this->makeRequest();
        $draft = WithdrawalRequest::create();
        $draft->Name = 'Never confirmed';
        $draft->write();
        $this->logInWithPermission('ADMIN');

        $response = $this->get('admin/withdrawals');
        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('Check by hand: two mugs', $response->getBody());
        $this->assertStringContainsString('New, no copy emailed', $response->getBody());
        $this->assertMatchesRegularExpression('/Dec 10, 2026|10 Dec 2026/', $response->getBody());
        $this->assertStringNotContainsString('Never confirmed', $response->getBody());

        $response = $this->get($this->makeRequest()->CMSEditLink());
        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('Link to order number', $response->getBody());
    }

    /**
     * A row of version 1 has no name, number or source.
     */
    public function testRowOfVersionOne(): void
    {
        $order = Order::create();
        $order->update(['Reference' => '00132', 'Status' => 'Paid', 'Placed' => '2026-11-02']);
        $order->write();
        $request = WithdrawalRequest::create();
        $request->update([
            'OrderID' => $order->ID,
            'Status' => 'Acknowledged',
            'ContactEmail' => 'a@example.com',
            'ReasonCode' => 'changed-mind',
        ]);
        $request->write();
        $request = WithdrawalRequest::get()->byID($request->ID);

        $this->assertSame(WithdrawalRequest::SOURCE_ORDER, $request->Source);
        $this->assertSame('00132', $request->getOrderSummary());
        $this->assertSame('Changed my mind', $request->getReasonText());
        $this->assertTrue($order->HasConfirmedWithdrawal());
        $this->assertInstanceOf(FieldList::class, $request->getCMSFields());
    }

    private function makeRequest(): WithdrawalRequest
    {
        $request = WithdrawalRequest::create();
        $request->update([
            'Source' => WithdrawalRequest::SOURCE_START,
            'Name' => 'Sanne',
            'OrderNumber' => 'two mugs',
            'ContactEmail' => 'sanne@example.com',
        ]);
        $request->confirm();

        return $request;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function save(WithdrawalRequest $request, array $data): void
    {
        $form = Form::create(null, 'EditForm', $request->getCMSFields(), FieldList::create());
        $form->loadDataFrom($request);
        $form->loadDataFrom($data);
        $form->saveInto($request);
        $request->write();
    }
}
