# Student grade visibility Phase C: Admin management

2026-11-26. **Local code complete; not operationally activated.** This continues the approved A/B1/B2 foundation, including the B2 Supervisor boundary correction. No Phase D, school-data changes, operational migrations, environment edits, commit, push or deployment.

## Admin routes and authorization

Sidebar: **الإدارة الأكاديمية > إدارة حجب العلامات**. It is available to every type-2 Admin, independent of legacy permission names or role records.

| Method / path | Name suffix under `admin.student_grade_restrictions.` | Purpose |
| --- | --- | --- |
| GET `/SMT/admin/student-grade-restrictions` | `index` | Paginated identity search and state management. |
| GET `/SMT/admin/student-grade-restrictions/sections` | `sections` | Validated class/year section options; omitted year means globally current year. |
| POST `/SMT/admin/student-grade-restrictions` | `update` | Explicit individual/bulk block or unblock through the Phase A service. |
| GET `/SMT/admin/student-grade-restrictions/{studentId}/history` | `history` | Read-only individual audit history. |

All four inherit `web`, `auth`, `roleadmin`. Controller middleware additionally requires a persisted Web-guard type-2 account and checks its current type in `users` on **every endpoint**, including reads. Deleted/demoted accounts cannot use stale session/model roles. The service still rechecks/locks the persisted actor inside each write transaction. No caller-supplied actor, permission label or hidden link grants access.

Guests retain the existing login redirect / JSON 401 contract. Wrong roles receive the existing role redirect or 403; persisted eligibility failures are 403. POST remains under normal CSRF middleware, with no exception. Successful management responses are private/no-store. No mobile/API, Supervisor, report-card or certificate routes changed.

## UI and data behavior

- Arabic RTL Admin V2 page, existing shell/components, scoped assets and a single confirmation modal. Responsive filters/table-to-cards styling is implemented; graphical acceptance remains pending.
- Search first/last Arabic or English names, multiple name words, `public_record_number`, or exact internal student ID. Wildcards are escaped. Search is identity-based, not `operational()` or enrollment-required: archived and currently unenrolled students remain searchable.
- Optional year/class/section filters use `room_student` joined to matching `rooms.year_id`. Class-only filtering uses the active year. Historical/future enrollment is not silently substituted for current context; a different year must be explicitly selected. Sections are never preloaded across classes. Class/year changes clear an incompatible section and selected students; request sequence checks ignore stale AJAX replies.
- Default page size 25, options 50/100/200. One Student row per permanent identity, despite duplicate enrollment projection rows. Multiple distinct displayed enrollment contexts are labeled, not resolved by an arbitrary `first()` or database reconciliation.
- Individual state, effective Student Web visibility, last modifier/date and audit link are shown. Global blocking is explicitly separate and overrides individual unblocking. There is **no global configuration editor**. The UI explains that restrictions belong to the account, including historical results; academic filters only help select students.
- Selection is explicit and current-page-only. Selected count and action availability update together; changing filters/pages clears selection. Individual and bulk actions require confirmation. No automatic “all matching students” mutation or cross-page selection is introduced.
- Audit pages display previous/new individual state, Admin identity, Damascus time and operation source. They are paginated at 25, read the existing event table and provide no mutation controls/endpoints. The main page's dates are also converted from application time to Asia/Damascus for display.

With missing/unreadable foundation storage, the page returns **503** with a localized explanation, unknown individual state and disabled controls; no table is created and no unavailable state is shown as unrestricted. POST failures return 503 without SQL/exception details or success. All three tables are checked for presence; malformed state queries/values and write failures remain failures rather than defaults. The current local school database still has **zero foundation tables**, so this is the expected pre-activation management state.

## Service, concurrency and audit contract

The controller performs no restriction INSERT/UPDATE/DELETE. It delegates only explicit IDs, desired boolean, displayed revision map and UUID to `StudentGradeRestrictionService::setForStudents()`, with fixed server-side source `admin.grade_visibility`. Existing mutation validation, actor checks, ordered locks, atomicity, audit insertion, no-op behavior and idempotent receipts are unchanged.

