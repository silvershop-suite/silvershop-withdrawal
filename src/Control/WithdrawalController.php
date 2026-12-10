<?php

declare(strict_types=1);

namespace SilverShop\Withdrawal\Control;

use SilverShop\Cart\ShoppingCart;
use SilverShop\Extension\OrderManipulationExtension;
use SilverShop\Model\Order;
use SilverShop\Withdrawal\Form\WithdrawalConfirmForm;
use SilverShop\Withdrawal\Form\WithdrawalForm;
use SilverShop\Withdrawal\Form\WithdrawalStartForm;
use SilverShop\Withdrawal\Model\WithdrawalRequest;
use SilverShop\Withdrawal\Service\WithdrawalLimits;
use SilverShop\Withdrawal\Service\WithdrawalService;
use SilverShop\Withdrawal\View\WithdrawalTemplateProvider;
use SilverStripe\CMS\Controllers\ModelAsController;
use SilverStripe\CMS\Model\SiteTree;
use SilverStripe\Control\Controller;
use SilverStripe\Control\Director;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Control\Middleware\HTTPCacheControlMiddleware;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Model\ArrayData;
use SilverStripe\ORM\FieldType\DBDatetime;
use SilverStripe\Security\Security;
use SilverStripe\View\Requirements;

/**
 * The withdrawal pages, inside the site's own page.
 *
 * For everybody, without a link or an account:
 *  - `withdraw`          step 1: name, order number, email address
 *  - `withdraw/confirm`  step 2: what was filled in, and one button that confirms
 *  - `withdraw/done`     what was received, and when
 *
 * They never show anything of an order, and answer the same whether the order exists or not.
 *
 * For who can open the order (the guest's link, the browser that placed it, the customer's account):
 *  - `withdraw/{ID}?t={GuestToken}`               the order and the form with the confirm button
 *  - `withdraw/{ID}?t={GuestToken}&done={Token}`  what was received, and when
 */
class WithdrawalController extends Controller
{
    private static array $url_handlers = [
        'WithdrawalForm' => 'WithdrawalForm',
        'StartForm' => 'StartForm',
        'ConfirmForm' => 'ConfirmForm',
        'confirm' => 'confirm',
        'done' => 'done',
        '$ID!' => 'index',
        '' => 'index',
    ];

    private static array $allowed_actions = [
        'index',
        'confirm',
        'done',
        'WithdrawalForm',
        'StartForm',
        'ConfirmForm',
    ];

    /** Load the module's small stylesheet on its own pages. Turn off when the site styles them itself. */
    private static bool $include_css = true;

    /** Minutes that the steps of the start page remember what was filled in. */
    private static int $remember_minutes = 60;

    private const SESSION_STATEMENT = 'SilverShopWithdrawal.Statement';

    private const SESSION_RECEIVED = 'SilverShopWithdrawal.Received';

    public function Link($action = null): string
    {
        // From the root of the site, so a form also finds its way from withdraw/{ID} without a base tag.
        return Controller::join_links(Director::baseURL(), 'withdraw', $action);
    }

    /**
     * The start page, or the page of one order.
     */
    public function index(HTTPRequest $request): HTTPResponse
    {
        $id = (string) $request->param('ID');
        if ($id === '') {
            return $this->renderInSite('WithdrawalStartPage', [
                'Title' => WithdrawalTemplateProvider::label(),
                'StartForm' => $this->StartForm(),
                'IsUnknownLink' => $request->getVar('link') === 'unknown',
                'IsForgotten' => $request->getVar('link') === 'forgotten',
            ]);
        }
        if (!ctype_digit($id)) {
            return $this->httpError(404);
        }

        $order = $this->currentOrder();

        return $order instanceof Order ? $this->orderPage($order, $request) : $this->unknownLink();
    }

    /**
     * Step 2 of the start page.
     */
    public function confirm(HTTPRequest $request): HTTPResponse
    {
        $statement = $this->rememberedStatement();

        return $statement === null ? $this->forgotten() : $this->confirmPage($statement);
    }

