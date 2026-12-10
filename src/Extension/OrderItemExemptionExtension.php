<?php

declare(strict_types=1);

namespace SilverShop\Withdrawal\Extension;

use SilverShop\Model\OrderItem;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Extension;

/**
 * Excludes lines because of what other modules know about them, through the same `updateWithdrawable` hook that a site
 * or module can use. Without those modules this does nothing.
 *
 * The law only excludes goods made to the customer's own specifications or clearly personalised (Consumer Rights
 * Directive, Article 16(c)). A text the customer typed, such as an engraved name, is that. Choosing from a list that
 * the shop made, or a product that is only produced after the order, isn't by itself. So those two are off, and a shop
 * that is sure turns them on.
 *
 * @extends Extension<OrderItem>
 */
class OrderItemExemptionExtension extends Extension
{
    use Configurable;

    /** silvershop-suite/personalisation: the customer typed a text of their own. */
    private static bool $personalised_text = true;

    /** silvershop-suite/personalisation: the customer only chose from the shop's options, such as a font. */
    private static bool $personalised_choice = false;

    /** silvershop-suite/product-status: the product is marked "made to order". */
    private static bool $made_to_order = false;

    public function updateWithdrawable(bool &$withdrawable, string &$reason): void
    {
        if (!$withdrawable) {
            return;
        }

        $personalised = $this->personalisedTypes();
        $isPersonalised = (in_array('Text', $personalised, true) && static::config()->get('personalised_text'))
            || ($personalised !== [] && static::config()->get('personalised_choice'));
        if ($isPersonalised) {
            $withdrawable = false;
            $reason = OrderItemWithdrawalExtension::REASON_PERSONALISED;
        } elseif (static::config()->get('made_to_order') && $this->isMadeToOrder()) {
            $withdrawable = false;
            $reason = OrderItemWithdrawalExtension::REASON_MADE_TO_ORDER;
        }
    }

    /**
     * The types of what the customer filled in ("Text", "Select"), from the line's own copy.
     *
     * @return list<string>
     */
    protected function personalisedTypes(): array
    {
        $item = $this->getOwner();
        $entries = $item->hasField('PersonalisationData')
            ? json_decode((string) $item->getField('PersonalisationData'), true)
            : null;
        $types = [];
        foreach (is_array($entries) ? $entries : [] as $entry) {
            if (is_array($entry) && trim((string) ($entry['value'] ?? '')) !== '') {
                $types[] = (string) ($entry['type'] ?? 'Text');
            }
        }

        return $types;
    }

    protected function isMadeToOrder(): bool
    {
        $item = $this->getOwner();
        if ($item->hasField('StatusCode') && $item->getField('StatusCode') === 'made-to-order') {
            return true;
        }
        // While the order is being placed, the line may not have its own copy of the status yet.
        $buyable = $item->hasMethod('WithdrawalBuyable') ? $item->WithdrawalBuyable() : null;
        $badge = $buyable?->hasMethod('getProductStatusBadge') ? $buyable->getProductStatusBadge() : null;

        return $badge !== null && (string) $badge->Code === 'made-to-order';
    }
}
