# silvershop-suite/withdrawal

The right of withdrawal for [SilverShop](https://github.com/silvershop/silvershop-core): *herroepingsknop*,
*Widerrufsbutton*. Every customer can withdraw from a purchase online, also a guest who has no account and no link.

- **`/withdraw`, for everybody:** name, order number, email address, then one button that confirms.
- **A button per order,** with the last day, and in plain words why there is none.
- **A confirmation at once,** on screen and by email: what was stated, by whom, when.
- **The shop is told** by email, and all withdrawals are in the CMS under **Withdrawals**, also when no order was found.
- **The period** counted the way the EU does it, with weekends and holidays.

It works with core alone, in any theme, without JavaScript. Other modules of the suite are used when they are there.

> **This isn't legal advice.** The module gives you the technique and careful defaults. Whether your shop does what the
> law asks also depends on your terms, your products and your country. Let a lawyer check the texts and the settings.

## Installation

```bash
composer require silvershop-suite/withdrawal
```

Then run `dev/build?flush=all`. Needs PHP 8.3 or 8.4, Silverstripe CMS 6 and `silvershop/core` 6.2 or later.

**Then put the link in the footer of your site.** The law asks for a function that is easy to find during the whole
period; a button that only shows after ordering or after signing in isn't enough for a guest.

```html
<% include SilverShop\Withdrawal\Includes\WithdrawalFooterLink %>
```

Or write your own link, with `$WithdrawalStartLink` (`/withdraw`) and `$WithdrawalLabel` ("Withdraw from my purchase",
in Dutch "Mijn aankoop ongedaan maken"). Both work in every template.

Check where the email to the shop goes: the contact address of `silvershop-suite/store-profile`, without that module
Silverstripe's `Email.admin_email`, or your own choice:

```yaml
SilverShop\Withdrawal\Email\WithdrawalShopEmail:
  to_email: 'returns@example.com'
  locale: 'nl_NL'   # empty = the language the customer used
```

## The start page

1. **`/withdraw`** asks for name, order number, email address and, if the customer wants, a reason. The order number is
   free text: who can't find it describes the order.
2. **`/withdraw/confirm`** shows what was filled in, and has one button: "Confirm withdrawal".
3. **`/withdraw/done`** shows what was received and when. It says "a copy has been emailed" only when that is so.

When order number and email address belong together, the withdrawal is linked to the order. All others are kept too: the
shop gets the same email, looks for the order, and links it in the CMS. So a typing mistake never loses a withdrawal.
The start page never closes. It also takes late withdrawals; the shop judges them.

### Against abuse

Anybody can fill in this page, with any address. So:

| Somebody wants to | What happens |
|---|---|
| **find out which orders exist** | Page, status code and email are the same with and without an order, and only have what the visitor typed. |
| **withdraw somebody else's order** | That takes the number *and* the email address. The owner of that address gets the email at once ("Didn't send this yourself?"). The order itself isn't changed, also not with `cancel_order_on_withdrawal`; the shop sees that it came from the start page, and can reject it. |
| **fill somebody's mailbox** | At most 5 emails per address per day and 10 per visitor per hour. |
| **send advertising through the shop** | Links in the email don't work, and the subject has nothing the visitor typed. |
| **flood the shop** | At most 30 emails an hour; the last one says so. A visitor can send 50 withdrawals an hour. |

A real customer isn't turned away: above a limit the withdrawal is still kept, only without that email, and the page says
so. Only the 51st in an hour from one connection is refused, with the shop's email address as another way. A filled-in
hidden spam field doesn't throw anything away either, because a browser can fill it in: no email to the customer, but the
shop gets it, marked.

The limits are settings (`WithdrawalLimits`, see `_config/withdrawal.yml`). IP addresses aren't stored, only a hash in the
cache until the limit ends. Behind a proxy, tell Silverstripe its address (`SS_TRUSTED_PROXY_IPS`), or all visitors count
as one.

## The button of an order

Include it where `$Order` is available, such as the thank-you page and the order in the account:

```html
<% include SilverShop\Withdrawal\Includes\WithdrawalButton %>
```

It opens the order's own page, `withdraw/{ID}`, with the products and a form in which name and email address are already
filled in. A guest can open that page with the personal link of `silvershop-suite/order-confirmation`, or in the browser
that placed the order; a customer also after signing in. Any other visitor comes out on the start page.

| Order | What shows |
|---|---|
| not received yet, or within the period | button, with the last day when that is certain |
| some products excluded | button, and the reason per product |
| period over | the day it ended, and a link to the start page |
| all products excluded | the reason per product |
| withdrawn, cancelled | what happened, and when |
| refunded completely | that it is refunded |
| business order: a VAT number was given | that the right is for consumers. Not for a number that the EU's register doesn't know, or for only a company name |

### As data, for your own template or email

`$Order.WithdrawalInfo` has everything without markup:

```html
<% with $Order.WithdrawalInfo %>
    <h3>$Label</h3>
    <% loop $Lines %><p>$Text</p><% end_loop %>
    <% if $Link %><a href="$Link">$LinkTitle</a><% end_if %>
<% end_with %>
```

It also has `Name`, `State`, `CanWithdraw`, `LastDay` and `ExemptItems`. Links are full addresses, so they work in an email.
Separately on the order: `CanWithdraw`, `WithdrawalState`, `WithdrawalText`, `WithdrawalLink`, `WithdrawalLastDay`,
`WithdrawableItems`, `WithdrawalExemptItems` (each with `WithdrawalExemptReasonText`), `HasConfirmedWithdrawal`.

## The period

Counted as in [Regulation 1182/71](https://eur-lex.europa.eu/eli/reg/1971/1182/oj): the day itself doesn't count, the last
day counts until midnight, and a last day on a Saturday, Sunday or holiday moves to the next working day.

| What is known | The button closes after |
|---|---|
| date of receipt | 14 days |
| only the date of sending | 28 days: 14 for the parcel and 14 for the customer. Not shown as "the last day", because it is a guess |
| neither | it stays open |
| services and downloads (`default_basis: 'placed'`) | 14 days after ordering |

- Received on Thursday 10 December 2026: until the end of Thursday 24 December.
- Received on Friday 11 December 2026: day 14 is Christmas Day, then a Saturday and a Sunday, so until the end of Monday
  28 December.
- Received on Friday 12 March 2027: day 14 is Good Friday, so until the end of Tuesday 30 March, after Easter Monday.

**Received** is the date on the order's *Withdrawal* tab in the CMS (the last parcel), or the moment it was picked up
(`click-and-collect`). **Sent** is the latest of the sending date (`order-admin` fills it in), "out for delivery"
(`delivery-scheduling`), and the moment core's own history says the order became "Sent" (core 6.3 and later). When the
shop takes "Sent" back, it no longer counts.

**Holidays** are a list in the settings: those of the Netherlands, Belgium, Luxembourg, Germany, Austria, France, Italy and
Spain together, for every shop. So the period is sometimes a day longer than needed. Add your own country, or leave a day
out:

```yaml
SilverShop\Withdrawal\Period\WithdrawalPeriod:
  timezone: 'Europe/Amsterdam'   # when the server runs in another time zone
  fixed_holidays:
    '06-10': true                # Portugal
    '10-26': false               # Austria
  single_holidays:
    '2027-05-03': true           # one year only

SilverShop\Withdrawal\Extension\OrderWithdrawalExtension:
  cooling_off_days: 30           # a shop may give more than 14
  assumed_transit_days: 14
  auto_close_without_delivery: true
```

## Excluded products

The law excludes some products, such as goods made to the customer's own wishes and goods that go off quickly. What was
true when the order was placed is kept on the order line, so a later change of the product changes nothing for the
customer.

- **By hand:** tick "No right of withdrawal" on a product or variation and fill in why; the customer sees that text. A
  tick on a product counts for all its variations.
- **Engraving** (`silvershop-suite/personalisation`): excluded when the customer typed a text of their own.
- **Only chosen from a list,** or **made to order** (`silvershop-suite/product-status`): *not* excluded. Producing
  something after the order doesn't by itself take the right away. If you are sure that it does for your products:

```yaml
SilverShop\Withdrawal\Extension\OrderItemExemptionExtension:
  personalised_choice: true
  made_to_order: true
```

- **Your own rule,** in an extension on `SilverShop\Model\OrderItem`:

```php
public function updateWithdrawable(bool &$withdrawable, string &$reason): void
{
    if ($this->getOwner()->IsFresh) {
        $withdrawable = false;
        $reason = 'Goes off quickly';
    }
}
```

## In the CMS

**Withdrawals** lists everything that came in, with status, order, whether it was in time, and whether the customer got a
copy. What the customer stated can't be changed. The shop can set the status (New, Refunded, Handled, Rejected), write a
note, and link an order when none was found. "Rejected" makes the withdrawal void and can then be deleted, for spam.

For who has access to *Withdrawals* or *Orders*. Nothing is deleted automatically: decide how long you keep it.

Paying back and changing the order is up to the shop. With `cancel_order_on_withdrawal: true` a withdrawal on the order's
own page also sets the order to "cancelled by the customer".

## Look

The pages show inside your site's own `Page.ss`. One small stylesheet (`client/css/withdrawal.css`) sets the width, the
fields and the list of details, and gives way to your own rules. Turn it off with
`SilverShop\Withdrawal\Control\WithdrawalController.include_css: false`, and then hide `.silvershop-withdrawal__extra` (the
spam field) yourself.

To change a template, copy it to the same path in your theme:

| Template in `SilverShop/Withdrawal/` | What |
|---|---|
| `Layout/WithdrawalStartPage` | the start page, all three steps |
| `Layout/WithdrawalPage` | the page of one order |
| `Includes/WithdrawalFooterLink`, `Includes/WithdrawalButton` | for your own templates |
| `Includes/WithdrawalReceived` | what was received, on both pages |
| `Includes/WithdrawalNotice` | a short text about the right, for your checkout; not shown by itself |
| `Form/Includes/WithdrawalBaseForm` | the forms |
| `Email/WithdrawalConfirmationEmail`, `Email/WithdrawalShopEmail` | the emails, each also with `Plain` |

The emails use core's shared header and footer. Texts are in English, Dutch, German, French, Italian and Spanish.

## Hooks

| On | Hook |
|---|---|
| `Order` | `updateWithdrawalReceivedAt(array &$moments)`, `updateWithdrawalSentAt(array &$moments)`: for a carrier that knows |
| `Order` | `updateWithdrawalBasis(string &$basis)`: `goods` or `placed` per order |
| `Order` | `updateWithdrawalBusiness(bool &$business)`, `updateWithdrawalState(string &$state)` |
| `OrderItem` | `updateWithdrawable(bool &$withdrawable, string &$reason)` |
| `WithdrawalController` | `updateStartForm(WithdrawalStartForm $form)` |

## Upgrading from 1.x

Run `dev/build?flush=all`. Links in emails that were already sent keep working.

- **The button closes** 28 days after sending when the date of receipt isn't known. Before, it never did. To keep that:
  `auto_close_without_delivery: false`.
- **No button** any more on cancelled, refunded, withdrawn and business orders. `CanWithdraw` is false for those.
- **The last day** counts until midnight and moves past weekends and holidays.
- **The shop gets an email** per withdrawal. Turn it off with `WithdrawalShopEmail.enabled: false`.
- **The form** also asks for the name.
- **A link that opens no order** goes to the start page; it was "not found".
- **The pages are inside your `Page.ss`.** Your own complete `SilverShop/Withdrawal/WithdrawalPage.ss` is still used, but
  several of its texts no longer exist and show in English. Better: start again from `Layout/WithdrawalPage.ss`. The same
  goes for your own copy of the button or the email.
- **`WithdrawalButton` has no styles of its own** and other class names (`silvershop-withdrawal-button`).
- **Engraved products** are excluded in new orders, and a tick on a product also counts for its variations.
- **Withdrawals in the CMS** can only be seen by who has access to them.
- The emails come from the same sender as the other emails of the shop (core's `ShopEmailSender`), unless
  `ShopConfigExtension.email_from` is set.

## Not in this module (yet)

Paying back automatically, withdrawing a part of an order, the model withdrawal form as a PDF, a customer's consent to lose
the right for a download, and the notice in the checkout.

## Licence

BSD-3-Clause.

## Credits

Built and maintained by **Remy Vaartjes** (<remy@xd.nl>), part of the **SilverShop-Suite**.
