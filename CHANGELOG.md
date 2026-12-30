# Changelog

## 1.0.1 - 2027-01-02
- Fixed: "Last scheduled email" on the Low Stock Digest page showed today's date even when the email had failed or nothing was low and no email was sent. It now shows the date of the last email that was really sent. After the update it says "not sent yet" until the next one goes out.

## 1.0.0 - 2026-12-19
- First release.
- Scheduled email listing every product below its Notify for Quantity Below threshold: daily, weekly (chosen day) or monthly (1st), at a chosen hour in the store time zone, once per period.
- Uses the same rules as the core Low Stock report: product threshold or config default, Manage Stock on, product types that have a quantity, enabled products only (configurable).
- Works with legacy stock (`cataloginventory_stock_item`) and with MSI: one row per source item, per-source thresholds from `inventory_low_stock_notification_configuration`, enabled sources only. Auto detected, or forced in the settings.
- CSV attachment (up to 5,000 rows, configurable) and an HTML table in the email (first 100 rows, configurable).
- Options: recipients (falls back to the General Contact email), sender identity, include disabled products, only items still in stock, skip the email when nothing is low.
- Admin page Reports > Products > Low Stock Digest with the current list, 50 rows per page, Download CSV and Send Digest Now.
- CLI `bin/magento mconnect:lowstock:send` with `--dry-run` and `--limit`.
- Errors are written to `var/log/low_stock_digest.log`. No database tables, no storefront code.
