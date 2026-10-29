# Email requisition progress

## Open the module

Requisition History → an email requisition → **View Progress**. The editor and print screen also link to progress. The history button shows handed-over / active account counts. A company-scoped read-only view is available to signed-in users; only company/super administrators can submit progress changes.

## Workflow

1. Pending → In Progress: choose the responsible IT person from that company.
2. In Progress → Created: select a beneficiary, link the actual account from Email Info, and record its creation date.
3. Created → Handed Over: record the handover date.
4. Blocked or Cancelled require a reason. Cancelled requests can reopen as Pending. A blocked request resumes through In Progress.

The account directory remains `email_info`; this feature tracks fulfillment, not mailbox provisioning or email delivery. It does not send messages or copy mailbox passwords into a requisition.

Created accounts must belong to the same company and, when their employee ID is present, the chosen beneficiary. A directory account cannot link to multiple request items. Creation/handover dates cannot be in the future; handover cannot precede creation. Completed account links cannot be replaced.

## Data and upgrades

```sh
php tools/maintenance/setup_email_progress.php
```

The setup adds one nullable `email_requisition_items.fulfillment_details` JSON-text field and initializes missing child rows for legacy single-account requests. Existing requests remain Pending; accounts are never guessed as completed from similar email strings. No new table is required.

Current progress contains status, responsible person, beneficiary, linked Email Info ID, actual address, dates, note and updater metadata. Before/after snapshots append to existing `user_logs` with action `Email Progress`. Latest 100 events are displayed. No passwords are selected from Email Info or written into events.

The overall status derives from account rows. One handed-over account out of several is Partially Completed; all active accounts handed over is Completed. Cancelled items are shown separately and excluded from the active completion denominator. Counts and history refresh every 10 seconds while the page is visible and no update dialog is open. Failed refreshes retain prior data.

Row/version tokens, company checks, CSRF and transactions protect updates. The email editor retains existing item IDs, blocks renaming created requests, blocks removing rows that have progress, and prevents moving an in-progress requisition to another company. Historical records are not rewritten on print.

## Validation

- `php tests/email_request_items.php`: row normalization and validation.
- `php tests/email_request_items_integration.php`: persistent item IDs and requisition isolation (rollback fixtures).
- `php tests/email_progress_integration.php`: transitions, partial completion, account ownership, audit, role/company/stale-update protection, edit safeguards and password exclusion (rollback fixtures).
- `node tests/email_progress_ui.cjs`: synthetic browser form, status fields, live refresh, history and mobile checks; no real submissions.
