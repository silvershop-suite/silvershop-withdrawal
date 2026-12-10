<?php

declare(strict_types=1);

namespace SilverShop\Withdrawal\Admin;

use SilverShop\Withdrawal\Model\WithdrawalRequest;
use SilverStripe\Admin\ModelAdmin;
use SilverStripe\ORM\DataList;

/**
 * All withdrawals in one list, also those for which no order was found.
 */
class WithdrawalAdmin extends ModelAdmin
{
    private static array $managed_models = [
        WithdrawalRequest::class,
    ];

    private static string $url_segment = 'withdrawals';

    private static string $menu_title = 'Withdrawals';

    private static string $menu_icon_class = 'font-icon-back-in-time';

    /** Statements come from customers. */
    public $showImportForm = false;

    public function getList(): DataList
    {
        return parent::getList()->exclude('Status', WithdrawalRequest::STATUS_DRAFT);
    }
}