Added `managementStates(array $studentIds)`: a bounded internal read adapter using one joined SELECT and the existing `stateRow()` validator. It includes last-change metadata for the authorized Admin UI only. `state()`, Student decisions/DTOs, request-cache budgets and all existing writers retain their contracts. No new Student payload contains actor/audit metadata.

Each newly confirmed action gets a cryptographically generated UUID. The modal retains its exact ID/revision/UUID snapshot for uncertain-response retries, including a timeout after possible commit. Double submission is locked while in flight. Stale revision or incompatible UUID reuse returns **409**, never silently overwrites or auto-refreshes expected revisions. The employee must refresh/review. Validation is 422. Receipt replay confirms the original operation and reloads current states; it does not reapply an old restriction after a later Admin change.

AJAX POST -> success JSON/session flash -> reload of the same URL preserves search/filter/page context. No-op batches correctly report unchanged state, create only their existing receipt and do not fabricate audit transitions. The browser's Cancel/Refresh path after an uncertain response does not submit another action. Global blocking does not prevent authorized Admin changes, but those changes cannot override the global switch or ordinary result publication/ownership.

## Files added/modified in Phase C

1. `app/Http/Controllers/Admin/StudentGradeRestrictionController.php` (new).
2. `app/Services/StudentGradeRestrictionService.php` (additive management reader only).
3. `routes/admin.php` (four protected routes).
4. `resources/views/admin/components/sidebar.blade.php` (one navigation entry).
5. `resources/views/admin/student_grade_restrictions/index.blade.php` (new).
6. `resources/views/admin/student_grade_restrictions/history.blade.php` (new).
7. `resources/lang/ar/student_grade_visibility.php` (new).
8. `public/assets/admin/css/student-grade-restrictions.css` (new).
9. `public/assets/admin/js/student-grade-restrictions.js` (new).
10. `tests/Feature/StudentGradeRestrictionAdminTest.php` (new).
11. `tests/Integration/student-grade-restrictions-admin-mariadb.php` (new).
12. `tests/Frontend/student-grade-restrictions.test.js` (new).
13. This report (new).

All other unfinished A/B1/B2 work, existing reports and unrelated working-tree changes are preserved. No migration, environment, calculation, publication, assignment, transfer, finance or API implementation changed.

## Verification evidence

PHP 7.4.33 / Laravel 7.30.6 / MariaDB 10.4.32. All mutation fixtures and fault injection used SQLite memory or new owned random disposable MariaDB databases, not `aladham_oct`. Test storage, compiled views and process-only configuration stayed under nonce-named temporary roots.

| Verification | Result |
| --- | --- |
| Phase C real HTTP routes + real Admin V2 shell | **11 tests / 267 assertions, PASS** on MariaDB; final DB `aladham_grade_visibility_test_9c57eb656542e9e4`. |
| Existing A+B1/B2 MariaDB HTTP privacy regressions | **17 tests / 514 assertions, PASS**, DB `aladham_grade_visibility_test_0d2eb1cd734e79c9`. |
| Existing foundation MariaDB migration/service/concurrency regressions | **14 tests / 178 assertions, PASS**, DB `aladham_grade_visibility_test_d714940a16860637`. |
| Combined relevant isolated regressions, including Phase C and Supervisor authorization | **334 tests / 9,954 assertions**, no failures/errors; **3 documented skips**. |
| Frontend Node VM/pure-function checks | PASS: 1,000 distinct UUIDs, explicit selection and 200 limit, modal-trigger wiring, CSRF header, duplicate-click lock, identical retry payload, conflict refresh, filter-selection reset and out-of-order section responses. |
| PHP/JS syntax, four Admin Blades compiled/linted in isolated storage | PASS. |
| UTF-8/no BOM, added-line/new-file whitespace and `git diff --check` | PASS. |

The broad-suite skips are two MariaDB-specific foundation cases (separately passed above) and the opt-in large-media disk test. Gradebook, publication, transfers/visits, Student historical visibility, follow-ups, uploads, timetable, role/login navigation and Teacher/Admin regressions remain included. Existing coarse/legacy limitations are not represented as newly fixed features.

