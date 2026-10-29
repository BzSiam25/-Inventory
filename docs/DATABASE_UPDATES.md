# Database updates

Always take a verified backup and test against a copy first. Commands run against the database selected by the application's configuration. Run them from the repository root with a PHP CLI that has PDO MySQL enabled.

## Additive module setup

```sh
php tools/maintenance/setup_vendor_receipts.php
php tools/maintenance/setup_internal_transfers.php
php tools/maintenance/setup_return_stock.php
php tools/maintenance/setup_email_progress.php
```

- Vendor setup creates receipt allocation storage used by multi-vendor receiving. See [vendor notes](../database/migrations/README_vendor_receipts.md).
- Internal transfer setup adds nullable event metadata to the existing transfer ledger. See [internal transfer notes](../database/migrations/README_internal_transfers.md).
- Return setup checks the transfer event metadata. New return workflows do not require a regular-stock row or a separate return table.

These commands should be repeatable. Do not run unrelated historical scripts from `tools/maintenance/` as part of a routine upgrade.

## Older installations with connected return stock

The previous implementation may have created `stock_in.returned_asset_id` rows and changed normal product balances. The field is now only a legacy migration marker.

1. Back up and inspect the affected installation.
2. Run `php tests/return_stock_detachment.php` against a disposable copy; its fixture changes roll back.
3. With explicit authorization for changing that database, run:

```sh
php tools/maintenance/detach_return_stock.php
```

The migration locks affected assets, archives exact linked stock-in/out rows in the asset's return JSON, removes only return-generated rows, and subtracts their currently available contribution from regular product/branch balances. It does not remove the asset, serials or transfer history. A repeat run reports zero migrated rows.

Do not rerun the old connected implementation after deploying this separation. Do not drop the legacy link field while older code or migration checks still reference it.

## Historical shared modules

Shared-assignment/transfer setup scripts remain in Git for older installations and tests. The standalone UI modules have been retired. Read their migration notes only when maintaining a system that used those features; they are not required to re-enable navigation.

Email progress adds one nullable field to existing email request items and uses existing user logs. Legacy single-account requests receive child rows only when absent; no account is automatically marked created. See [Email Progress](EMAIL_PROGRESS.md).
