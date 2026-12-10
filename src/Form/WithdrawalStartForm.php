<?php

declare(strict_types=1);

namespace SilverShop\Withdrawal\Form;

use SilverStripe\Control\RequestHandler;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\FormAction;
use SilverStripe\Forms\TextField;

/**
 * The first step of the start page: who, which order, where the confirmation goes. Nothing is sent yet.
 *
 * The order number is free text, because not everybody has it at hand. The shop can also find an order by its
 * description.
 */
class WithdrawalStartForm extends WithdrawalBaseForm
{
    /**
     * The hidden spam field. Not a name that browsers fill in by themselves ("website", "phone"), because a real
     * customer would then look like spam.
     */
    public const SPAM_FIELD = 'WithdrawalExtra';

    /**
     * @param array<string, mixed> $known what to fill in already
     */
    public function __construct(RequestHandler $controller, string $name = 'StartForm', array $known = [])
    {
        $fields = FieldList::create(
            $this->nameField(),
            TextField::create('OrderNumber', _t(self::class . '.OrderNumber', 'Order number'))
                ->setMaxLength(200)
                ->setAttribute('autocomplete', 'off')
                ->setDescription(_t(
                    self::class . '.OrderNumberDesc',
                    'It is in the email about the order. Can\'t find it? Then describe the order: the date and the '
                    . 'product.'
                ))
                ->setCustomValidationMessage(_t(
                    self::class . '.OrderNumberMissing',
                    'Fill in the order number, or describe the order.'
                )),
            $this->emailField(_t(
                self::class . '.EmailDesc',
                'Preferably the address used for the order. The confirmation goes there too.'
            )),
            $this->reasonField(),
            TextField::create(self::SPAM_FIELD, _t(self::class . '.Spam', 'Leave this empty'))
                ->setAttribute('autocomplete', 'off')
                ->setAttribute('tabindex', '-1')
        );

        parent::__construct(
            $controller,
            $name,
            $fields,
            FormAction::create('doStart', _t(self::class . '.Continue', 'Continue')),
            ['Name', 'OrderNumber', 'ContactEmail'],
            $controller->Link()
        );
        $this->prefill($known);
    }

    /** For the template, which hides it. */
    public function SpamField(): ?TextField
    {
        $field = $this->Fields()->dataFieldByName(self::SPAM_FIELD);

        return $field instanceof TextField ? $field : null;
    }
}
