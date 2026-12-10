<?php

declare(strict_types=1);

namespace SilverShop\Withdrawal\Tests\Stub;

use SilverShop\Model\OrderItem;
use SilverStripe\Core\Extension;
use SilverStripe\Dev\TestOnly;

/**
 * The fields that personalisation and product-status add to an order line, with the same names and types.
 *
 * @extends Extension<OrderItem>
 */
class OrderItemSuiteFieldsStub extends Extension implements TestOnly
{
    private static array $db = [
        'PersonalisationData' => 'Text',
        'StatusCode' => 'Varchar(50)',
    ];
}