    /**
     * The last page after the start page. From the visitor's own session, so there is no address that others can open.
     */
    public function done(HTTPRequest $request): HTTPResponse
    {
        $received = $this->recall(self::SESSION_RECEIVED);
        $withdrawalRequest = $received === null ? null : WithdrawalRequest::get()->byID((int) $received['ID']);
        if (!$withdrawalRequest instanceof WithdrawalRequest) {
            return $this->redirect($this->Link());
        }

        return $this->renderInSite('WithdrawalStartPage', [
            'Title' => _t(self::class . '.TitleComplete', 'Withdrawal received'),
            'IsComplete' => true,
            'WithdrawalRequest' => $withdrawalRequest,
        ]);
    }

    public function StartForm(): WithdrawalStartForm
    {
        $member = Security::getCurrentUser();
        $form = WithdrawalStartForm::create($this, 'StartForm', $this->rememberedStatement() ?? [
            'Name' => $member ? $member->getName() : '',
            'ContactEmail' => $member ? (string) $member->Email : '',
        ]);
        $this->extend('updateStartForm', $form);

        return $form;
    }

    public function ConfirmForm(): WithdrawalConfirmForm
    {
        $statement = $this->rememberedStatement();

        return WithdrawalConfirmForm::create($this, 'ConfirmForm', (string) ($statement['Key'] ?? ''));
    }

    public function WithdrawalForm(): WithdrawalForm
    {
        return WithdrawalForm::create($this, 'WithdrawalForm', $this->currentOrder());
    }

    /**
     * Step 1 is filled in. Remember it in the session and show step 2; nothing is kept or sent yet.
     *
     * @param array<string, mixed> $data
     */
    public function doStart(array $data, WithdrawalStartForm $form): HTTPResponse
    {
        $this->remember(self::SESSION_STATEMENT, [
            'Name' => $this->line($data['Name'] ?? ''),
            'OrderNumber' => $this->line($data['OrderNumber'] ?? ''),
            'ContactEmail' => $this->line($data['ContactEmail'] ?? ''),
            'Reason' => trim((string) ($data['Reason'] ?? '')),
            'Suspect' => trim((string) ($data[WithdrawalStartForm::SPAM_FIELD] ?? '')) !== '',
            'Key' => bin2hex(random_bytes(8)),
        ]);

        return $this->redirect($this->Link('confirm'));
    }

    /**
     * Step 2 is confirmed: this is the withdrawal.
     *
     * @param array<string, mixed> $data
     */
    public function doConfirm(array $data, WithdrawalConfirmForm $form): HTTPResponse
    {
        $statement = $this->rememberedStatement();
        if ($statement === null) {
            // Clicked twice: the first click did it.
            return $this->recall(self::SESSION_RECEIVED) === null
                ? $this->forgotten()
                : $this->redirect($this->Link('done'));
        }
        if (!hash_equals((string) $statement['Key'], (string) ($data['Key'] ?? ''))) {
            $form->sessionMessage(
                _t(self::class . '.Changed', 'These details were changed in another window. Check them once more.'),
                'warning'
            );

            return $this->redirect($this->Link('confirm'));
        }
        if (!WithdrawalLimits::create()->allowStatement($this->getRequest())) {
            return $this->confirmPage($statement, true);
        }

        $withdrawalRequest = WithdrawalService::create()->receiveFromStartPage(
            array_diff_key($statement, ['Key' => true, 'Time' => true]),
            $this->getRequest()
        );
        $this->getRequest()->getSession()->clear(self::SESSION_STATEMENT);
        $this->remember(self::SESSION_RECEIVED, ['ID' => (int) $withdrawalRequest->ID]);

        return $this->redirect($this->Link('done'));
    }

