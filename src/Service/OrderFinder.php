<?php

declare(strict_types=1);

namespace SilverShop\Withdrawal\Service;

use SilverShop\Model\Order;
use SilverStripe\Core\Injector\Injectable;

/**
 * Finds the placed order that belongs to what a customer typed on the start page. Only an order number and an email
 * address that belong together give an order: a number alone is easy to guess.
 */
class OrderFinder
{
    use Injectable;

    public function find(string $number, string $email): ?Order
    {
        $email = $this->normaliseEmail($email);
        $references = $this->references($number);
        if ($email === '' || $references === []) {
            return null;
        }

        $found = null;
        foreach ($this->placedOrders($references) as $order) {
            if ($this->belongsTo($order, $email)) {
                $found ??= $order;
            }
        }

        return $found;
    }

    /**
     * The placed order with this number, for the shop itself (in the CMS), so without an email address.
     */
    public function findByNumber(string $number): ?Order
    {
        $references = $this->references($number);
        if ($references === []) {
            return null;
        }
        $orders = $this->placedOrders($references);

        return count($orders) === 1 ? $orders[0] : null;
    }

    /**
     * The order numbers that the text can mean. "#00132", "order 132" and "132" all give order 00132. A text with more
     * than one number in it ("2 mugs of order 132") isn't guessed at: the shop reads it.
     *
     * @return list<string>
     */
    public function references(string $number): array
    {
        $number = trim($number, " \t\n\r\0\x0B#.,:;");
        if ($number === '') {
            return [];
        }

        $references = [$number];
        $withDigit = preg_grep('/\d/', preg_split('/[\s#:]+/u', $number) ?: []) ?: [];
        if (count($withDigit) === 1) {
            $references[] = trim((string) reset($withDigit), '.,;()');
        }
        foreach ($references as $reference) {
            if (ctype_digit($reference)) {
                $digits = ltrim($reference, '0') ?: '0';
                $references[] = $digits;
                $references[] = str_pad($digits, (int) Order::config()->get('reference_id_padding'), '0', STR_PAD_LEFT);
            }
        }

        return array_values(array_unique($references));
    }

    /**
     * @param list<string> $references
     * @return list<Order>
     */
    protected function placedOrders(array $references): array
    {
        $orders = Order::get()
            ->filter(['Reference' => $references, 'Status' => Order::config()->get('placed_status')])
            ->sort('ID', 'DESC')
            ->limit(10)
            ->toArray();

        return array_values($orders);
    }

    /**
     * The address on the order, or the one the customer's account has now.
     */
    protected function belongsTo(Order $order, string $email): bool
    {
        $known = [(string) $order->getField('Email'), (string) $order->getLatestEmail()];
        $matches = array_filter(
            $known,
            fn (string $address): bool => $address !== '' && hash_equals($this->normaliseEmail($address), $email)
        );

        return $matches !== [];
    }

    protected function normaliseEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }
}
