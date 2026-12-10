<?php

declare(strict_types=1);

namespace SilverShop\Withdrawal\Tests\Stub;

use SilverStripe\Core\Extension;
use SilverStripe\Dev\TestOnly;
use SilverStripe\SiteConfig\SiteConfig;

/**
 * The contact address that silvershop-suite/store-profile adds to the site settings.
 *
 * @extends Extension<SiteConfig>
 */
class ShopContactStub extends Extension implements TestOnly
{
    private static array $db = [
        'ContactEmail' => 'Varchar(255)',
    ];
}
