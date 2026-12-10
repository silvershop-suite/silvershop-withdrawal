<?php

declare(strict_types=1);

namespace SilverShop\Withdrawal\Tests\Service;

use SilverShop\Model\Order;
use SilverShop\Withdrawal\Service\OrderFinder;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Security\Member;

class OrderFinderTest extends SapphireTest
{
    protected $usesDatabase = true;

    private function makeOrder(string $reference, string $email, string $status = 'Paid', int $memberId = 0): Order
    {
        $order = Order::create();
        $order->update([
            'Reference' => $reference,
            'Email' => $email,
            'Status' => $status,
            'Placed' => '2026-12-01',
            'MemberID' => $memberId,
        ]);
        $order->write();

        return $order;
    }

    public function testNumberAndEmailBelongTogether(): void
    {
        $order = $this->makeOrder('00132', 'Sanne@Example.com');
        $this->makeOrder('00133', 'other@example.com');
        $finder = OrderFinder::create();

        foreach (['00132', '132', '#132', ' 00132. ', 'order 132', 'Bestelling: 00132', 'nr.132'] as $typed) {
            $found = $finder->find($typed, ' sanne@example.com ');
            if ($typed === 'nr.132') {
                $this->assertNull($found, 'Not guessed at');
                continue;
            }
            $this->assertSame($order->ID, $found?->ID, $typed);
        }

        $this->assertNull($finder->find('00133', 'sanne@example.com'), 'Somebody else\'s number');
        $this->assertNull($finder->find('00132', 'other@example.com'));
        $this->assertNull($finder->find('00132', ''));
        $this->assertNull($finder->find('', 'sanne@example.com'));
        $this->assertNull($finder->find('#', 'sanne@example.com'));
        $this->assertNull($finder->find('2 mugs of order 132', 'sanne@example.com'), 'Two numbers: the shop reads it');
    }

    public function testNoPartsAndNoWildcards(): void
    {
        $this->makeOrder('00132', 'sanne@example.com');
        $finder = OrderFinder::create();

        foreach (['13', '1320', '%', '_____', "' OR 1=1 --"] as $typed) {
            $this->assertNull($finder->find($typed, 'sanne@example.com'), $typed);
        }
        $this->assertNull($finder->find('00132', '%'));
    }

    public function testOwnNumberingOfTheShop(): void
    {
        $order = $this->makeOrder('WEB-2026/0042', 'sanne@example.com');

        $this->assertSame($order->ID, OrderFinder::create()->find('WEB-2026/0042', 'sanne@example.com')?->ID);
        $this->assertSame($order->ID, OrderFinder::create()->find('order WEB-2026/0042', 'sanne@example.com')?->ID);
    }

    public function testOrderWithoutAnEmailAddressMatchesNothing(): void
    {
        $this->makeOrder('00132', '');
        $this->assertNull(OrderFinder::create()->find('00132', ''));
    }

    public function testCartIsNotAnOrder(): void
    {
        $this->makeOrder('00132', 'sanne@example.com', 'Cart');
        $this->assertNull(OrderFinder::create()->find('00132', 'sanne@example.com'));
        $this->assertNull(OrderFinder::create()->findByNumber('00132'));
    }

    public function testAddressOfTheAccountCountsToo(): void
    {
        $member = Member::create();
        $member->Email = 'account@example.com';
        $member->write();
        $order = $this->makeOrder('00132', '', 'Paid', (int) $member->ID);

        $this->assertSame($order->ID, OrderFinder::create()->find('132', 'account@example.com')?->ID);
    }
}
