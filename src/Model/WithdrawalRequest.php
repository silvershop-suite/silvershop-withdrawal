<?php

declare(strict_types=1);

namespace SilverShop\Withdrawal\Model;

use SilverShop\Admin\OrdersAdmin;
use SilverShop\Model\Order;
use SilverShop\Withdrawal\Admin\WithdrawalAdmin;
use SilverShop\Withdrawal\Form\WithdrawalForm;
use SilverShop\Withdrawal\Period\WithdrawalPeriod;
use SilverShop\Withdrawal\Service\OrderFinder;
use SilverStripe\Core\Convert;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\Forms\DropdownField;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\ReadonlyField;
use SilverStripe\Forms\TextField;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\FieldType\DBDatetime;
use SilverStripe\ORM\FieldType\DBField;
use SilverStripe\ORM\FieldType\DBHTMLText;
use SilverStripe\Security\Permission;

/**
 * One withdrawal statement of a customer, exactly as it was made.
 *
 * It comes from the order's own page ({@link SOURCE_ORDER}: a personal link, the same browser session or the customer's
 * account) or from the start page for everybody ({@link SOURCE_START}). A statement from the start page is only linked
 * to an order when order number and email address belong together; the others are kept too, for the shop to check.
 *
 * The moment that counts is the customer's confirmation ({@link $ConfirmedAt}). After that nobody changes what the
 * customer stated. The shop only keeps track of what it did: the status, a note, and the order when none was found.
 *
 * `Reason` and `ReasonCode` are optional and must stay so: a customer doesn't have to give a reason.
 *
 * @property string  $Status
 * @property string  $Token
 * @property string  $Scope
 * @property string  $Source
 * @property ?string $Name
 * @property ?string $OrderNumber
 * @property ?string $Reason
 * @property ?string $ReasonCode
 * @property string  $ContactEmail
 * @property ?string $RequestedAt
 * @property ?string $ConfirmedAt
 * @property ?string $AcknowledgedAt
 * @property ?string $ShopNotifiedAt
 * @property bool    $WithinWindow
 * @property ?string $DeadlineAt
 * @property bool    $Suspect
 * @property ?string $ShopNote
 * @property int     $CreditMemoID
 * @property int     $OrderID
 * @method Order Order()
 */
class WithdrawalRequest extends DataObject
{
    public const STATUS_DRAFT = 'Draft';

    /** Received; no copy was emailed to the customer. */
    public const STATUS_CONFIRMED = 'Confirmed';

    /** Received, and a copy was emailed to the customer. */
    public const STATUS_ACKNOWLEDGED = 'Acknowledged';

    public const STATUS_REFUNDED = 'Refunded';

    public const STATUS_HANDLED = 'Handled';

    public const STATUS_REJECTED = 'Rejected';

    /** The statuses in which the statement stands. */
    public const OPERATIVE_STATUSES = [
        self::STATUS_CONFIRMED,
        self::STATUS_ACKNOWLEDGED,
        self::STATUS_REFUNDED,
        self::STATUS_HANDLED,
    ];

    public const SCOPE_WHOLE_ORDER = 'WholeOrder';

    public const SCOPE_PARTIAL_LINES = 'PartialLines';

    public const SOURCE_ORDER = 'Order';

    public const SOURCE_START = 'Start';

    private static string $table_name = 'SilverShop_WithdrawalRequest';

    private static string $singular_name = 'Withdrawal request';

    private static string $plural_name = 'Withdrawal requests';

    private static string $default_sort = '"Created" DESC';

    private static array $db = [
        'Status' => "Enum('Draft,Confirmed,Acknowledged,Refunded,Handled,Rejected','Draft')",
        'Token' => 'Varchar(32)',
        'Scope' => "Enum('WholeOrder,PartialLines','WholeOrder')",
        'Source' => "Enum('Order,Start','Order')",
        'Name' => 'Varchar',
        // As the customer typed it; the order's own number for a statement from the order's page.
        'OrderNumber' => 'Varchar',
        'Reason' => 'Text',
        'ReasonCode' => 'Varchar',
        'ContactEmail' => 'Varchar',
        'RequestedAt' => 'Datetime',
        'ConfirmedAt' => 'Datetime',
        'AcknowledgedAt' => 'Datetime',
        'ShopNotifiedAt' => 'Datetime',
        'WithinWindow' => 'Boolean',
        'DeadlineAt' => 'Datetime',
        // The hidden spam field was filled in. The statement is kept, because a browser can fill it in too.
        'Suspect' => 'Boolean',
        'ShopNote' => 'Text',
        // Plain id (not a typed has_one) so the module installs without silvershop-suite/invoicing.
        'CreditMemoID' => 'Int',
    ];

