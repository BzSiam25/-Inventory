# Requisition integrity – Phase 3 (allocation table, employee links)

Phase 3 gives shared-asset allocation targets their own table and links requisition people to `employee_info`.

**Run Phase 1 first.** Phase 3 can run before or after Phase 2. Either way, the department text of older hybrid requisitions is copied into `requisition_allocations` before Phase 2's `--drop-header-columns` removes it.

## Run it

```
C:\xampp\mysql\bin\mysqldump -u root inventory_db > database\backups\before-phase3.sql
C:\xampp\php\php.exe tools\maintenance\requisition_integrity_phase3.php
C:\xampp\php\php.exe tools\maintenance\requisition_integrity_phase3.php --apply
```

Check the requisition pages (create, print, history, edit), then drop the old header columns:

```
C:\xampp\php\php.exe tools\maintenance\requisition_integrity_phase3.php --apply --drop-header-columns
```

Before dropping, the dropped values are archived to `database/backups/requisition-phase3-*.json`. The tool can be run again safely.

## `requisition_allocations`

There is one row per shared-asset target of a requisition. Position 0 is the main department / office card on the form, and later positions are the extra targets.

| Column | |
|---|---|
| `requisition_id` | FK → `product_requisition` (CASCADE on delete and rename) |
| `position` | 0 = main target; unique per requisition |
| `scope` | `department` or `office` |
| `company_code`, `department`, `section`, `location_room` | the target |
| `custodian_emp_id`, `custodian_name`, `custodian_designation` | as typed on the form |
| `custodian_ref` | FK → `employee_info.emp_id`, set when the custodian exists there (SET NULL on delete) |

Earlier, these values sat on `product_requisition`, with these problems:

- Extra targets were one comma-joined text field.
- The section and location typed for extra targets were never saved.
- Phase 2's interim `allocation_*` columns are also replaced.

`--drop-header-columns` removes `location_room`, `allocation_scope`, `custodian_emp_id`, `custodian_name`, `custodian_designation`, `allocation_department`, `allocation_section` and `allocation_extra_targets`.

Pages keep reading the old field names. `product_requisition_summary_sql()` and `fetch_product_requisition()` derive them from position 0, with extra targets as one label list. The print page did not change.

Requisitions saved before the table existed are copied over automatically the first time a requisition page loads. The tool does the same and reports any department / hybrid requisition whose department name was already lost.

## Employee links

`requisition_beneficiaries.employee_ref` and `requisition_allocations.custodian_ref` point to `employee_info.emp_id` (`ON DELETE SET NULL`, `ON UPDATE CASCADE`). They are filled when the typed ID is a number that exists in `employee_info`. These stay unlinked:

- department rows (`DEPT`)
- new joiners who are not in the master list yet
- IDs that are not numbers

Name, designation, department and section are still stored as they were at requisition time. The link is for lookups and reports, not a replacement for that snapshot.

Links are set on create and edit (`link_requisition_employees()`). The update only sets links and never clears them. A user scoped to one company cannot see other companies' employees, so a missing match is not proof that a link is wrong.

## Not done (decided against)

- **Integer foreign keys instead of `requisition_id`:** Phase 1's `ON UPDATE CASCADE` already keeps child rows in step on renumbering. `requisition_number_aliases` is still needed so old printed numbers resolve.
- **Email / service requisitions in the shared item tables:** large UI rewrite, left for a separate project.
