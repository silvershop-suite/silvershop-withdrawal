<?php

declare(strict_types=1);

namespace SilverShop\Withdrawal\Extension;

use SilverShop\Model\Order;
use SilverShop\Model\OrderItem;
use SilverShop\Withdrawal\Model\WithdrawalRequest;
use SilverShop\Withdrawal\Period\WithdrawalPeriod;
use SilverShop\Withdrawal\View\WithdrawalTemplateProvider;
use SilverStripe\Control\Director;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Convert;
use SilverStripe\Core\Extension;
use SilverStripe\Forms\DatetimeField;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\Forms\GridField\GridFieldConfig_RecordViewer;
use SilverStripe\Forms\LiteralField;
use SilverStripe\Model\ArrayData;
use SilverStripe\Model\List\ArrayList;
use SilverStripe\ORM\FieldType\DBDate;
use SilverStripe\ORM\FieldType\DBDatetime;
use SilverStripe\ORM\FieldType\DBField;

/**
 * The right of withdrawal of one {@link Order}: until when, for which lines, and why not.
 *
 * Everything is available as data, so a page, an email or another module can show it in its own way:
 * {@link WithdrawalInfo()} has it all together, {@link WithdrawalState()} says which case it is.
 *
 * When the date of receipt isn't known the period is guessed on the long side, because closing too early is the mistake
 * that costs a customer their right. The start page (`/withdraw`) never closes, so a wrong guess blocks nobody.
 *
 * This isn't legal advice: let a lawyer check the settings for your shop.
 *
 * @property ?string $DeliveredAt
 * @extends Extension<Order>
 */
class OrderWithdrawalExtension extends Extension
{
    use Configurable;

    /** Goods: the period starts when the customer has received them. */
    public const BASIS_GOODS = 'goods';

    /** Services and downloads: the period starts when the order is placed. */
    public const BASIS_PLACED = 'placed';

    /** Not an order yet. */
    public const STATE_NONE = 'none';

    /** The customer can withdraw: show the button. */
    public const STATE_OPEN = 'open';

    public const STATE_WITHDRAWN = 'withdrawn';

    public const STATE_CANCELLED = 'cancelled';

    public const STATE_REFUNDED = 'refunded';

    public const STATE_BUSINESS = 'business';

    /** Every product in the order is excluded. */
    public const STATE_EXEMPT = 'exempt';

    public const STATE_EXPIRED = 'expired';

    private static array $db = [
        // Core knows when an order was sent, not when it arrived.
        'DeliveredAt' => 'Datetime',
    ];

    private static array $has_many = [
        'WithdrawalRequests' => WithdrawalRequest::class . '.Order',
    ];

    /** The legal period in days. A shop may give more. */
    private static int $cooling_off_days = 14;

    /** Extra days on top, only when the date of receipt is known. */
    private static int $grace_days = 0;

    /** Date of receipt unknown: the days a parcel may take, before cooling_off_days start. */
    private static int $assumed_transit_days = 14;

    /**
     * Date of receipt unknown: close the button assumed_transit_days + cooling_off_days after sending. False = never
     * close it without a date of receipt.
     */
    private static bool $auto_close_without_delivery = true;

    /** What starts the period: BASIS_GOODS or BASIS_PLACED. */
    private static string $default_basis = self::BASIS_GOODS;

    /**
     * Statuses of a cancelled order.
     *
     * @var list<string>
     */
    private static array $cancelled_statuses = ['AdminCancelled', 'MemberCancelled'];

    /** Set the order to MemberCancelled when the customer withdraws on the order's own page. */
    private static bool $cancel_order_on_withdrawal = false;

    /**
     * What starts the period for this order. A site or module with services or downloads changes it per order with the
     * `updateWithdrawalBasis(string &$basis)` hook.
     */
    public function getWithdrawalDeadlineBasis(): string
    {
        $basis = (string) static::config()->get('default_basis');
        $this->getOwner()->extend('updateWithdrawalBasis', $basis);

        return $basis === self::BASIS_PLACED ? self::BASIS_PLACED : self::BASIS_GOODS;
    }

    /**
     * When the customer received the (last parcel of the) order: the date the shop filled in, or the moment it was
     * picked up (silvershop-suite/click-and-collect). Null when nobody knows. A module that hears it from a carrier
     * adds it with the `updateWithdrawalReceivedAt(array &$moments)` hook; the latest moment counts.
     */
    public function WithdrawalReceivedAt(): ?DBDatetime
    {
        $moments = [$this->moment('DeliveredAt'), $this->moment('Collected')];
        $this->getOwner()->extend('updateWithdrawalReceivedAt', $moments);

        return $this->latest($moments);
    }

