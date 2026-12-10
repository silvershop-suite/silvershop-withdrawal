<?php

declare(strict_types=1);

namespace SilverShop\Withdrawal\Extension;

use SilverShop\Model\OrderItem;
use SilverShop\Model\Variation\Variation;
use SilverStripe\Core\Extension;
use SilverStripe\ORM\DataObject;

/**
 * The per-line withdrawal-exemption contract on an {@link OrderItem} (CRD Art. 16).
 *
 * Exemption is FROZEN onto the line at placement ({@link onPlacement()}) — from the buyable's manual
 * {@link BuyableWithdrawalExtension WithdrawalExempt} flag plus the `updateWithdrawable` veto hook — and
 * never re-derived afterwards from a product whose flag may since have changed. This mirrors how
 * personalisation freezes its data and product-status snapshots its signal, and is what makes the
 * exemption defensible.
 *
 * A site or another module excludes a line through the hook; {@link OrderItemExemptionExtension} does it for engraving
 * and made to order:
 *
 *   public function updateWithdrawable(bool &$withdrawable, string &$reason): void
 *   {
 *       if ($this->getOwner()->IsPerishable) {
 *           $withdrawable = false;
 *           $reason = 'Goes off quickly';       // shown to the customer, or one of the REASON_ codes
 *       }
 *   }
 *
 * @property bool    $WithdrawalExempt
 * @property ?string $WithdrawalExemptReason
 * @extends Extension<OrderItem>
 */
class OrderItemWithdrawalExtension extends Extension
{
    /** Reasons kept as a code, so the customer reads them in the language of the page. */
    public const REASON_PERSONALISED = 'personalised';

    public const REASON_MADE_TO_ORDER = 'made-to-order';

    private static array $db = [
        // Frozen at placement. Default 0 (withdrawable) — the conservative default for any line that was
        // never placed through this module (e.g. pre-existing orders).
        'WithdrawalExempt' => 'Boolean',
        'WithdrawalExemptReason' => 'Varchar',
    ];

    /**
     * Whether this line may still be withdrawn. Returns the FROZEN snapshot, so it is stable for the life of
     * the order regardless of later product edits.
     */
    public function IsWithdrawable(): bool
    {
        return !(bool) $this->getOwner()->getField('WithdrawalExempt');
    }

    /**
     * Derive the exemption live from the buyable flag + the `updateWithdrawable` hook. Used at placement to
     * compute the snapshot; also callable directly in tests to exercise the hook.
     *
     * @return array{0: bool, 1: string} [withdrawable, reason]
     */
    public function deriveWithdrawable(): array
    {
        $withdrawable = true;
        $reason = '';

        $buyable = $this->WithdrawalBuyable();
        // A product's own tick counts for all its variations.
        $product = $buyable instanceof Variation ? $buyable->Product() : null;
        foreach (array_filter([$buyable, $product]) as $marked) {
            if ($withdrawable && $marked->hasField('WithdrawalExempt') && $marked->getField('WithdrawalExempt')) {
                $withdrawable = false;
                $reason = (string) $marked->getField('WithdrawalExemptReason')
                    ?: _t(self::class . '.ExemptManual', 'Excluded from the right of withdrawal');
            }
        }

        // For the site and other modules (passed by reference).
        $this->getOwner()->extend('updateWithdrawable', $withdrawable, $reason);

        return [(bool) $withdrawable, (string) $reason];
    }

    /**
     * Freeze the exemption onto the line as the order is placed. Core fires `extend('onPlacement')` from
     * {@link OrderItem::onPlacement()} (called by OrderProcessor during placement).
     */
    public function onPlacement(): void
    {
        [$withdrawable, $reason] = $this->deriveWithdrawable();
        $this->getOwner()->setField('WithdrawalExempt', $withdrawable ? 0 : 1);
        $this->getOwner()->setField('WithdrawalExemptReason', $withdrawable ? '' : $reason);
    }

    /** Why this line is excluded, as it was when the order was placed. Empty for a line that can be withdrawn. */
    public function WithdrawalExemptReasonText(): string
    {
        $reason = (string) $this->getOwner()->getField('WithdrawalExemptReason');

        return match ($reason) {
            self::REASON_PERSONALISED => _t(self::class . '.ReasonPersonalised', 'Made with your own text'),
            self::REASON_MADE_TO_ORDER => _t(self::class . '.ReasonMadeToOrder', 'Made specially for you'),
            default => $reason,
        };
    }

    /**
     * The product or variation of this line. Through the name of the relation, because Buyable() fails on a line
     * without one (the base OrderItem).
     */
    public function WithdrawalBuyable(): ?DataObject
    {
        $owner = $this->getOwner();
        $relationship = (string) $owner->config()->get('buyable_relationship');
        $buyable = $relationship !== '' && $owner->hasMethod($relationship) ? $owner->{$relationship}() : null;

        return $buyable instanceof DataObject ? $buyable : null;
    }
}
