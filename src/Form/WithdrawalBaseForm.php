<?php

declare(strict_types=1);

namespace SilverShop\Withdrawal\Form;

use SilverStripe\Control\HTTPResponse;
use SilverStripe\Control\RequestHandler;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\Forms\EmailField;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\Form;
use SilverStripe\Forms\FormAction;
use SilverStripe\Forms\TextareaField;
use SilverStripe\Forms\TextField;
use SilverStripe\Forms\Validation\RequiredFieldsValidator;

/**
 * What the forms of this module share: the same fields, each error at its own field, and no script needed.
 *
 * The template (`SilverShop/Withdrawal/Form/Includes/WithdrawalBaseForm.ss`) uses the class names of Silverstripe's own
 * forms and of Bootstrap, so the site's styling of forms applies.
 */
abstract class WithdrawalBaseForm extends Form
{
    /**
     * @param list<string> $required names of the fields that must be filled in
     * @param string $backLink where a refused form goes back to. Not every browser says where it came from.
     */
    public function __construct(
        RequestHandler $controller,
        string $name,
        FieldList $fields,
        FormAction $action,
        array $required,
        string $backLink
    ) {
        // A stable id. First, because Silverstripe uses it to find back what was typed and what was wrong.
        $this->setHTMLID($name);
        $action->addExtraClass('btn btn-primary');
        $validator = RequiredFieldsValidator::create($required);
        parent::__construct($controller, $name, $fields, FieldList::create($action), $validator);

        $this->addExtraClass('silvershop-withdrawal__form');
        $this->setValidationResponseCallback(function (ValidationResult $result) use ($backLink): HTTPResponse {
            $this->setSessionValidationResult($result);
            $this->setSessionData($this->getData());

            return $this->getController()->redirect($backLink);
        });
        $this->describeFields();
        // Some sites check a form with a script of their own and then only colour the field. Those that know this
        // attribute (as in silverstripe/userforms) also show the text.
        foreach ($required as $fieldName) {
            $field = $this->Fields()->dataFieldByName($fieldName);
            $field?->setAttribute('data-msg-required', $field->getCustomValidationMessage());
        }
    }

    /**
     * Fill in what is already known, unless the customer is correcting what they typed.
     *
     * @param array<string, mixed> $data
     */
    protected function prefill(array $data): void
    {
        $this->loadDataFrom(array_diff_key($data, (array) $this->getSessionData()));
    }

    protected function nameField(): TextField
    {
        return TextField::create('Name', _t(self::class . '.Name', 'Name'))
            ->setMaxLength(100)
            ->setAttribute('autocomplete', 'name')
            ->setCustomValidationMessage(_t(self::class . '.NameMissing', 'Fill in your name.'));
    }

    protected function emailField(string $description): EmailField
    {
        return EmailField::create('ContactEmail', _t(WithdrawalForm::class . '.ContactEmail', 'Email address'))
            ->setMaxLength(254)
            ->setAttribute('autocomplete', 'email')
            ->setDescription($description)
            ->setCustomValidationMessage(_t(self::class . '.EmailMissing', 'Fill in your email address.'));
    }

    protected function reasonField(): TextareaField
    {
        return TextareaField::create('Reason', _t(WithdrawalForm::class . '.Reason', 'Reason (not required)'))
            ->setMaxLength(1000)
            ->setRows(3);
    }

    /**
     * Tie the hint and the error of a field to the field itself, and start at the first error.
     */
    private function describeFields(): void
    {
        $first = true;
        foreach ($this->Fields()->dataFields() as $field) {
            $hasError = (string) $field->getMessage() !== '';
            $ids = array_keys(array_filter([
                $field->ID() . '_hint' => (string) $field->getDescription() !== '',
                $field->ID() . '_error' => $hasError,
            ]));
            if ($ids !== []) {
                $field->setAttribute('aria-describedby', implode(' ', $ids));
            }
            if ($hasError) {
                $field->setAttribute('aria-invalid', 'true')->setAttribute('autofocus', $first);
                $first = false;
            }
        }
    }
}