    /**
     * When the order was sent for the last time, from whoever knows it: the sending date (silvershop-suite/order-admin
     * fills it in), "out for delivery" (silvershop-suite/delivery-scheduling), and core's own history of the status
     * (core 6.3 and later) and status log. Null when the order was never marked as sent. More moments come in through
     * the `updateWithdrawalSentAt(array &$moments)` hook.
     */
    public function WithdrawalSentAt(): ?DBDatetime
    {
        $order = $this->getOwner();
        $moments = [
            $this->moment('Dispatched'),
            $this->moment('OutForDelivery'),
            (string) $order->OrderStatusLogs()->max('DispatchedOn'),
        ];

        $sent = '';
        $complete = '';
        $takenBack = '';
        if ($order->hasMethod('StatusTransitions')) {
            foreach ($order->StatusTransitions()->sort('ID', 'ASC') as $transition) {
                $moment = (string) $transition->getField('Created');
                $to = $transition->getField('ToStatus');
                if ($to === 'Sent') {
                    $sent = $moment;
                } elseif ($to === 'Complete') {
                    $complete = $moment;
                } elseif (
                    in_array($to, ['Unpaid', 'Paid', 'Processing'], true)
                    && $transition->getField('TransitionName') !== 'payment_received'
                ) {
                    // The shop took "sent" back, so what was known before this moment doesn't count any more.
                    [$sent, $complete, $takenBack] = ['', '', $moment];
                }
            }
        }
        // An order that went straight to "complete" was sent by then at the latest.
        $moments[] = $sent ?: $complete;
        $order->extend('updateWithdrawalSentAt', $moments);

        $latest = $this->latest($moments);

        return $latest && $takenBack !== '' && $latest->getTimestamp() < strtotime($takenBack) ? null : $latest;
    }

    /**
     * The last moment the button is there, or null when there is no end yet. See {@link WithdrawalPeriod} for how days
     * are counted.
     */
    public function WithdrawalDeadline(): ?DBDatetime
    {
        $placed = $this->moment('Placed');
        if ($placed === '') {
            return null;
        }

        $days = (int) static::config()->get('cooling_off_days');
        if ($this->getWithdrawalDeadlineBasis() === self::BASIS_PLACED) {
            return $this->endOfPeriod($placed, $days);
        }

        $received = $this->WithdrawalReceivedAt();
        if ($received) {
            $days += (int) static::config()->get('grace_days');

            return $this->endOfPeriod((string) $received->getValue(), $days);
        }

        $sent = static::config()->get('auto_close_without_delivery') ? $this->WithdrawalSentAt() : null;

        return $sent
            ? $this->endOfPeriod((string) $sent->getValue(), $days + $this->transitDays())
            : null;
    }

    /**
     * Whether {@link WithdrawalDeadline()} is only a guess, from the day of sending.
     */
    public function WithdrawalDeadlineIsEstimate(): bool
    {
        return $this->getWithdrawalDeadlineBasis() === self::BASIS_GOODS && !$this->WithdrawalReceivedAt();
    }

    /**
     * The last day of the period, to show to the customer. Null while that isn't certain: a guess from the day of
     * sending closes the button, but isn't the customer's last day.
     */
    public function WithdrawalLastDay(): ?DBDate
    {
        $deadline = $this->WithdrawalDeadlineIsEstimate() ? null : $this->WithdrawalDeadline();

        return $deadline ? $this->dayOf($deadline) : null;
    }

    public function IsWithinWithdrawalPeriod(): bool
    {
        $placed = $this->moment('Placed');

        return $placed !== ''
            && DBDatetime::now()->getTimestamp() >= strtotime($placed)
            && !$this->WithdrawalPeriodExpired();
    }

    /** True when there is an end and it has passed. */
    public function WithdrawalPeriodExpired(): bool
    {
        $deadline = $this->WithdrawalDeadline();

        return $deadline instanceof DBDatetime && DBDatetime::now()->getTimestamp() > $deadline->getTimestamp();
    }

    /**
     * The lines that can be withdrawn, from what was kept on the line when the order was placed.
     *
     * @return ArrayList<OrderItem>
     */
    public function WithdrawableItems(): ArrayList
    {
        return $this->itemsByRight(true);
    }

