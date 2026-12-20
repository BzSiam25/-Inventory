# Company account module access

Super Admins can grant company accounts access to specific modules. Company Admins have **Manage Employees** and **Company Admins & Logs** for their office. They can delegate permitted modules to their own moderators. See the [reviewer matrix](FULL_DOCUMENTATION.md#15-assignments-and-approvals) for decisions that require a separate role.

Super Admins manage accounts in People & Access. Add or edit a company account,
choose its role and modules, then save. Dashboard stays available. Module grants
are stored as JSON in `admin.module_permissions`.
NULL preserves the existing role defaults until a Super Admin saves an explicit
selection. An empty array grants no optional modules. Super Admins retain full
access and their accounts cannot be changed through this company-account form.

config.php enforces the route policy before module page handling. Restricted
requests return HTTP 403, including POST requests, and sidebar items are removed
using the same registry. Permissions are read from the database on every request,
so changes apply without another login. Existing company scoping, page unlocks
and action-specific checks still apply. Explicit receiving grants authorize the
receiving invoice workflow for moderators without promoting their account role.
New PHP endpoints must be assigned in module_access.php; unknown routes are denied
for accounts with an explicit policy. Shared lookups specify the modules they serve.

Checks: tests/module_access.php, tests/module_access_http.cjs,
tests/company_access_ui.cjs and tests/requisition_invoices_integration.php.
Browser UI checks use test-results/company-access.html rendered locally; the HTTP
gate fixture lives under ignored test-results and uses fake permissions only.
