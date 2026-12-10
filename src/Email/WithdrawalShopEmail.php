<?php

declare(strict_types=1);

namespace SilverShop\Withdrawal\Email;

use Psr\Log\LoggerInterface;
use SilverShop\Withdrawal\Model\WithdrawalRequest;
use SilverShop\Withdrawal\View\WithdrawalTemplateProvider;
use SilverStripe\Control\Director;
use SilverStripe\Control\Email\Email;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\i18n\i18n;

/**
 * Tells the shop that a customer withdrew, also when no order was found. Replying goes to the customer.
 */
class WithdrawalShopEmail
{
    use Configurable;

    /** Stable notification key, same convention as the notification log. */
    public const NOTIFICATION_KEY = 'withdrawal.shop';

    private static string $html_template = 'SilverShop/Withdrawal/Email/WithdrawalShopEmail';

    /** False = the shop only looks in the CMS. */
    private static bool $enabled = true;

    /**
     * Where the email goes. Empty = the shop's contact address (silvershop-suite/store-profile), and without that
     * Silverstripe's `admin_email`.
     */
    private static string $to_email = '';

    /** The language of the email, such as 'nl_NL'. Empty = the language the customer used. */
    private static string $locale = '';

    public static function create_for(WithdrawalRequest $request, bool $isLastForNow = false): Email
    {
        $order = $request->LinkedOrder();
        $template = (string) self::config()->get('html_template');
        $email = Email::create()
            ->setHTMLTemplate($template)
            ->setPlainTemplate($template . 'Plain')
            ->setTo(self::recipient())
            ->setReplyTo((string) $request->getField('ContactEmail'))
            ->setSubject($order
                ? _t(
                    self::class . '.Subject',
                    'Withdrawal for order {OrderNo}',
                    ['OrderNo' => (string) $order->Reference]
                )
                : _t(self::class . '.SubjectNoOrder', 'Withdrawal, order not found'));
        ShopEmailAddresses::setSender($email);

        $email->setData([
            'Order' => $order,
            'WithdrawalRequest' => $request,
            'Statement' => WithdrawalConfirmationEmail::statement($request),
            'CMSLink' => Director::absoluteURL($request->CMSEditLink()),
            'IsFromStartPage' => $request->getField('Source') === WithdrawalRequest::SOURCE_START,
            'IsLastForNow' => $isLastForNow,
            'BaseURL' => Director::absoluteBaseURL(),
        ]);

        $headers = $email->getHeaders();
        $headers->addTextHeader('X-SilverShop-Order-ID', (string) (int) $request->getField('OrderID'));
        $headers->addTextHeader('X-SilverShop-Notification-Key', self::NOTIFICATION_KEY);

        return $email;
    }

    /** False when it wasn't sent: turned off, or a problem (logged). The request is in the CMS either way. */
    public static function send_for(WithdrawalRequest $request, bool $isLastForNow = false): bool
    {
        if (!self::config()->get('enabled')) {
            return false;
        }

        try {
            i18n::with_locale(
                (string) self::config()->get('locale') ?: i18n::get_locale(),
                static fn () => self::create_for($request, $isLastForNow)->send()
            );
        } catch (\Throwable $throwable) {
            Injector::inst()->get(LoggerInterface::class)->error(
                'WithdrawalShopEmail: failed to send for request ' . (int) $request->ID
                . ': ' . $throwable->getMessage()
            );
            return false;
        }

        return true;
    }

    /**
     * @return string|array<string, string>
     */
    private static function recipient(): string|array
    {
        return (string) self::config()->get('to_email')
            ?: WithdrawalTemplateProvider::contactEmail()
            ?: Email::config()->get('admin_email');
    }
}