    /**
     * The lines that are excluded. Each has its reason in `WithdrawalExemptReasonText`.
     *
     * @return ArrayList<OrderItem>
     */
    public function WithdrawalExemptItems(): ArrayList
    {
        return $this->itemsByRight(false);
    }

    public function HasWithdrawableItems(): bool
    {
        return $this->WithdrawableItems()->exists();
    }

    /** Every line is excluded (and there is at least one). */
    public function IsFullyWithdrawalExempt(): bool
    {
        return $this->getOwner()->Items()->exists() && !$this->HasWithdrawableItems();
    }

    /**
     * Which case this order is: one of the STATE_ constants. Only STATE_OPEN has a button.
     */
    public function WithdrawalState(): string
    {
        $order = $this->getOwner();
        $state = match (true) {
            $this->moment('Placed') === '' || $order->getField('Status') === 'Cart' => self::STATE_NONE,
            $this->HasConfirmedWithdrawal() => self::STATE_WITHDRAWN,
            in_array($order->getField('Status'), (array) static::config()->get('cancelled_statuses'), true)
                => self::STATE_CANCELLED,
            $this->isRefunded() => self::STATE_REFUNDED,
            $this->IsBusinessWithdrawal() => self::STATE_BUSINESS,
            !$this->HasWithdrawableItems() => self::STATE_EXEMPT,
            !$this->IsWithinWithdrawalPeriod() => self::STATE_EXPIRED,
            default => self::STATE_OPEN,
        };
        $order->extend('updateWithdrawalState', $state);

        return $state;
    }

    /** Whether to show the button. */
    public function CanWithdraw(): bool
    {
        return $this->WithdrawalState() === self::STATE_OPEN;
    }

    /**
     * Whether the order was placed by a business: a VAT number was given (silvershop-suite/vat-compliance). A number
     * that the EU's register doesn't know proves nothing, and neither does a company name.
     */
    public function IsBusinessWithdrawal(): bool
    {
        $order = $this->getOwner();
        $business = $order->hasField('VATNumber')
            && trim((string) $order->getField('VATNumber')) !== ''
            && $order->getField('VATNumberStatus') !== 'invalid';
        $order->extend('updateWithdrawalBusiness', $business);

        return (bool) $business;
    }

    /** The most recent withdrawal of this order that stands, if any. */
    public function LatestWithdrawalRequest(): ?WithdrawalRequest
    {
        return $this->standingRequest('DESC');
    }

    public function HasConfirmedWithdrawal(): bool
    {
        return $this->LatestWithdrawalRequest() instanceof WithdrawalRequest;
    }

    /**
     * The order's own withdrawal page, as a full address for emails. With silvershop-suite/order-confirmation it has
     * the guest's token and works for everybody who has it. Without that module it works in the browser that placed the
     * order and for the signed-in customer; anybody else comes out on the start page.
     */
    public function WithdrawalLink(): string
    {
        $order = $this->getOwner();
        if (!$order->ID) {
            return '';
        }

        $token = $order->hasField('GuestToken') ? (string) $order->getField('GuestToken') : '';

        return Director::absoluteURL('withdraw/' . (int) $order->ID . ($token !== '' ? '?t=' . $token : ''));
    }