    /**
     * The confirm button on the order's own page. Checks again who it is and whether it is still possible; a second
     * click gives the first answer.
     *
     * @param array<string, mixed> $data
     */
    public function doWithdrawal(array $data, WithdrawalForm $form): HTTPResponse
    {
        $order = $this->resolveOrder((int) ($data['OrderID'] ?? 0), (string) ($data['Token'] ?? ''));
        if (!$order instanceof Order) {
            return $this->unknownLink();
        }

        $existing = $order->LatestWithdrawalRequest();
        if ($existing instanceof WithdrawalRequest && $existing->Source === WithdrawalRequest::SOURCE_ORDER) {
            return $this->redirect($this->completeLink($order, $existing));
        }
        if (!$order->CanWithdraw()) {
            // The page itself says why.
            return $this->redirect($order->WithdrawalLink());
        }

        $withdrawalRequest = WithdrawalService::create()->receiveForOrder($order, [
            'Name' => $this->line($data['Name'] ?? ''),
            'ContactEmail' => $this->line($data['ContactEmail'] ?? '') ?: (string) $order->getLatestEmail(),
            'ReasonCode' => $this->line($data['ReasonCode'] ?? ''),
            'Reason' => trim((string) ($data['Reason'] ?? '')),
        ]);

        return $this->redirect($this->completeLink($order, $withdrawalRequest));
    }

    protected function orderPage(Order $order, HTTPRequest $request): HTTPResponse
    {
        $done = (string) $request->getVar('done');
        $withdrawalRequest = $done === '' ? null : WithdrawalRequest::get()
            ->filter(['OrderID' => (int) $order->ID, 'Token' => $done])
            ->first();
        $isComplete = $withdrawalRequest instanceof WithdrawalRequest && $withdrawalRequest->IsOperative();

        return $this->renderPage([
            'Order' => $order,
            'WithdrawalRequest' => $isComplete ? $withdrawalRequest : null,
            'WithdrawalForm' => $isComplete ? null : $this->WithdrawalForm(),
            'WithdrawableItems' => $order->WithdrawableItems(),
            'IsComplete' => $isComplete,
            'Title' => $isComplete
                ? _t(self::class . '.TitleComplete', 'Withdrawal received')
                : WithdrawalTemplateProvider::label(),
        ]);
    }

    /**
     * @param array<string, mixed> $statement
     */
    protected function confirmPage(array $statement, bool $isRefused = false): HTTPResponse
    {
        $response = $this->renderInSite('WithdrawalStartPage', [
            'Title' => _t(self::class . '.TitleConfirm', 'Check and confirm'),
            'IsConfirm' => true,
            'IsRefused' => $isRefused,
            'Statement' => ArrayData::create($statement),
            'ConfirmForm' => $this->ConfirmForm(),
        ]);

        return $isRefused ? $response->setStatusCode(429) : $response;
    }

    /**
     * A link that opens no order for this visitor: a wrong token, an order of somebody else, or no order at all. The
     * answer is the same for all of them: the start page, where everybody can withdraw.
     */
    protected function unknownLink(): HTTPResponse
    {
        return $this->redirect($this->Link() . '?link=unknown');
    }

    protected function forgotten(): HTTPResponse
    {
        return $this->redirect($this->Link() . '?link=forgotten');
    }

    /** The order of this request: from the address, or from the form that was sent. */
    protected function currentOrder(): ?Order
    {
        $request = $this->getRequest();
        $id = (int) $request->param('ID');
        $token = (string) $request->getVar('t');
        if ($id === 0) {
            $id = (int) $request->postVar('OrderID');
            $token = (string) $request->postVar('Token');
        }

        return $this->resolveOrder($id, $token);
    }

    /**
     * The order, when this visitor may open it. Any one of: the guest's token of silvershop-suite/order-confirmation,
     * the orders placed in this browser session, the current cart, or the customer's own account. The same rules as
     * order-confirmation has.
     */
    protected function resolveOrder(int $id, string $token): ?Order
    {
        $order = $id === 0 ? null : Order::get()->byID($id);
        if (!$order instanceof Order) {
            return null;
        }

        $orderToken = $order->hasField('GuestToken') ? (string) $order->getField('GuestToken') : '';
        if ($token !== '' && $orderToken !== '' && hash_equals($orderToken, $token)) {
            return $order;
        }

        $sessionIds = OrderManipulationExtension::get_session_order_ids();
        if (is_array($sessionIds) && in_array($order->ID, $sessionIds)) {
            return $order;
        }

        $cart = ShoppingCart::curr();
        if ($cart instanceof Order && (int) $cart->ID === (int) $order->ID) {
            return $order;
        }

        $member = Security::getCurrentUser();
        if ($member && (int) $member->ID !== 0 && (int) $order->getField('MemberID') === (int) $member->ID) {
            return $order;
        }

        return null;
    }