Phase C coverage includes all roles and endpoints, persisted role changes/deletion, name/number search, unenrolled identity search, year/class/section scoping and tampered filters, a 201-student rejection and successful explicit 200, unselected identities untouched, stale Admin revisions, changed-payload/actor UUID conflicts, retry after later unblocking, read-only audit pagination, CSRF rejection/acceptance, real Student published/unpublished result access after HTTP Admin changes, global precedence, broken/missing storage and SQL-triggered full rollback. Academic/account/enrollment/financial fixture snapshots remain unchanged. The Student result integration uses the real controller/result template with the unrelated Student shell isolated; existing B1 regressions independently cover the full shell.

Actual two-process row-lock concurrency remains verified by the existing MariaDB foundation worker suite; the new HTTP suite verifies the controller's stale-state/replay behavior, not simultaneous browser sessions.

Read performance baseline: **17 complete-page SELECT/metadata queries for 25 students, and 17 for 200** (real shared Admin layout included). The state batch itself is **one query**, with no per-student actor or enrollment query. Evidence in the fixture's `admin-query-baseline.json`.

Evidence root is recorded in `%TEMP%\aladham-grade-visibility-phase-c-root.txt`. Logs: `admin-mariadb-release.log`, `student-http-mariadb.log`, `foundation-mariadb.log`, `regressions.log`. Earlier fixture-only failures were a missing synthetic invoice table and an incorrect per-batch receipt-count assertion; neither required a business-logic change.

Operational checks used SELECT-only transactions. Sixteen before/after table counts and ordered-row fingerprints match across identity, enrollment, placements/history, grades/results/submissions, financial and Supervisor tables. No operational restriction table/migration was activated. `.env` and `.env.example` remain untouched.

## Pending browser acceptance and activation gate

**Browser inventory: no apps or browser sessions. No authenticated graphical acceptance is claimed.** HTTP assertions and simulated DOM interactions do not prove real Bootstrap rendering, responsive layout or native login.

In an approved isolated browser fixture with usable test login credentials:

1. Login as Admin, open the new Academic navigation item, search full Arabic name/school number and an unenrolled Student.
2. Filter active year/class/section, change class/year and confirm old sections/selections clear. Check empty sections and pagination.
3. Confirm one Student, then a multi-selection; inspect selected count, Arabic confirmation, POST/CSRF, success and unchanged URL context.
4. In two Admin sessions change the same displayed state; verify 409 forces refresh rather than overwriting. Simulate a lost response and verify retry uses the same UUID/body.
5. Open audit history and pagination. Check that unrelated Students, grades, publication and finance remain unchanged.
6. Login as the affected fixture Student: published current/history results disappear/reappear with the individual setting; global false still blocks after unblocking. Unpublished results never become visible. Verify Teacher/Admin Gradebook remains usable and other roles cannot call management URLs.
7. Check 320/390/768px and desktop: labels, card rows, touch targets, modal scrolling/actions, focus, no clipped controls/overflow, no console/AJAX errors.

The current unit fixtures use `actingAs`, not operational account/password changes. Do not use real students as write tests. Disposable fixture databases are retained for inspection; no operational database or uploaded file cleanup was performed.

**Next steps, approval required:** review this implementation and complete isolated browser acceptance. Then use the existing B2 backup/restore and exact-schema activation/rollback runbook, checking all three physical tables plus migration registration, under verified global blocking. Only the separately approved explicit Phase A migration path may be applied; do not blanket-migrate. Refresh route/config/view caches in the approved target runtime as needed and verify actual HTTP behavior before restoring global visibility. These steps were not executed.

The documented legacy mobile/Parent API authentication/individual-policy gap, external push delivery, report-release inconsistencies and missing enabled certificate views remain separate risks. The page explicitly limits its promise to Student Web results. No Phase D, API remediation, report-card issuance change or operational activation is included.

**Phase C implementation complete; browser acceptance and final activation remain pending explicit approval. Stop here.**