    /**
     * The case in one sentence, in the language of the page: until when, or why there is no button. Plain text.
     */
    public function WithdrawalText(): string
    {
        $days = (int) static::config()->get('cooling_off_days');
        switch ($this->WithdrawalState()) {
            case self::STATE_OPEN:
                $lastDay = $this->WithdrawalLastDay()?->Full();

                return $lastDay
                    ? _t(
                        self::class . '.TextLastDay',
                        'You can withdraw until the end of {date}.',
                        ['date' => $lastDay]
                    )
                    : _t(
                        self::class . '.TextOpen',
                        'You can withdraw until {days} days after you receive the order.',
                        ['days' => $days]
                    );
            case self::STATE_WITHDRAWN:
                return _t(self::class . '.TextWithdrawn', 'Withdrawn on {date}.', [
                    'date' => (string) $this->standingRequest('ASC')?->getReceivedAt()->Nice(),
                ]);
            case self::STATE_CANCELLED:
                $cancelled = $this->cancelledAt();
                $date = $cancelled ? $this->dayOf($cancelled)->Long() : '';

                return $cancelled
                    ? _t(self::class . '.TextCancelledOn', 'Cancelled on {date}.', ['date' => $date])
                    : _t(self::class . '.TextCancelled', 'This order is cancelled.');
            case self::STATE_REFUNDED:
                return _t(self::class . '.TextRefunded', 'This order is refunded.');
            case self::STATE_BUSINESS:
                return _t(
                    self::class . '.TextBusiness',
                    'A VAT number was given with this order. The right of withdrawal is for consumers only.'
                );
            case self::STATE_EXEMPT:
                return _t(self::class . '.TextExempt', 'The products in this order can\'t be withdrawn.');
            case self::STATE_EXPIRED:
                $deadline = $this->WithdrawalDeadline();
                $date = $deadline ? $this->dayOf($deadline)->Long() : '';

                return $this->WithdrawalDeadlineIsEstimate()
                    ? _t(
                        self::class . '.TextExpiredEstimate',
                        'This order was sent more than {sent} days ago. Received it less than {days} days ago? '
                        . 'Then you can still withdraw.',
                        ['sent' => $days + $this->transitDays(), 'days' => $days]
                    )
                    : _t(self::class . '.TextExpired', 'The withdrawal period ended on {date}.', ['date' => $date]);
            default:
                return '';
        }
    }

    /**
     * Everything to show about the withdrawal of this order, as data without markup:
     *
     *  - `Name`: always "withdrawal", to recognise the row
     *  - `State`, `CanWithdraw`, `LastDay` (a date, or null while it isn't certain)
     *  - `Label`: "Withdraw from my purchase"
     *  - `Lines`: plain sentences (`Text`): until when or why not, and the reason per excluded product
     *  - `Link`: the page to go to, or empty when there is nothing to do; `LinkTitle`: its text
     *  - `ExemptItems`: the excluded lines of the order
     *
     * Null for a cart.
     */
    public function WithdrawalInfo(): ?ArrayData
    {
        $state = $this->WithdrawalState();
        if ($state === self::STATE_NONE) {
            return null;
        }

        $exempt = in_array($state, [self::STATE_OPEN, self::STATE_EXEMPT], true)
            ? $this->WithdrawalExemptItems()
            : ArrayList::create();
        $lines = ArrayList::create([ArrayData::create(['Text' => $this->WithdrawalText()])]);
        foreach ($exempt as $item) {
            $lines->push(ArrayData::create(['Text' => _t(
                self::class . '.TextExemptItem',
                '{product} can\'t be withdrawn: {reason}',
                ['product' => $item->getTableTitle(), 'reason' => $item->WithdrawalExemptReasonText()]
            )]));
        }

        return ArrayData::create([
            'Name' => 'withdrawal',
            'State' => $state,
            'CanWithdraw' => $state === self::STATE_OPEN,
            'LastDay' => $this->WithdrawalLastDay(),
            'Label' => WithdrawalTemplateProvider::label(),
            'Lines' => $lines,
            'Link' => match ($state) {
                self::STATE_OPEN => $this->WithdrawalLink(),
                // Late because the parcel was late, or because the date is wrong: the shop looks at it.
                self::STATE_EXPIRED => Director::absoluteURL(WithdrawalTemplateProvider::startLink()),
                default => '',
            },
            'LinkTitle' => $state === self::STATE_EXPIRED
                ? _t(self::class . '.LinkLate', 'Withdraw with the form')
                : WithdrawalTemplateProvider::label(),
            'ExemptItems' => $exempt,
        ]);
    }

    /**
     * Cancel the order in core after a withdrawal, when the shop wants that (cancel_order_on_withdrawal).
     */
    public function cancelForWithdrawal(): void
    {
        $order = $this->getOwner();
        if (
            !static::config()->get('cancel_order_on_withdrawal')
            || in_array($order->getField('Status'), (array) static::config()->get('cancelled_statuses'), true)
        ) {
            return;
        }
        $order->Status = 'MemberCancelled';
        $order->write();
    }

