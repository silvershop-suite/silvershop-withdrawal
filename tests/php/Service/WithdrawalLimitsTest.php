<?php

declare(strict_types=1);

namespace SilverShop\Withdrawal\Tests\Service;

use Psr\SimpleCache\CacheInterface;
use SilverShop\Withdrawal\Service\WithdrawalLimits;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Core\Config\Config;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Dev\SapphireTest;

class WithdrawalLimitsTest extends SapphireTest
{
    protected function setUp(): void
    {
        parent::setUp();
        Injector::inst()->get(CacheInterface::class . '.RateLimiter')->clear();
        Config::modify()->set(WithdrawalLimits::class, 'visitor_statements', 1);
    }

    private function allowed(string $ip): bool
    {
        $request = new HTTPRequest('POST', 'withdraw');
        $request->setIP($ip);

        return WithdrawalLimits::create()->allowStatement($request);
    }

    public function testPerAddress(): void
    {
        $this->assertTrue($this->allowed('192.0.2.1'));
        $this->assertFalse($this->allowed('192.0.2.1'));
        $this->assertTrue($this->allowed('192.0.2.2'));
        $this->assertTrue($this->allowed('::ffff:192.0.2.3'));
        $this->assertTrue($this->allowed('::ffff:192.0.2.4'));
    }

    public function testOneConnectionHasManyIpv6Addresses(): void
    {
        $this->assertTrue($this->allowed('2001:db8:1:1::1'));
        $this->assertFalse($this->allowed('2001:db8:1:1:abcd::2'));
        $this->assertTrue($this->allowed('2001:db8:1:2::1'));
    }

    public function testZeroIsNoLimit(): void
    {
        Config::modify()->set(WithdrawalLimits::class, 'visitor_statements', 0);
        $this->assertTrue($this->allowed('192.0.2.1'));
        $this->assertTrue($this->allowed('192.0.2.1'));
        Config::modify()->set(WithdrawalLimits::class, 'shop_emails', 0);
        $this->assertTrue(WithdrawalLimits::create()->allowShopEmail());
        $this->assertFalse(WithdrawalLimits::create()->shopEmailsUsedUp());
    }
}
