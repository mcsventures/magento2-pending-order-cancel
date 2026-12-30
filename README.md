# Magento 2 Pending Order Cancel

Free Magento 2 module from M-Connect Media. It cancels unpaid orders that stay in Pending Payment after the customer leaves the payment page, on a schedule of a few minutes and with a lifetime you set per payment method, so the stock those orders hold goes back on sale.

- Product page: [mconnectmedia.com/magento-2-pending-order-cancel.html](https://www.mconnectmedia.com/magento-2-pending-order-cancel.html)
- Background and manual checks: [Magento pending payment orders that never get paid](https://www.mconnectmedia.com/blog/magento-pending-payment-orders/)

## The problem

With redirect and card payment methods, Magento creates the order before the customer pays. If the customer closes the payment page, the order stays in the Pending Payment state and keeps its stock. On a busy sale day, or during a card-testing attack, these orders can hold the last units of a product while real customers see it as out of stock.

Magento has a setting for this: Stores > Configuration > Sales > Sales > Orders Cron Settings > Pending Payment Order Lifetime (minutes), default 480. The job behind it, `sales_clean_orders`, runs once an hour at minute 0. A lifetime of 15 minutes therefore turns into anything from 15 to 75 minutes, as described in [magento/magento2 issue #37878](https://github.com/magento/magento2/issues/37878). The same lifetime applies to every payment method, the age is counted from the last update of the order, and there is no record of what was canceled.

## What this module does

- A cron job, every 5 minutes by default (1, 10, 15 or 30 can be chosen), looks for unpaid orders in the state `pending_payment`. The state `new` (status Pending) can be added too.
- An order is canceled when it was created longer ago than its lifetime: 60 minutes by default, or the value you set for its payment method, for example `hosted_pro=30`.
- Orders paid with an excluded method are never touched. By default these are Check / Money order, Bank Transfer Payment, Cash On Delivery, Purchase Order and No Payment Information Required (`free`).
- It never cancels an order that has an invoice, any row in `sales_payment_transaction`, or a paid amount above zero. It also leaves orders alone that were updated in the last 2 minutes, in case a payment callback is arriving.
- Each cancel goes through `Magento\Sales\Api\OrderManagementInterface::cancel()`, the same service the admin uses, so Magento releases the stock (CatalogInventory, or MSI reservations on stores that use Inventory Management). Magento's own `Order::canCancel()` check still applies.
- After the cancel it adds an order comment such as "Canceled by Pending Order Cancel: no payment after 60 minutes (payment method: hosted_pro)." The comment is not shown on the storefront and no email goes to the customer.
- At most 50 orders per run (configurable up to 500), and each run stops after 120 seconds. A lock keeps two runs (cron and CLI) from working at the same time.
- Every cancel and every failure is stored in `mconnect_pending_order_cancel_log` and shown under **Sales > Operations > Pending Order Cancel Log**, with a link to each order. An order that fails once is logged as Failed and not tried again while that row exists. The daily cleanup deletes it after 90 days.
- `bin/magento mconnect:pending:cancel --dry-run` lists the orders the next run would cancel, without changing anything. It works while the module is still disabled.
- A daily cron job deletes log rows older than 90 days.

The module is **off by default**. Nothing is canceled until you set Enabled to Yes.

<!-- mcm-screenshots:start -->
## Video guide

[![Pending Order Cancel for Magento 2 video guide](docs/guide-poster.jpg)](docs/guide.mp4)

Click the image to watch the video guide (MP4).

## Screenshots

![Pending Order Cancel for Magento 2: Settings](docs/pending-order-cancel-settings.png)
*Settings* Choose how often to check, which order states count as unpaid, a default lifetime and a lifetime per payment method. Offline methods such as bank transfer and check are never canceled by default.

![Pending Order Cancel for Magento 2: Every cancel and failure is logged](docs/pending-order-cancel-log.png)
*Every cancel and failure is logged* Each row shows the order, payment method, its age and the lifetime it went over. An order Magento refused to cancel is marked Failed and left alone.

![Pending Order Cancel for Magento 2: The order after a cancel](docs/pending-order-cancel-order-comment.png)
*The order after a cancel* The order is canceled the normal Magento way, so the stock goes back. A comment explains why, and the customer is not notified.

![Pending Order Cancel for Magento 2: Unpaid orders in the orders grid](docs/pending-order-cancel-orders-grid.png)
*Unpaid orders in the orders grid* Orders stuck in Pending Payment sit next to real ones and hold their stock until someone cancels them by hand.

![Pending Order Cancel for Magento 2, step by step](docs/flow.gif)

<!-- mcm-screenshots:end -->

## What it does not do

- It does not switch off Magento's own `sales_clean_orders` job or change its lifetime. Both run. Keep the core lifetime longer than ours (the default 480 minutes is fine) so ours acts first.
- It does not void or refund anything at the payment provider. Orders with a payment transaction are skipped, so Magento always cancels offline.
- It does not email customers or admins, and it does not restore the cart for the customer.
- It does not touch orders in Processing, On Hold, Payment Review, Complete or Closed.
- Settings are global. There is no separate lifetime per store view; per payment method lifetimes cover most multi-store setups.
- Split sales databases (deprecated by Adobe since 2.4.2) are not supported.
- Nothing is sent to any outside server.

## Settings

Stores > Configuration > M-Connect Media > Pending Order Cancel. All settings are global (default scope).

| Setting | Config path | Default |
|---|---|---|
| Enabled | `mconnect_pending_order_cancel/general/enabled` | `0` |
| Check For Unpaid Orders | `mconnect_pending_order_cancel/general/cron_expr` | `*/5 * * * *` (every 5 minutes) |
| Order States To Cancel | `mconnect_pending_order_cancel/general/states` | `pending_payment` |
| Default Lifetime (Minutes) | `mconnect_pending_order_cancel/general/lifetime` | `60` |
| Lifetime Per Payment Method | `mconnect_pending_order_cancel/general/method_lifetimes` | empty |
| Never Cancel Orders Paid With | `mconnect_pending_order_cancel/general/excluded_methods` | `checkmo,banktransfer,cashondelivery,purchaseorder,free` |
| Maximum Orders Per Run | `mconnect_pending_order_cancel/general/batch_size` | `50` |
| Keep Log For (Days) | `mconnect_pending_order_cancel/log/retention_days` | `90` |

Lifetime rules go one per line as `payment_method_code=minutes`. The codes are shown in brackets in the Never Cancel list. Lines that do not match the format are ignored.

Only add the state `new` if you understand which payment methods use it on your store. Offline methods put orders in `new` while you wait for the money, which is why they are excluded by default.

## Requirements

| | |
|---|---|
| Magento | Open Source or Adobe Commerce 2.4.4 or later |
| Tested on | 2.4.8 and 2.4.9. The changes in 1.0.1: 2.4.8 only |
| PHP | 7.4 or later (any version your Magento release supports) |
| Modules | `Magento_Sales`, `Magento_Payment`, `Magento_Cron`, `Magento_Backend`, `Magento_Config`, `Magento_Store` |

Magento cron must run.

## Install with Composer

```bash
composer config repositories.magento2-pending-order-cancel vcs https://github.com/mcsventures/magento2-pending-order-cancel
composer require mconnect/module-pending-order-cancel:^1.0
bin/magento module:enable Mconnect_PendingOrderCancel
bin/magento setup:upgrade
bin/magento setup:di:compile        # production mode only
bin/magento cache:flush
```

## Install manually

Copy the repository contents to `app/code/Mconnect/PendingOrderCancel`, then run the same `bin/magento` commands as above.

## Check that it works

1. Confirm the module and its table:

```bash
bin/magento module:status Mconnect_PendingOrderCancel
mysql -e "SHOW CREATE TABLE mconnect_pending_order_cancel_log\G" your_database
```

2. See how many unpaid orders you have now (times are UTC):

```bash
mysql -e "SET time_zone = '+00:00'; SELECT o.increment_id, o.state, o.status, p.method, o.created_at FROM sales_order o JOIN sales_order_payment p ON p.parent_id = o.entity_id WHERE o.state = 'pending_payment' ORDER BY o.created_at" your_database
```

3. Preview what the module would cancel. This works before you enable it:

```bash
bin/magento mconnect:pending:cancel --dry-run
```

4. Set Enabled to Yes in the settings, then either wait for the cron job or run one batch by hand:

```bash
bin/magento mconnect:pending:cancel --limit=5
```

5. Open **Sales > Operations > Pending Order Cancel Log**, or query the table:

```bash
mysql -e "SELECT created_at, increment_id, payment_method, age_minutes, lifetime_minutes, result, message FROM mconnect_pending_order_cancel_log ORDER BY entity_id DESC LIMIT 10" your_database
```

Each canceled order shows the status Canceled and the module's comment in its history. Run summaries and errors go to `var/log/pending_order_cancel.log`. To see whether the cron job ran:

```bash
mysql -e "SELECT job_code, status, scheduled_at, finished_at FROM cron_schedule WHERE job_code = 'mconnect_pending_order_cancel' ORDER BY schedule_id DESC LIMIT 5" your_database
```

## Uninstall

```bash
bin/magento module:disable Mconnect_PendingOrderCancel
composer remove mconnect/module-pending-order-cancel
bin/magento setup:upgrade
bin/magento cache:flush
```

If the `mconnect_pending_order_cancel_log` table is still there afterwards and you do not need it, drop it with `DROP TABLE mconnect_pending_order_cancel_log;`. Canceled orders stay canceled.

## Need help with your store?

This module is free under the MIT license and comes without warranty. Report problems in [GitHub issues](https://github.com/mcsventures/magento2-pending-order-cancel/issues).

M-Connect Media builds and maintains Magento 2 stores and extensions. If unpaid orders pile up because a payment method keeps failing, or you want someone to look over checkout and payment code, see our [Magento code audit](https://www.mconnectmedia.com/magento-code-audit), our [Magento support services](https://www.mconnectmedia.com/magento-support-services) or [contact us](https://www.mconnectmedia.com/contact).

Need per store view lifetimes, a customer email before the cancel, or a cart restore? Our [Magento module development](https://www.mconnectmedia.com/magento-module-development) team can add that.

## More free extensions from M-Connect Media

- Payflow Guard: [GitHub](https://github.com/mcsventures/magento2-payflow-guard), [product page](https://www.mconnectmedia.com/magento-2-payflow-guard.html)
- Failed Payment Log: [GitHub](https://github.com/mcsventures/magento2-failed-payment-log), [product page](https://www.mconnectmedia.com/magento-2-failed-payment-log.html)
- Cron Watchdog: [GitHub](https://github.com/mcsventures/magento2-cron-watchdog), [product page](https://www.mconnectmedia.com/magento-2-cron-watchdog.html)
- Store Health Check: [GitHub](https://github.com/mcsventures/magento2-store-health-check), [product page](https://www.mconnectmedia.com/magento-2-store-health-check.html)
- Log & DB Cleaner: [GitHub](https://github.com/mcsventures/magento2-log-db-cleaner), [product page](https://www.mconnectmedia.com/magento-2-log-db-cleaner.html)
- Admin Login Alert: [GitHub](https://github.com/mcsventures/magento2-admin-login-alert), [product page](https://www.mconnectmedia.com/magento-2-admin-login-alert.html)

- Email Log: [GitHub](https://github.com/mcsventures/magento2-email-log) | [Product page](https://www.mconnectmedia.com/magento-2-email-log.html)

- CMS Revision History: [GitHub](https://github.com/mcsventures/magento2-cms-revision-history) | [Product page](https://www.mconnectmedia.com/magento-2-cms-revision-history.html)

- Low Stock Digest: [GitHub](https://github.com/mcsventures/magento2-low-stock-digest) | [Product page](https://www.mconnectmedia.com/magento-2-low-stock-digest.html)

- Guest Cart Guard: [GitHub](https://github.com/mcsventures/magento2-guest-cart-guard) | [Product page](https://www.mconnectmedia.com/magento-2-guest-cart-guard.html)

- Admin Action Log: [GitHub](https://github.com/mcsventures/magento2-admin-action-log) | [Product page](https://www.mconnectmedia.com/magento-2-admin-action-log.html)

- Admin Session Manager: [GitHub](https://github.com/mcsventures/magento2-admin-session-manager) | [Product page](https://www.mconnectmedia.com/magento-2-admin-session-manager.html)

- Category Mass Assign: [GitHub](https://github.com/mcsventures/magento2-category-mass-assign) | [Product page](https://www.mconnectmedia.com/magento-2-category-mass-assign.html)

- Order Fraud Hold: [GitHub](https://github.com/mcsventures/magento2-order-fraud-hold) | [Product page](https://www.mconnectmedia.com/magento-2-order-fraud-hold.html)

- Guest Coupon Limit: [GitHub](https://github.com/mcsventures/magento2-guest-coupon-limit) | [Product page](https://www.mconnectmedia.com/magento-2-guest-coupon-limit.html)

- Order Comment Author: [GitHub](https://github.com/mcsventures/magento2-order-comment-author) | [Product page](https://www.mconnectmedia.com/magento-2-order-comment-author.html)

- Group Minimum Order: [GitHub](https://github.com/mcsventures/magento2-group-minimum-order) | [Product page](https://www.mconnectmedia.com/magento-2-group-minimum-order.html)

- Salable Qty Fixer: [GitHub](https://github.com/mcsventures/magento2-salable-qty-fixer) | [Product page](https://www.mconnectmedia.com/magento-2-salable-qty-fixer.html)

- Promo Mass Actions: [GitHub](https://github.com/mcsventures/magento2-promo-mass-actions) | [Product page](https://www.mconnectmedia.com/magento-2-promo-mass-actions.html)

All our Magento 2 extensions: [https://www.mconnectmedia.com/magento-2-extensions.html](https://www.mconnectmedia.com/magento-2-extensions.html)

## License

MIT. See [LICENSE](LICENSE).
