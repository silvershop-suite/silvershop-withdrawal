<?php

declare(strict_types=1);

namespace SilverShop\Withdrawal\Tests\Stub;

use SilverShop\Model\Order;
use SilverStripe\Core\Extension;
use SilverStripe\Dev\TestOnly;

/**
 * The fields that other modules of the suite add to an order, with the same names and types: click-and-collect,
 * delivery-scheduling and vat-compliance.
 *
 * @extends Extension<Order>
 */
class OrderSuiteFieldsStub extends Extension implements TestOnly
{
    private static array $db = [
        'Collected' => 'Datetime',
        'OutForDelivery' => 'Datetime',
        'VATNumber' => 'Varchar(20)',
        'VATNumberStatus' => 'Varchar(12)',
    ];
}
