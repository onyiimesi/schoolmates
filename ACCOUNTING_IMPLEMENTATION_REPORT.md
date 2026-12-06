# Accounting System – Implementation Report

## Overview

The accounting system was extended for two-campus operation while reusing the existing Laravel controllers, models, resources, routes and database tables wherever possible. The implementation adds a shared accounting-context resolver that enforces campus, period, term and session rules on the backend.

Key principles implemented:

- General accountants (no real campus assignment) can read across all campuses and must select a campus before period/term/session selection.
- Campus accountants are automatically scoped to their assigned campus.
- All accounting reads/writes are filtered by the currently selected campus, period, term and session where the underlying table supports it.
- Bank accounts are shared centrally; only general accountants can create/update/delete them.
- Chart-of-accounts and fees support a reserved `General` campus for shared records.
- General expense funds are tracked centrally and disbursed to campuses; campus spending is tracked separately to avoid double-counting.
- Access rules are enforced in middleware/controllers, not only in the UI.

## Reused Existing APIs (Extended, Not Duplicated)

| Area | Existing API | What changed |
|---|---|---|
| Period switching | `POST /academicperiod`, `GET /getacademicperiod`, `GET /getacademicsessions`, `GET/POST /current/academicperiod` | Uses the resolved campus. General accountants must pass `campus`; campus accountants are forced to their own campus. Current-period changes are scoped per campus. |
| Bank accounts | `GET/POST/PUT/DELETE /bank`, `GET /bank/{id}` | Shared list for all accounting users. Create/update/delete restricted to general accountants. |
| Chart of accounts | `GET/POST/PUT/DELETE /chartaccount`, `GET /chartaccount/{id}` | Campus create/visibility rules, `General` shared accounts, campus returned in the resource. |
| Fees | `GET/POST/PUT/DELETE /fee`, `GET /fee/{id}` | Campus + `General` visibility, campus forced for campus accountants, period/term/session stored and filtered. |
| Invoices | `GET/POST/PUT/DELETE /invoice`, `GET /invoice/{id}` | Campus scoping/filtering, period stored, student campus validation, general visibility, campus visibility. |
| Payments | `GET/POST/PUT/DELETE /payment`, `GET /payment/{id}` | Campus scoping, period stored, invoice/campus validation. |
| Expenses | `GET/POST/PUT/DELETE /expenses`, `GET /expenses/{id}` | Campus scoping, period stored, allocation-linked expenses (`fund_allocation_id`), allocation balance validation. |
| Reports | `GET /expectedincome`, `/receivedincome`, `/outstanding`, `/discount`, `/totalexpense`, `/accountbalance`, `/invoicereport/{term}/{session}`, `/expensesreport/{term}/{session}` | Campus/period/term/session filtering; general accountants aggregate when no campus is supplied; campus accountants are scoped. |
| Student records | `GET /student`, `GET /student/{id}`, `GET /studentbyclass/{class}`, `GET /student/{session}/{class}`, `GET /class` | General accountants can view across campuses/filter by campus and class; campus accountants are restricted. Student show/update/delete now enforce campus isolation. |
| Discounts | `GET /discount`, `POST /setupdiscount` | Campus/context scoping. |
| Vendors / fund transfers | Existing vendor and transfer-fund APIs | Retained for backward compatibility and protected by the accounting-role middleware. |

## New APIs

All new APIs are under the authenticated accounting area.

### Accounting Context

- `GET /accounting/context`
  - Returns role (`general_accountant` / `campus_accountant`), assigned campus, selectable campuses, current period/term/session, and a permission matrix.
  - This is the endpoint the frontend should call first to determine whether to show the campus selector before the period selector.

- `GET /accounting/classes?campus=...`
  - Returns classes for the selected campus for invoice creation.
  - General accountants must select a campus first.

- `GET /chartaccount/{chartaccount}/transactions`
  - Returns invoices, expenses and payments posted against a chart account.
  - A General account aggregates both campuses for the general accountant; a campus accountant only sees their assigned campus transactions.

### General Expenses and Fund Allocation

- `GET /accounting/general-expenses/summary`
- `GET /accounting/general-expenses/funds`
- `POST /accounting/general-expenses/funds`
- `GET /accounting/general-expenses/allocations`
- `POST /accounting/general-expenses/allocations`
- `GET /accounting/general-expenses/campus-expenses`
- `GET /accounting/general-expenses/report`

Rules:

- Only general accountants can receive central general-expense funds or disburse them to campuses.
- Allocations cannot exceed the remaining central balance for the same period/term/session.
- Campus expenses can be linked to an allocation through `fund_allocation_id`; they cannot exceed the allocation balance and cannot use an allocation from another campus/context.
- Central received funds, allocations, campus spending and remaining balances are reported separately so the same money is not counted twice.

### Bulk Invoice Generation

