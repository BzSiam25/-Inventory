# Contributing

## Workflow

1. Start from the latest `master` and create a focused branch, such as `codex/fix-stock-counts`.
2. Keep changes scoped to one behavior or related workflow. Avoid editing generated documents, local credentials or live data exports.
3. Follow `.editorconfig`; save PHP as UTF-8 without a BOM.
4. Run the relevant checks in [Testing](docs/TESTING.md). Use an isolated project copy and a schema-limited account for database and browser QA. Share pass, fail and blocked results with their prerequisites.
5. Open a pull request against `master`, describing the problem, resulting behavior, database impact and validation.

## Code and data conventions

- Use parameterized PDO queries for user input and escape values rendered in HTML.
- Enforce company scope and role checks on the server, including AJAX and POST handlers.
- Use CSRF validation, transactions, locking and stale-record checks for custody changes.
- Preserve device IDs, serials, procurement metadata and recorded user history during handovers.
- Keep regular procurement stock independent of returned-device custody.
- Reuse category/custom-field metadata rather than adding a table for each office or product.
- Make schema additions repeatable. Put destructive maintenance behind explicit operational approval; never run it merely by visiting a page.
- Keep pages compact and use the shared navy/blue palette, keyboard-accessible controls and reduced-motion support.

## Commit and review

Use a concrete message such as `fix: align stock cards with available device records`. Document migrations and test prerequisites. A CI pass covers only its configured checks; do not claim live deployment or production correctness from CI alone.

When a workflow changes, update the README, the relevant guide and the Unreleased changelog entry. For a test failure, record whether the application behavior, test expectation or fixture needed to change.

See [Security](SECURITY.md) for reporting a vulnerability without exposing records or credentials.