    private static array $has_one = [
        'Order' => Order::class,
    ];

    private static array $indexes = [
        'Token' => true,
        'OrderID' => true,
    ];

    private static array $casting = [
        'Reference' => 'Varchar',
        'StatusNice' => 'Varchar',
        'OrderSummary' => 'Varchar',
        'PeriodSummary' => 'Varchar',
        'CopySummary' => 'Varchar',
        'ReasonText' => 'Text',
    ];

    private static array $summary_fields = [
        'ConfirmedAt.Nice',
        'StatusNice',
        'OrderSummary',
        'Name',
        'ContactEmail',
        'PeriodSummary',
        'CopySummary',
    ];

    private static array $searchable_fields = [
        'OrderNumber',
        'Order.Reference',
        'Name',
        'ContactEmail',
        'Status',
    ];

    /** Set by {@link saveLinkOrderNumber()}: the order number the shop typed, checked in {@link validate()}. */
    private string $linkOrderNumber = '';

    public function fieldLabels($includerelations = true): array
    {
        $labels = parent::fieldLabels($includerelations);
        $labels['Order.Reference'] = _t(self::class . '.OrderReference', 'Order');
        $labels['Reference'] = _t(self::class . '.Reference', 'Reference');
        $labels['ConfirmedAt.Nice'] = $labels['ConfirmedAt'];
        $labels['StatusNice'] = $labels['Status'];
        $labels['OrderSummary'] = _t(self::class . '.OrderReference', 'Order');
        $labels['PeriodSummary'] = _t(self::class . '.PeriodSummary', 'In time');
        $labels['CopySummary'] = _t(self::class . '.CopySummary', 'Copy emailed');

        return $labels;
    }

    public function getTitle(): string
    {
        return sprintf('%s: %s', $this->getOrderSummary(), $this->getStatusNice());
    }

    /** When the customer confirmed, on the shop's clock: for the customer, and for the email to the shop. */
    public function getReceivedAt(): DBDatetime
    {
        $stored = (string) ($this->getField('ConfirmedAt') ?: $this->getField('Created'));
        $moment = WithdrawalPeriod::create()->local($stored);
        /** @var DBDatetime $field */
        $field = DBField::create_field('Datetime', $moment->format('Y-m-d H:i:s'));

        return $field;
    }

    /** The short code that customer and shop can use to find this statement. */
    public function getReference(): string
    {
        return strtoupper(substr((string) $this->getField('Token'), 0, 8));
    }

    /**
     * @return array<string, string>
     */
    public static function status_options(): array
    {
        return [
            self::STATUS_DRAFT => _t(self::class . '.StatusDraft', 'Not confirmed'),
            self::STATUS_CONFIRMED => _t(self::class . '.StatusConfirmed', 'New, no copy emailed'),
            self::STATUS_ACKNOWLEDGED => _t(self::class . '.StatusAcknowledged', 'New'),
            self::STATUS_REFUNDED => _t(self::class . '.StatusRefunded', 'Refunded'),
            self::STATUS_HANDLED => _t(self::class . '.StatusHandled', 'Handled'),
            self::STATUS_REJECTED => _t(self::class . '.StatusRejected', 'Rejected'),
        ];
    }

    public function getStatusNice(): string
    {
        $status = (string) $this->getField('Status');

        return self::status_options()[$status] ?? $status;
    }

    /** The order this statement belongs to, or null when none was found. */
    public function LinkedOrder(): ?Order
    {
        $order = $this->Order();

        return $order->exists() ? $order : null;
    }

    /** The number of the order, or what the customer typed when no order belongs to it. */
    public function getOrderSummary(): string
    {
        $order = $this->LinkedOrder();

        return $order ? (string) $order->Reference : _t(
            self::class . '.OrderNotFound',
            'Check by hand: {number}',
            ['number' => (string) $this->getField('OrderNumber') ?: '?']
        );
    }

    public function getPeriodSummary(): string
    {
        if (!$this->LinkedOrder()) {
            return _t(self::class . '.PeriodUnknown', 'Unknown');
        }

        return $this->getField('WithinWindow')
            ? _t(self::class . '.PeriodYes', 'Yes')
            : _t(self::class . '.PeriodNo', 'No');
    }

