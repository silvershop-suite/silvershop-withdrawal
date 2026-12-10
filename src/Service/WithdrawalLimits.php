<?php

declare(strict_types=1);

namespace SilverShop\Withdrawal\Service;

use SilverStripe\Control\HTTPRequest;
use SilverStripe\Core\Cache\RateLimiter;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Injector\Injectable;

/**
 * Keeps the start page, which is open to everybody, from being used to flood the shop or somebody else's mailbox.
 *
 * Above the first limits a statement is still kept, only without an email, so a real customer isn't turned away. Only
 * far above that a visitor is refused. None of the limits looks at the order: they can't tell whether one exists.
 *
 * A visitor is an IP address. It is only kept as a hash in the cache, until the limit ends; never in the database.
 */
class WithdrawalLimits
{
    use Configurable;
    use Injectable;

    /** Confirmation emails per visitor per hour. 0 = no limit, for all four. */
    private static int $visitor_emails = 10;

    /** Statements per visitor per hour. Above this the page refuses, and says how to reach the shop. */
    private static int $visitor_statements = 50;

    /** Confirmation emails per address per day, whoever asks for them. */
    private static int $recipient_emails = 5;

    /** Emails to the shop per hour. The requests themselves are always in the CMS. */
    private static int $shop_emails = 30;

    public function allowStatement(HTTPRequest $request): bool
    {
        return $this->take([$this->limiter('visitor_statements', $this->visitor($request), 60)]);
    }

    public function allowCustomerEmail(HTTPRequest $request, string $recipient): bool
    {
        return $this->take([
            $this->limiter('visitor_emails', $this->visitor($request), 60),
            $this->limiter('recipient_emails', mb_strtolower(trim($recipient)), 60 * 24),
        ]);
    }

    public function allowShopEmail(): bool
    {
        return $this->take([$this->limiter('shop_emails', 'shop', 60)]);
    }

    /**
     * Whether the next email to the shop is refused, so the last one can say that more may follow in the CMS.
     */
    public function shopEmailsUsedUp(): bool
    {
        $limiter = $this->limiter('shop_emails', 'shop', 60);

        return $limiter instanceof RateLimiter && !$limiter->canAccess();
    }

    /**
     * Count one use on all limiters, or on none when one of them is used up.
     *
     * @param list<RateLimiter|null> $limiters
     */
    protected function take(array $limiters): bool
    {
        $limiters = array_filter($limiters);
        foreach ($limiters as $limiter) {
            if (!$limiter->canAccess()) {
                return false;
            }
        }
        foreach ($limiters as $limiter) {
            $limiter->hit();
        }

        return true;
    }

    protected function limiter(string $setting, string $who, int $minutes): ?RateLimiter
    {
        $max = (int) static::config()->get($setting);

        return $max > 0
            ? RateLimiter::create('silvershop-withdrawal-' . $setting . '-' . hash('sha256', $who), $max, $minutes)
            : null;
    }

    /**
     * The visitor's address. One IPv6 customer has a whole range of them, so only the first half counts there.
     */
    protected function visitor(HTTPRequest $request): string
    {
        $ip = (string) $request->getIP();
        $packed = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? inet_pton($ip) : false;
        // ::ffff:192.0.2.1 is an IPv4 address in disguise, and differs in its last half.
        if ($packed === false || str_starts_with($packed, str_repeat("\0", 10))) {
            return $ip;
        }

        return bin2hex(substr($packed, 0, 8));
    }
}
