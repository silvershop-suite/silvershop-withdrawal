<?php

declare(strict_types=1);

namespace SilverShop\Withdrawal\Extension;

use SilverStripe\Core\Extension;
use SilverStripe\Forms\CheckboxField;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\TextField;
use SilverStripe\ORM\DataObject;

/**
 * A tick "no right of withdrawal" and the reason, on a product ({@link \SilverShop\Page\Product}) and a variation
 * ({@link \SilverShop\Model\Variation\Variation}), for what the law excludes (Consumer Rights Directive, Article 16).
 *
 * It is read when an order is placed and kept on the line ({@link OrderItemWithdrawalExtension}), so a later change of
 * the product never changes the rights of somebody who already ordered.
 *
 * @property bool    $WithdrawalExempt
 * @property ?string $WithdrawalExemptReason
 * @extends Extension<DataObject>
 */
class BuyableWithdrawalExtension extends Extension
{
    private static array $db = [
        'WithdrawalExempt' => 'Boolean',
        'WithdrawalExemptReason' => 'Varchar',
    ];

    public function updateCMSFields(FieldList $fields): void
    {
        $exempt = CheckboxField::create(
            'WithdrawalExempt',
            _t(self::class . '.WithdrawalExempt', 'No right of withdrawal')
        )->setDescription(_t(
            self::class . '.WithdrawalExemptDesc',
            'Only for what the law excludes, such as goods made to the customer\'s own wishes or goods that go off '
            . 'quickly. Counts for new orders, and for all variations of a product. Not sure? Ask a lawyer.'
        ));

        $reason = TextField::create(
            'WithdrawalExemptReason',
            _t(self::class . '.WithdrawalExemptReason', 'Why not (the customer sees this)')
        );

        // Products are Pages (tabbed CMS); variations use a flat field list.
        if ($fields->fieldByName('Root.Pricing')) {
            $fields->addFieldsToTab('Root.Pricing', [$exempt, $reason]);
        } else {
            $fields->push($exempt);
            $fields->push($reason);
        }
    }
}
