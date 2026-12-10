<?php

declare(strict_types=1);

namespace SilverShop\Withdrawal\Form;

use SilverStripe\Control\RequestHandler;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\FormAction;
use SilverStripe\Forms\HiddenField;

/**
 * The second step of the start page: one button, that confirms the withdrawal.
 */
class WithdrawalConfirmForm extends WithdrawalBaseForm
{
    /**
     * @param string $key belongs to the details that are shown, so nobody confirms something else in a second tab
     */
    public function __construct(RequestHandler $controller, string $name = 'ConfirmForm', string $key = '')
    {
        parent::__construct(
            $controller,
            $name,
            FieldList::create(HiddenField::create('Key')->setValue($key)),
            FormAction::create('doConfirm', _t(WithdrawalForm::class . '.Confirm', 'Confirm withdrawal')),
            [],
            $controller->Link('confirm')
        );
    }
}
