<?php

declare(strict_types=1);

namespace SilverShop\Withdrawal\View;

use SilverStripe\Control\Controller;
use SilverStripe\Control\Director;
use SilverStripe\SiteConfig\SiteConfig;
use SilverStripe\View\TemplateGlobalProvider;

/**
 * On every page and in every email template: `$WithdrawalStartLink` (the page for everybody) and `$WithdrawalLabel`.
 */
class WithdrawalTemplateProvider implements TemplateGlobalProvider
{
    public static function get_template_global_variables()
    {
        return [
            'WithdrawalStartLink' => 'startLink',
            'WithdrawalLabel' => 'label',
        ];
    }

    /** From the root of the site, so it works without a base tag. */
    public static function startLink(): string
    {
        return Controller::join_links(Director::baseURL(), 'withdraw');
    }

    /** The text of the link and the button, the same everywhere so a customer recognises it. */
    public static function label(): string
    {
        return _t('SilverShop\Withdrawal\Includes\WithdrawalButton.Label', 'Withdraw from my purchase');
    }

    /** The shop's public email address (silvershop-suite/store-profile), or empty when it isn't known. */
    public static function contactEmail(): string
    {
        $config = SiteConfig::current_site_config();

        return $config->hasField('ContactEmail') ? trim((string) $config->getField('ContactEmail')) : '';
    }
}
