<?php

declare(strict_types=1);

namespace SilverShop\Withdrawal\Service;

use SilverShop\Model\Order;
use SilverShop\Withdrawal\Email\WithdrawalConfirmationEmail;
use SilverShop\Withdrawal\Email\WithdrawalShopEmail;
use SilverShop\Withdrawal\Model\WithdrawalRequest;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\ORM\FieldType\DBDatetime;

/**
 * Receives a confirmed statement: keeps it, then tells the customer and the shop. Keeping it comes first, so no problem
 * with an email can lose it.
 */
class WithdrawalService
{
    use Injectable;

    /**
     * A statement from the order's own page. The visitor has already shown that the order is theirs.
     *
     * @param array{Name: string, ContactEmail: string, ReasonCode?: string, Reason?: string} $statement
     */
    public function receiveForOrder(Order $order, array $statement): WithdrawalRequest
    {
        $request = WithdrawalRequest::create();
        $request->update($statement);
        $request->Source = WithdrawalRequest::SOURCE_ORDER;
        $request->OrderNumber = (string) $order->Reference;
        $request->OrderID = (int) $order->ID;
        $request->confirm();

        $this->tellCustomer($request);
        $this->tellShop($request);
        $order->cancelForWithdrawal();

        return $request;
    }

    /**
     * A statement from the start page, where anybody can type anything. It never changes an order, and what the visitor
     * gets back is the same whether an order belongs to it or not: the same page and the same email, with only what the
     * visitor typed.
     *
     * @param array{Name: string, OrderNumber: string, ContactEmail: string, Reason?: string, Suspect?: bool} $statement
     */
    public function receiveFromStartPage(array $statement, HTTPRequest $httpRequest): WithdrawalRequest
    {
        $order = OrderFinder::create()->find($statement['OrderNumber'], $statement['ContactEmail']);

        $request = WithdrawalRequest::create();
        $request->update($statement);
        $request->Source = WithdrawalRequest::SOURCE_START;
        $request->OrderID = $order instanceof Order ? (int) $order->ID : 0;
        $request->confirm();

        $limits = WithdrawalLimits::create();
        if (!$request->Suspect && $limits->allowCustomerEmail($httpRequest, (string) $request->ContactEmail)) {
            $this->tellCustomer($request);
        }
        if ($limits->allowShopEmail()) {
            $this->tellShop($request, $limits->shopEmailsUsedUp());
        }

        return $request;
    }

    protected function tellCustomer(WithdrawalRequest $request): void
    {
        if (WithdrawalConfirmationEmail::send_for($request)) {
            $request->markAcknowledged();
        }
    }

    protected function tellShop(WithdrawalRequest $request, bool $isLastForNow = false): void
    {
        if (WithdrawalShopEmail::send_for($request, $isLastForNow)) {
            $request->ShopNotifiedAt = DBDatetime::now()->getValue();
            $request->write();
        }
    }
}
