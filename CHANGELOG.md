# Changelog

## Unreleased â€” 2026-10-29

### Added

- Same-office employee transfers and per-device recorded user history.
- Independent returned-device storage with available/repair states and reassignment.
- Multi-vendor requisition receiving, quantity allocation and invoice references.
- Live office metrics and consistent available-stock counts.
- Rollback integration tests and isolated browser checks for critical workflows.

### Changed

- Requisition beneficiary, department/office target and printed detail handling.
- Product View fields in employee-transfer tables and selectable category filters.
- Sidebar submenu layout, readable long labels and login navy/blue styling.
- Pending-device forms, receipt modal resizing and compact administrative layouts.
- All Table Data visibility and export counts while a device is held in return stock.

### Fixed

- Assigned or incomplete devices being included in available-stock cards.
- Recycle-bin actions affecting a current device with a reused tag; conflicting restores are blocked.
- Serial generation reusing numbers still present in archived records.
- Composer license metadata missing from strict validation.

### Repository hygiene

- Deployment-only credentials moved to environment/ignored local overrides.
- Runtime rows removed from baseline SQL dumps; employee spreadsheet excluded from the latest tree. Earlier Git history is unchanged.
- Setup, architecture, testing, security and contribution documentation aligned with implemented modules.

### Retired

- Standalone Assign Assets and View Assign Assets screens. Existing records and history are preserved; old URLs redirect to company inventory.

See Git history for earlier changes. These notes describe source changes, not an automatic deployment to every installation.
