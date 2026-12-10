<?php

declare(strict_types=1);

namespace SilverShop\Withdrawal\Form;

use SilverShop\Model\Order;
use SilverStripe\Control\RequestHandler;
use SilverStripe\Forms\DropdownField;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\FormAction;
use SilverStripe\Forms\HiddenField;

/**
 * The form on the order's own page. The order is known, so name and email address are filled in and can be changed. Its
 * only button confirms the withdrawal. A reason is asked, never required.
 *
 * The order and its token travel along as hidden fields; the controller checks them again.
 */
class WithdrawalForm extends WithdrawalBaseForm
{
    public function __construct(RequestHandler $controller, string $name = 'WithdrawalForm', ?Order $order = null)
    {
        $fields = FieldList::create(
            HiddenField::create('OrderID'),
            HiddenField::create('Token'),
            $this->nameField(),
            $this->emailField(_t(self::class . '.ContactEmailDesc', 'The confirmation goes to this address.')),
            DropdownField::create('ReasonCode', _t(self::class . '.ReasonCode', 'Reason (not required)'))
                ->setSource($this->reasonOptions())
                ->setEmptyString(_t(self::class . '.ReasonEmpty', 'Prefer not to say')),
            $this->reasonField()->setTitle(_t(self::class . '.ReasonMore', 'Anything to add? (not required)'))
        );

        parent::__construct(
            $controller,
            $name,
            $fields,
            FormAction::create('doWithdrawal', _t(self::class . '.Confirm', 'Confirm withdrawal')),
            ['Name', 'ContactEmail'],
            $order instanceof Order ? $order->WithdrawalLink() : $controller->Link()
        );

        if ($order instanceof Order) {
            $this->prefill([
                'OrderID' => (int) $order->ID,
                'Token' => $order->hasField('GuestToken') ? (string) $order->getField('GuestToken') : '',
                'Name' => $order->getName(),
                'ContactEmail' => $order->getLatestEmail(),
            ]);
        }
    }

    /**
     * The reasons to choose from. Only for information.
     *
     * @return array<string, string>
     */
    public static function reason_options(): array
    {
        return [
            'changed-mind' => _t(self::class . '.ReasonChangedMind', 'Changed my mind'),
            'not-as-described' => _t(self::class . '.ReasonNotAsDescribed', 'Not as described'),
            'ordered-by-mistake' => _t(self::class . '.ReasonMistake', 'Ordered by mistake'),
            'found-better' => _t(self::class . '.ReasonFoundBetter', 'Found a better option'),
            'other' => _t(self::class . '.ReasonOther', 'Other'),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function reasonOptions(): array
    {
        return self::reason_options();
    }
}
