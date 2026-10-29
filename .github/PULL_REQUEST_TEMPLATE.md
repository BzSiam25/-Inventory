## Problem and resulting behavior

Describe the concrete issue and what users will see after this change.

## Validation

List the checks actually run and their results. Note any checks not run and why.

## Database and deployment

Describe schema changes, data migrations, compatibility and rollback considerations, or state that none are needed. Keep destructive maintenance separate from routine deployment.

## Review checklist

- [ ] Company access, roles and CSRF checks are preserved where applicable.
- [ ] No credentials, employee exports, invoices or runtime uploads are included.
- [ ] Documentation reflects changed behavior and operational steps.
- [ ] Return-stock changes do not mutate regular procurement balances.