    public function getCopySummary(): string
    {
        return $this->getField('AcknowledgedAt')
            ? (string) $this->dbObject('AcknowledgedAt')->Nice()
            : _t(self::class . '.CopyNo', 'No');
    }

    /** The reason as the customer gave it: the choice, the text, or both. Empty when none was given. */
    public function getReasonText(): string
    {
        $code = (string) $this->getField('ReasonCode');
        $parts = [WithdrawalForm::reason_options()[$code] ?? $code, trim((string) $this->getField('Reason'))];

        return implode(': ', array_filter($parts, static fn (string $part): bool => $part !== ''));
    }

    /** Opaque handle for the link to the confirmation on screen (distinct from the order's GuestToken). */
    public function generateToken(): string
    {
        $token = bin2hex(random_bytes(16));
        $this->setField('Token', $token);

        return $token;
    }

    public function onBeforeWrite(): void
    {
        parent::onBeforeWrite();
        if (!$this->getField('Token')) {
            $this->generateToken();
        }
        if ($this->linkOrderNumber !== '') {
            $order = OrderFinder::create()->findByNumber($this->linkOrderNumber);
            $this->linkOrderNumber = '';
            if ($order instanceof Order) {
                $this->setField('OrderID', (int) $order->ID);
                $this->flushCache(false);
                $this->recordPeriod($order);
            }
        }
    }

    /** Form callback: the shop links a statement to its order by number. */
    public function saveLinkOrderNumber(mixed $value): void
    {
        $this->linkOrderNumber = $this->LinkedOrder() ? '' : trim((string) $value);
    }

    public function validate(): ValidationResult
    {
        $result = parent::validate();
        if ($this->linkOrderNumber !== '' && !OrderFinder::create()->findByNumber($this->linkOrderNumber)) {
            $result->addFieldError(
                'LinkOrderNumber',
                _t(self::class . '.LinkOrderNotFound', 'There is no placed order with this number.')
            );
        }

        return $result;
    }

    public function IsOperative(): bool
    {
        return in_array($this->getField('Status'), self::OPERATIVE_STATUSES, true);
    }

    /** The statement itself is read-only in the form; see {@link getCMSFields()}. */
    public function canEdit($member = null): bool
    {
        return $this->canView($member);
    }

    /** A statement that stands can't be deleted. One that the shop rejected (spam, for example) can. */
    public function canDelete($member = null): bool
    {
        return !$this->IsOperative() && $this->canView($member);
    }

    /** Statements come from customers. (Writing one in code doesn't ask for this permission.) */
    public function canCreate($member = null, $context = []): bool
    {
        return false;
    }

    /** Personal details, so only for who may see the withdrawals or the orders in the CMS. */
    public function canView($member = null): bool
    {
        $extended = $this->extendedCan(__FUNCTION__, $member);
        if ($extended !== null) {
            return (bool) $extended;
        }

        return (bool) Permission::check(
            ['CMS_ACCESS_' . WithdrawalAdmin::class, 'CMS_ACCESS_' . OrdersAdmin::class],
            'any',
            $member
        );
    }

    /**
     * Confirm the withdrawal: from now on the statement stands. Also keeps whether it was in time, for later.
     */
    public function confirm(): void
    {
        $now = DBDatetime::now()->getValue();
        $this->setField('Status', self::STATUS_CONFIRMED);
        $this->setField('ConfirmedAt', $now);
        if (!$this->getField('RequestedAt')) {
            $this->setField('RequestedAt', $now);
        }
        $order = $this->LinkedOrder();
        if ($order) {
            $this->recordPeriod($order);
        }
        $this->write();
    }

    /** A copy of the statement was emailed to the customer. */
    public function markAcknowledged(): void
    {
        $this->setField('AcknowledgedAt', DBDatetime::now()->getValue());
        if ($this->getField('Status') === self::STATUS_CONFIRMED) {
            $this->setField('Status', self::STATUS_ACKNOWLEDGED);
        }
        $this->write();
    }