- `POST /invoice/bulk`
  - Raises invoices for every active student in a class, or for an explicit `student_ids` subset.
  - Existing invoices for the same student/term/session are skipped.
  - General accountants must select a campus; campus accountants are forced.

### Accounting Dashboards

- `GET /accounting/reports/dashboard`
- `GET /accounting/reports/campus-summary`

These return consolidated expected income, received income, outstanding, expenditure, account balance and general-expense totals, per campus where applicable.

## Database Changes

Migration `2026_12_06_000001_add_accounting_context_columns.php`:

- Adds nullable `period` and `created_by` to `invoices`, `fees`, `expenses`, `payments`.
- Ensures `chart_accounts` has `sch_id` and `campus` (the original migration was missing them).
- Ensures `banks` has `sch_id`.
- Adds nullable `fund_allocation_id` to `expenses`.

Migration `2026_12_06_000003_add_chart_account_id_to_accounting_transactions.php`:

- Adds nullable `chart_account_id` to `invoices`, `expenses` and `payments` so income/expenses can be posted against a chart account (including shared General accounts).

Migration `2026_12_06_000002_create_general_expense_tables.php`:

- Creates `general_expense_funds` (central receipts).
- Creates `general_expense_allocations` (disbursements to campuses with audit fields `allocated_by`, `allocated_at`).

Models added:

- `App\Models\GeneralExpenseFund`
- `App\Models\GeneralExpenseAllocation`

## Authorization and Campus Rules

New middleware: `accounting` (`App\Http\Middleware\EnsureAccountingAccess`).

Allowed designations:

- `1` Admin
- `2` Account
- `6` Superadmin

A user is treated as a **general accountant** when:

- They are a Superadmin, or
- Their campus value is empty, or
- Their campus value does not match a real campus belonging to their school (legacy general users often store the school name in this column).

This fallback applies only to accounting designations (`1`, `2`, `6`); non-accounting roles keep their legacy campus behaviour.

A user is treated as a **campus accountant** when they have a real school campus assigned. All accounting queries and writes are then forced to that campus.

Important backend checks:

- Campus accountants receive `403` when trying to create/manage banks.
- Campus accountants receive `403` when attempting to write to another campus.
- General accountants receive `422` when trying to select/switch periods without a campus.
- Student and invoice show/update/delete endpoints enforce campus isolation.
- General expenses/allocation write endpoints are restricted to general accountants.

## Campus `General` Convention

The reserved campus value `General` is used for records shared by both campuses:

- Chart of accounts: visible to every campus accountant and the general accountant.
- Fees: visible to every campus accountant and the general accountant.
- Invoices and expenses are always campus-specific; `General` is rejected for those writes.

## Tests

Added `tests/Feature/Accounting/AccountingAccessTest.php` covering:

- Shared bank visibility and general-only bank management.
- Chart-of-accounts campus isolation and shared General accounts.
- Fee campus isolation and shared General fees.
- Invoice listing isolation, general cross-campus visibility, and bulk class invoicing.
- General accountant campus requirement for period switching.
- General-expense receipt, campus allocation, campus spending, remaining balances and consolidated reporting.
- Student record campus isolation and general cross-campus access.
- Accounting classes campus requirement.

The full test suite passes:

```text
Tests: 16 passed (137 assertions)
```

Run with:

```bash
php artisan test
```

## Postman Deliverables

Located in `postman/`:

- `Schoolmates-Accounting-APIs.postman_collection.json`
- `Schoolmates-Accounting-APIs.postman_environment.json`

The collection is grouped as:

1. Authentication (prerequisite to obtain token)
2. Accounting Context & Period Switching
3. Bank Account Management
4. Chart of Accounts
5. General Expenses & Fund Allocation
6. Student Records
7. Fee Management
8. Invoice Generation and Management
9. Accounting Reports
10. Payments (Bank Transactions)
11. Additional Accounting (Existing)

Environment variables include:

- `baseUrl`, `token`
- `campus`, `campusA`, `campusB`
- `period`, `term`, `session`, `termEncoded`, `sessionEncoded`
- `class`, `studentId`, `bankId`, `chartAccountId`, `feeId`, `invoiceId`, `paymentId`, `expenseId`, `allocationId`, `fundId`

Update `baseUrl` to the API root (default `http://school_apis.test/api`) and paste the token from `POST /login` into `token`.

## Notes / Outstanding Items

- This repository is backend-only; the supplied screenshots were used to shape the API behaviour and response fields, but no frontend views were changed here.
- Existing numeric report endpoints keep `data` as a number for backward compatibility and add a `meta` object with resolved context. `accountbalance` was kept numeric in `data`.
- Legacy accounting rows created before the `period` column existed have `period = null`. Period-scoped reports will only include rows matching the selected period; backfilling historical `period` values may be desirable for schools with old data.
- Vendor management and legacy fund transfers were left in place and protected by the accounting-role middleware; they are not part of the new campus-allocation workflow.
- A production deployment should run `php artisan migrate` and clear config/route caches.
