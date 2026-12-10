<?php

declare(strict_types=1);

namespace SilverShop\Withdrawal\Email;

use SilverShop\Checkout\ShopEmailSender;
use SilverShop\Extension\ShopConfigExtension;
use SilverStripe\Control\Email\Email;

/**
 * The sender of this module's emails: core's `email_from` when the shop has set it, like core's own order emails, and
 * otherwise what core's {@link ShopEmailSender} finds.
 */
final class ShopEmailAddresses
{
    use ShopEmailSender;

    public static function setSender(Email $email): void
    {
        $from = ShopConfigExtension::config()->get('email_from');
        $addresses = new self();
        $from ? $email->setFrom($from) : $email->setFrom($addresses->senderEmail(), $addresses->senderName());
    }
}