    public function getCMSFields(): FieldList
    {
        $fields = parent::getCMSFields();
        $fields->removeByName([
            'Token', 'Scope', 'Source', 'OrderID', 'ReasonCode', 'Reason', 'RequestedAt', 'WithinWindow', 'DeadlineAt',
            'Suspect', 'CreditMemoID',
        ]);

        $status = $fields->dataFieldByName('Status');
        if ($status instanceof DropdownField) {
            $options = self::status_options();
            unset($options[self::STATUS_DRAFT]);
            // "New" says whether a copy was emailed, so there is only one of the two to choose.
            unset($options[$this->getField('AcknowledgedAt') ? self::STATUS_CONFIRMED : self::STATUS_ACKNOWLEDGED]);
            $status->setSource($options)->setDescription(_t(
                self::class . '.StatusDesc',
                'For your own administration. "Rejected" makes the statement void: the customer sees the button again.'
            ));
        }

        foreach (['Name', 'OrderNumber', 'ContactEmail', 'ConfirmedAt', 'AcknowledgedAt', 'ShopNotifiedAt'] as $name) {
            $fields->makeFieldReadonly($name);
        }

        $fields->addFieldsToTab('Root.Main', [
            ReadonlyField::create('ReferenceReadonly', $this->fieldLabel('Reference'), $this->getReference()),
        ], 'Status');
        $fields->insertAfter('OrderNumber', ReadonlyField::create(
            'OrderReadonly',
            $this->fieldLabel('Order.Reference'),
            $this->orderLink()
        ));
        if (!$this->LinkedOrder()) {
            $fields->insertAfter('OrderReadonly', TextField::create(
                'LinkOrderNumber',
                _t(self::class . '.LinkOrderNumber', 'Link to order number')
            )->setDescription(_t(
                self::class . '.LinkOrderNumberDesc',
                'No order has both this number and this email address. Found it? Type its number here and save.'
            )));
        }
        $fields->insertAfter('ContactEmail', ReadonlyField::create(
            'ReasonReadonly',
            $this->fieldLabel('Reason'),
            $this->getReasonText()
        ));
        $fields->insertAfter('ConfirmedAt', ReadonlyField::create(
            'PeriodReadonly',
            $this->fieldLabel('PeriodSummary'),
            $this->periodExplanation()
        ));
        $fields->insertAfter('PeriodReadonly', ReadonlyField::create(
            'SourceReadonly',
            $this->fieldLabel('Source'),
            $this->sourceExplanation()
        ));

        return $fields;
    }

    /** Link to this statement in the CMS, for the email to the shop. */
    public function CMSEditLink(): string
    {
        return (string) WithdrawalAdmin::singleton()->getCMSEditLinkForManagedDataObject($this);
    }

    /** Keep whether the statement was in time, judged at the moment the customer made it. */
    protected function recordPeriod(Order $order): void
    {
        $deadline = $order->WithdrawalDeadline();
        $confirmed = strtotime((string) $this->getField('ConfirmedAt'));
        $inTime = !$deadline instanceof DBDatetime || $confirmed <= $deadline->getTimestamp();
        $this->setField('WithinWindow', $inTime ? 1 : 0);
        $this->setField('DeadlineAt', $deadline?->getValue());
    }

    private function orderLink(): DBHTMLText|string
    {
        $order = $this->LinkedOrder();
        if (!$order) {
            return _t(self::class . '.OrderNone', 'Not found');
        }
        $link = OrdersAdmin::singleton()->getCMSEditLinkForManagedDataObject($order);
        /** @var DBHTMLText $html */
        $html = DBField::create_field('HTMLFragment', sprintf(
            '<a href="%s">%s</a>',
            Convert::raw2att((string) $link),
            Convert::raw2xml((string) $order->Reference)
        ));

        return $html;
    }

    private function periodExplanation(): string
    {
        if (!$this->LinkedOrder() || !$this->getField('DeadlineAt')) {
            return $this->getPeriodSummary();
        }

        return $this->getPeriodSummary() . ' (' . _t(
            self::class . '.PeriodLastDay',
            'last day: {date}',
            ['date' => (string) $this->dbObject('DeadlineAt')->Date()]
        ) . ')';
    }

    private function sourceExplanation(): string
    {
        if ($this->getField('Suspect')) {
            return _t(
                self::class . '.SourceSuspect',
                'Start page. The hidden spam field was filled in, so no copy was emailed. Check if this is a customer.'
            );
        }

        return $this->getField('Source') === self::SOURCE_START
            ? _t(
                self::class . '.SourceStart',
                'Start page. Anybody who knows the order number and the email address can fill that in.'
            )
            : _t(self::class . '.SourceOrder', 'The page of the order itself');
    }
}
