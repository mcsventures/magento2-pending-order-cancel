# Changelog

## 1.0.1 - 2027-01-02
- Fixed: a very long lifetime such as 9999999999 minutes made the search fail, so no order was canceled for any payment method.

## 1.0.0 - 2026-12-16
- First release.
- Cron job that cancels unpaid orders in state `pending_payment` (and optionally `new`) once they are older than a lifetime you set. Runs every 5 minutes by default; every 1, 10, 15 or 30 minutes can be chosen.
- Default lifetime (60 minutes) plus optional lifetimes per payment method (`hosted_pro=30`, one per line).
- Payment methods that are never canceled. Check / money order, bank transfer, cash on delivery, purchase order and the free method are excluded by default.
- Every cancel goes through `Magento\Sales\Api\OrderManagementInterface::cancel()`, so stock and MSI reservations are released the same way as a cancel in the admin, and an order comment records the reason.
- Never cancels an order with an invoice, any payment transaction, or a paid amount, and skips orders updated in the last 2 minutes.
- Up to 50 orders per run (configurable, maximum 500), 120 second limit per run, and a lock so cron and CLI never run at the same time.
- Log table `mconnect_pending_order_cancel_log` and admin page Sales > Operations > Pending Order Cancel Log. Orders that fail once are not tried again.
- CLI command `bin/magento mconnect:pending:cancel` with `--dry-run` and `--limit`.
- Daily cron job that deletes log rows older than 90 days (configurable).
- Off by default.