    protected function completeLink(Order $order, WithdrawalRequest $withdrawalRequest): string
    {
        $link = $order->WithdrawalLink();
        $separator = str_contains($link, '?') ? '&' : '?';

        return $link . $separator . 'done=' . $withdrawalRequest->getField('Token');
    }

    /**
     * The page of one order.
     *
     * @param array<string, mixed> $data
     */
    protected function renderPage(array $data): HTTPResponse
    {
        return $this->renderInSite('WithdrawalPage', $data);
    }

    /**
     * Render `SilverShop/Withdrawal/Layout/{$template}.ss` inside the site's own Page.ss, the way Silverstripe does it
     * for its login page: with a page that exists only for this request. A complete page of the site itself
     * (`SilverShop/Withdrawal/{$template}.ss`) goes first; without any Page.ss there is a bare one.
     *
     * @param array<string, mixed> $data
     */
    protected function renderInSite(string $template, array $data): HTTPResponse
    {
        // Personal details: never in a cache, not in search engines, and the token stays on this site.
        HTTPCacheControlMiddleware::singleton()->disableCache(true);
        $response = $this->getResponse();
        $response->addHeader('Referrer-Policy', 'same-origin');
        if ($this->getRequest()->getURL() !== 'withdraw') {
            $response->addHeader('X-Robots-Tag', 'noindex');
        }

        $controller = $this->holder((string) $data['Title']);
        if ($controller->getResponse()->isFinished()) {
            // The site itself sends the visitor elsewhere, for example to a login for a closed site.
            return $controller->getResponse();
        }
        if (static::config()->get('include_css')) {
            Requirements::css('silvershop-suite/withdrawal: client/css/withdrawal.css');
        }

        $data['ShopContactEmail'] = WithdrawalTemplateProvider::contactEmail();
        // For a Page.ss that adds a hidden heading when the page has none: these pages have one.
        $data['HasContentH1'] = true;
        $html = $controller->customise($data)->renderWith([
            'SilverShop\\Withdrawal\\' . $template,
            'Page',
            'SilverShop\\Withdrawal\\WithdrawalBarePage',
        ]);

        return $response->setBody((string) $html);
    }

    protected function holder(string $title): Controller
    {
        $pageClass = (string) Security::config()->get('page_class');
        if ($pageClass === '' || !class_exists($pageClass)) {
            return $this;
        }

        /** @var SiteTree $page */
        $page = Injector::inst()->create($pageClass);
        $page->setField('Title', $title);
        $page->setField('URLSegment', 'withdraw');
        // Never the ID of a real page, and never the same: nothing can be cached for it.
        $page->setField('ID', -1 * random_int(1, 10000000));
        $page->setField('EnablePageCache', false);

        $controller = ModelAsController::controller_for($page);
        $controller->setRequest($this->getRequest());
        $controller->doInit();

        return $controller;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function rememberedStatement(): ?array
    {
        return $this->recall(self::SESSION_STATEMENT);
    }

    /**
     * @param array<string, mixed> $values
     */
    private function remember(string $key, array $values): void
    {
        $this->getRequest()->getSession()->set($key, $values + ['Time' => DBDatetime::now()->getTimestamp()]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function recall(string $key): ?array
    {
        $values = $this->getRequest()->getSession()->get($key);
        $seconds = 60 * (int) static::config()->get('remember_minutes');
        if (!is_array($values) || DBDatetime::now()->getTimestamp() - (int) ($values['Time'] ?? 0) > $seconds) {
            return null;
        }

        return $values;
    }

    /** One line of text: no line breaks or other control characters. */
    private function line(mixed $value): string
    {
        $text = mb_scrub(is_scalar($value) ? (string) $value : '');

        return trim((string) preg_replace('/[\p{Cc}\s]+/u', ' ', $text));
    }
}