    public function updateCMSFields(FieldList $fields): void
    {
        $order = $this->getOwner();
        if (!$order->isInDB()) {
            return;
        }

        $fields->findOrMakeTab('Root.Withdrawal', _t(self::class . '.Tab', 'Withdrawal'));
        $fields->addFieldsToTab('Root.Withdrawal', [
            DatetimeField::create('DeliveredAt', _t(self::class . '.DeliveredAt', 'Received by the customer'))
                ->setDescription(_t(
                    self::class . '.DeliveredAtDesc',
                    'The day the last parcel arrived. The withdrawal period starts then.'
                )),
            LiteralField::create('WithdrawalSummary', $this->summaryForShop()),
            GridField::create(
                'WithdrawalRequests',
                _t(self::class . '.Requests', 'Withdrawal requests'),
                $order->WithdrawalRequests(),
                GridFieldConfig_RecordViewer::create()
            ),
        ]);
    }

    /** What the customer sees now and where the dates come from. */
    private function summaryForShop(): string
    {
        $deadline = $this->WithdrawalDeadline();
        $closes = $deadline ? $this->dayOf($deadline)->Full() : null;
        $rows = [
            _t(self::class . '.ShopCustomerSees', 'The customer sees') => $this->WithdrawalText(),
            _t(self::class . '.ShopReceived', 'Received') => $this->WithdrawalReceivedAt()?->Nice(),
            _t(self::class . '.ShopSent', 'Sent') => $this->WithdrawalSentAt()?->Nice(),
            _t(self::class . '.ShopCloses', 'Button closes after') => $closes,
        ];
        $html = '';
        foreach ($rows as $label => $value) {
            $html .= sprintf(
                '<strong>%s:</strong> %s<br>',
                Convert::raw2xml($label),
                Convert::raw2xml($value ?: _t(self::class . '.ShopUnknown', 'not known'))
            );
        }

        return '<p>' . $html . '</p>';
    }

    /**
     * Paid back completely: there is a refund, and nothing is paid or reserved any more.
     */
    private function isRefunded(): bool
    {
        $payments = $this->getOwner()->Payments();

        return $payments->filter('Status', 'Refunded')->exists()
            && !$payments->filter('Status', ['Captured', 'Authorized', 'PendingRefund'])->exists();
    }

    private function cancelledAt(): ?DBDatetime
    {
        $order = $this->getOwner();
        $moment = $order->hasMethod('StatusTransitions')
            ? (string) $order->StatusTransitions()->filter('ToStatus', $order->getField('Status'))->max('Created')
            : '';

        return $this->latest([$moment]);
    }

    private function standingRequest(string $direction): ?WithdrawalRequest
    {
        $request = WithdrawalRequest::get()
            ->filter([
                'OrderID' => (int) $this->getOwner()->ID,
                'Status' => WithdrawalRequest::OPERATIVE_STATUSES,
            ])
            ->sort(['Created' => $direction, 'ID' => $direction])
            ->first();

        return $request instanceof WithdrawalRequest ? $request : null;
    }

    /**
     * @return ArrayList<OrderItem>
     */
    private function itemsByRight(bool $withdrawable): ArrayList
    {
        $items = ArrayList::create();
        foreach ($this->getOwner()->Items() as $item) {
            if ((!$item->hasMethod('IsWithdrawable') || $item->IsWithdrawable()) === $withdrawable) {
                $items->push($item);
            }
        }

        return $items;
    }

    private function transitDays(): int
    {
        return (int) static::config()->get('assumed_transit_days');
    }

    /** A date field of the order, or empty when it has no value or the module that adds the field isn't there. */
    private function moment(string $field): string
    {
        $order = $this->getOwner();

        return $order->hasField($field) ? (string) $order->getField($field) : '';
    }

    /**
     * @param array<mixed> $moments
     */
    private function latest(array $moments): ?DBDatetime
    {
        $times = array_filter(array_map(
            static fn (mixed $moment): int|false => $moment ? strtotime((string) $moment) : false,
            $moments
        ));

        return $times === [] ? null : $this->datetime(max($times));
    }

    private function endOfPeriod(string $event, int $days): DBDatetime
    {
        return $this->datetime(WithdrawalPeriod::create()->end($event, $days)->getTimestamp());
    }

    /** The day of a moment in the shop's time zone. */
    private function dayOf(DBDatetime $moment): DBDate
    {
        $day = WithdrawalPeriod::create()->day((string) $moment->getValue());
        /** @var DBDate $date */
        $date = DBField::create_field('Date', $day->format('Y-m-d'));

        return $date;
    }

    private function datetime(int $timestamp): DBDatetime
    {
        /** @var DBDatetime $field */
        $field = DBField::create_field('Datetime', date('Y-m-d H:i:s', $timestamp));

        return $field;
    }
}
