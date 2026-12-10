<?php

declare(strict_types=1);

namespace SilverShop\Withdrawal\Email;

use Psr\Log\LoggerInterface;
use SilverShop\Withdrawal\Model\WithdrawalRequest;
use SilverStripe\Control\Director;
use SilverStripe\Control\Email\Email;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Model\ArrayData;

/**
 * The confirmation to the customer, at once: what was stated, by whom, about which order, and when.
 *
 * It uses core's shared email header and footer (core 6.2), so it looks like the other emails of the shop.
 *
 * A statement from the start page can have any address in it. So that email only has what the visitor typed, nothing of
 * the order, and links in it don't work: nobody can use the shop to send advertising to somebody else.
 *
 * Two headers let an optional silvershop-suite/notification-log keep a record of the email:
 *   X-SilverShop-Order-ID: {OrderID}
 *   X-SilverShop-Notification-Key: withdrawal.confirmation
 */
class WithdrawalConfirmationEmail
{
    use Configurable;

    /** Stable notification key, same convention as the notification log. */
    public const NOTIFICATION_KEY = 'withdrawal.confirmation';

    private static string $html_template = 'SilverShop/Withdrawal/Email/WithdrawalConfirmationEmail';

    public static function create_for(WithdrawalRequest $request): Email
    {
        $isFromOrder = $request->getField('Source') !== WithdrawalRequest::SOURCE_START;
        $order = $isFromOrder ? $request->LinkedOrder() : null;

        $to = (string) $request->getField('ContactEmail');
        if ($to === '' && $order) {
            $to = (string) $order->getLatestEmail();
        }

        $template = (string) self::config()->get('html_template');
        $email = Email::create()
            ->setHTMLTemplate($template)
            ->setPlainTemplate($template . 'Plain')
            ->setTo($to)
            ->setSubject($order
                ? _t(
                    self::class . '.Subject',
                    'We have received your withdrawal for order {OrderNo}',
                    ['OrderNo' => (string) $order->Reference]
                )
                : _t(self::class . '.SubjectStart', 'We have received your withdrawal'));
        ShopEmailAddresses::setSender($email);

        $email->setData([
            'Order' => $order,
            'WithdrawalRequest' => $request,
            'Statement' => self::statement($request),
            'WithdrawableItems' => $order?->WithdrawableItems(),
            'BaseURL' => Director::absoluteBaseURL(),
        ]);

        $headers = $email->getHeaders();
        $headers->addTextHeader('X-SilverShop-Order-ID', (string) (int) $request->getField('OrderID'));
        $headers->addTextHeader('X-SilverShop-Notification-Key', self::NOTIFICATION_KEY);

        return $email;
    }

    /**
     * Send the email. False when that failed, for whatever reason: the withdrawal itself is already kept, so a problem
     * with the email is only logged.
     */
    public static function send_for(WithdrawalRequest $request): bool
    {
        try {
            self::create_for($request)->send();
        } catch (\Throwable $throwable) {
            Injector::inst()->get(LoggerInterface::class)->error(
                'WithdrawalConfirmationEmail: failed to send for request ' . (int) $request->ID
                . ': ' . $throwable->getMessage()
            );
            return false;
        }

        return true;
    }

    /**
     * A link in plain text becomes clickable in most mail programs. A space after a full stop and after "http:"
     * prevents that, and every word stays readable ("J.de Vries" becomes "J. de Vries").
     */
    public static function without_links(string $text): string
    {
        $text = str_replace('://', ': //', $text);

        return preg_replace('/\.(?=\pL{2})/u', '. ', $text) ?? '';
    }

    /** What the customer stated, safe to put in an email. */
    public static function statement(WithdrawalRequest $request): ArrayData
    {
        $clean = static fn (string $text): string => $request->getField('Source') === WithdrawalRequest::SOURCE_START
            ? self::without_links($text)
            : $text;

        return ArrayData::create([
            'Name' => $clean((string) $request->getField('Name')),
            'OrderNumber' => $clean((string) $request->getField('OrderNumber')),
            'Reason' => $clean($request->getReasonText()),
        ]);
    }
}
