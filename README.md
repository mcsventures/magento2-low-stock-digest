# Magento 2 Low Stock Digest

Free Magento 2 module from M-Connect Media. It emails you a list of the products that have dropped below their "Notify for Quantity Below" level, once a day, once a week or once a month, with a CSV file attached. It works with the classic stock tables and with Multi-Source Inventory (MSI).

- Product page: [mconnectmedia.com/magento-2-low-stock-digest.html](https://www.mconnectmedia.com/magento-2-low-stock-digest.html)
- Background and setup notes: [Magento low stock notification by email](https://www.mconnectmedia.com/blog/magento-low-stock-notification/)

## The problem

Magento has a setting called **Notify for Quantity Below** (Stores > Configuration > Catalog > Inventory > Product Stock Options, and per product under Advanced Inventory). Most store owners expect it to send an email. It does not. Magento uses the value only for the Reports > Products > Low Stock page and for an admin RSS feed. Nobody is told when a product runs low, so you find out when a customer cannot buy it.

This has been asked about since 2018 ([magento/magento2 issue #16868](https://github.com/magento/magento2/issues/16868)) and Magento 2.4.9 still has no low stock email.

## What this module does

- Builds the same list as the core Low Stock report: products whose quantity is below their own Notify for Quantity Below value, or below the config default when the product uses the default. Only products with Manage Stock on and product types that carry a quantity (simple, virtual, downloadable and so on) are included.
- **Without MSI** it reads `cataloginventory_stock_item`.
- **With MSI** (detected automatically) it reads `inventory_source_item` and lists one row per source, so you see "Warehouse East: 2 left" instead of a total. It uses the per-source Notify Quantity from `inventory_low_stock_notification_configuration` and falls back to the config default. Disabled sources are left out.
- Sends one email per period: daily, weekly on a day you pick, or monthly on the 1st, at the hour you choose in your store time zone. The email has a table of the first 100 items and a CSV file with up to 5,000 rows (both limits are settings).
- Leaves out disabled products unless you switch that on. Can leave out items that are already out of stock, so the list shows only what is about to run out.
- Sends nothing on days when no product is low (you can change that).
- Adds **Reports > Products > Low Stock Digest** to the admin: the current list, 50 rows per page, a **Download CSV** button and a **Send Digest Now** button (asks for confirmation first).
- Adds a command: `bin/magento mconnect:lowstock:send --dry-run` prints the list without sending anything.

The CSV columns are `sku, name, source_code, source_name, qty, notify_below, stock_status, product_status, product_id`. Text cells that start with `=`, `+`, `-` or `@` get a leading apostrophe, so a spreadsheet program does not run them as formulas.

<!-- mcm-screenshots:start -->
## Video guide

[![Low Stock Digest for Magento 2 video guide](docs/guide-poster.jpg)](docs/guide.mp4)

Click the image to watch the video guide (MP4).

## Screenshots

![Low Stock Digest for Magento 2: Products below their notify level](docs/low-stock-digest-page.png)
*Products below their notify level* Every product under its Notify for Quantity Below level, with the quantity left and stock status. Download the list as CSV or send the digest email right away.

![Low Stock Digest for Magento 2: Settings](docs/settings.png)
*Settings* Choose who gets the email, daily, weekly or monthly, the day and hour, and what goes in it, such as disabled products, out of stock items and a CSV file.

![Low Stock Digest for Magento 2: The level comes from your products](docs/product-notify-quantity.png)
*The level comes from your products* The digest uses the Notify for Quantity Below value you already set in a product's Advanced Inventory, or the store default, so there is nothing new to fill in.

![Low Stock Digest for Magento 2, step by step](docs/flow.gif)

<!-- mcm-screenshots:end -->

## What it does not do

- It is a digest, not an instant alert. A product that sells out at 10:00 shows up in the next scheduled email.
- It lists physical quantities, like the core report. It does not look at MSI salable quantity or reservations.
- Product name and status come from the default (All Store Views) values. A product disabled only on one store view still counts as enabled.
- It never changes stock, thresholds or products, and it never emails customers. For back in stock emails to customers, use Magento's Product Alerts.
- The cron job checks once an hour (at 5 minutes past). If cron does not run during the whole chosen day, that day's (or week's) email is skipped, not sent late. A send that fails is not retried until the next period either, so look in `var/log/low_stock_digest.log` when an email you expected is missing.
- Nothing is sent to any outside server. The email goes only to the addresses you set.

## Settings

Stores > Configuration > M-Connect Media > Low Stock Digest. All settings are global (default scope).

| Setting | Config path | Default |
|---|---|---|
| Enabled | `mconnect_low_stock_digest/general/enabled` | `1` |
| Send To (comma separated) | `mconnect_low_stock_digest/general/recipients` | empty, uses the General Contact email (`trans_email/ident_general/email`) |
| Email Sender | `mconnect_low_stock_digest/general/sender` | `general` |
| Frequency | `mconnect_low_stock_digest/schedule/frequency` | `D` (daily). `W` weekly, `M` monthly |
| Day of Week (weekly only) | `mconnect_low_stock_digest/schedule/weekday` | `1` (Monday). 0 is Sunday |
| Send at Hour | `mconnect_low_stock_digest/schedule/hour` | `8` (08:00 store time) |
| Stock Data | `mconnect_low_stock_digest/content/source_mode` | `auto`. Also `legacy` or `msi` |
| Include Disabled Products | `mconnect_low_stock_digest/content/include_disabled` | `0` |
| Only Items Still In Stock | `mconnect_low_stock_digest/content/only_in_stock` | `0` |
| Skip Email When Nothing Is Low | `mconnect_low_stock_digest/content/skip_empty` | `1` |
| Attach CSV | `mconnect_low_stock_digest/content/attach_csv` | `1` |
| Rows in Email Body | `mconnect_low_stock_digest/content/email_rows` | `100` |
| Maximum Rows in CSV | `mconnect_low_stock_digest/content/max_rows` | `5000` |

With Enabled set to No, the cron job sends nothing and the Send Digest Now button is hidden. The admin page and the `--dry-run` command still work, because they only read data.

The thresholds themselves stay in Magento: **Stores > Configuration > Catalog > Inventory > Product Stock Options > Notify for Quantity Below** for the default, the product's **Advanced Inventory** for one product, or the source's **Notify Quantity** on the product page when MSI is on.

The email template is "Low Stock Digest". You can load it in Marketing > Email Templates to read or copy it.

## Requirements

| | |
|---|---|
| Magento | Open Source or Adobe Commerce 2.4.4 or later |
| Tested on | 2.4.8 (no MSI) and 2.4.9 (with MSI). The changes in 1.0.1: 2.4.8 only |
| PHP | 7.4 or later (any version your Magento release supports) |
| Modules | `Magento_Catalog`, `Magento_CatalogInventory`, `Magento_Reports`, `Magento_Email`, `Magento_Cron`, `Magento_Eav`, `Magento_Backend`, `Magento_Config`, `Magento_Store`. MSI modules are used when present but not required |

Magento cron must run for the scheduled email. Magento must be able to send email.

## Install with Composer

```bash
composer config repositories.magento2-low-stock-digest vcs https://github.com/mcsventures/magento2-low-stock-digest
composer require mconnect/module-low-stock-digest:^1.0
bin/magento module:enable Mconnect_LowStockDigest
bin/magento setup:upgrade
bin/magento setup:di:compile        # production mode only
bin/magento cache:flush
```

## Install manually

Copy the repository contents to `app/code/Mconnect/LowStockDigest`, then run the same `bin/magento` commands as above.

## Check that it works

1. See what the module would send, without sending anything:

```bash
bin/magento module:status Mconnect_LowStockDigest
bin/magento mconnect:lowstock:send --dry-run
```

The first line tells you which stock data it reads (legacy or MSI) and the default threshold. Then you get a table and a count.

2. Compare it with the core report. Open **Reports > Products > Low Stock** and **Reports > Products > Low Stock Digest**. On a store without MSI, both list the same products.

3. If the list is empty, make one product low on purpose: open a test product, set Quantity to 1 and, under Advanced Inventory, untick "Use Config Settings" next to Notify for Quantity Below and enter 5. Save and run the dry run again.

4. Send it now:

```bash
bin/magento mconnect:lowstock:send
```

You get "Low stock digest sent to ..." and the email arrives with `low-stock-YYYY-MM-DD.csv` attached. Sent emails and errors are logged in `var/log/low_stock_digest.log`.

5. To check the schedule, look for the job in the cron table:

```bash
mysql -e "SELECT job_code, status, scheduled_at, executed_at FROM cron_schedule WHERE job_code = 'mconnect_low_stock_digest_send' ORDER BY schedule_id DESC LIMIT 5" your_database
mysql -e "SELECT flag_code, flag_data FROM flag WHERE flag_code = 'mconnect_low_stock_digest_last'" your_database
```

The `flag` row holds the last period the cron job has handled. It is saved before the email is sent, so it is also there when sending failed or when nothing was low. Delete that row to let the cron job send again today.

## Uninstall

```bash
bin/magento module:disable Mconnect_LowStockDigest
composer remove mconnect/module-low-stock-digest
bin/magento setup:upgrade
bin/magento cache:flush
```

The module creates no tables. You can remove its leftover flag rows with `DELETE FROM flag WHERE flag_code IN ('mconnect_low_stock_digest_last', 'mconnect_low_stock_digest_sent');`.

## Need help with your store?

This module is free under the MIT license and comes without warranty. Report problems in [GitHub issues](https://github.com/mcsventures/magento2-low-stock-digest/issues).

M-Connect Media builds and maintains Magento 2 stores and extensions. If your stock numbers look wrong, or you want someone to look after the store month to month, see our [Magento code audit](https://www.mconnectmedia.com/magento-code-audit), [Magento support plans](https://www.mconnectmedia.com/magento-support-services) or [contact us](https://www.mconnectmedia.com/contact).

Want the list sent to your supplier, split by source, or posted to Slack? Our [Magento module development](https://www.mconnectmedia.com/magento-module-development) team can build that on top of this module.

## More free extensions from M-Connect Media

- Payflow Guard: [GitHub](https://github.com/mcsventures/magento2-payflow-guard), [product page](https://www.mconnectmedia.com/magento-2-payflow-guard.html)
- Store Health Check: [GitHub](https://github.com/mcsventures/magento2-store-health-check), [product page](https://www.mconnectmedia.com/magento-2-store-health-check.html)
- Cron Watchdog: [GitHub](https://github.com/mcsventures/magento2-cron-watchdog), [product page](https://www.mconnectmedia.com/magento-2-cron-watchdog.html)
- Log & DB Cleaner: [GitHub](https://github.com/mcsventures/magento2-log-db-cleaner), [product page](https://www.mconnectmedia.com/magento-2-log-db-cleaner.html)
- Pending Order Cancel: [GitHub](https://github.com/mcsventures/magento2-pending-order-cancel), [product page](https://www.mconnectmedia.com/magento-2-pending-order-cancel.html)
- Email Log: [GitHub](https://github.com/mcsventures/magento2-email-log), [product page](https://www.mconnectmedia.com/magento-2-email-log.html)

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
