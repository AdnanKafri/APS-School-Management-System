# Student grade restrictions: current-year default and final verification

2026-11-26. **Implemented and verified locally; ready for manual Block/Unblock acceptance. No real-student restriction changes, migrations, environment edits, commit, push or deployment.**

## Root cause and correction

The previous controller started from all permanent Student identities. Its enrollment EXISTS predicate ran only when an optional year/class/section filter was supplied. Default listing and unfiltered searches consequently included historical-only, future-only and unenrolled students; the displayed enrollment labels used a different, current-year context.

The authoritative year source remains **`years.current_year = 1`**, read through `App\Year`, as used by the existing academic workflows. A small controller-local reader requires exactly one configured current year; it does not use calendar calculations, hardcoded IDs or latest-year ordering. Zero or multiple matches produce a localized **503** list with zero students and disabled actions, and a 503/empty section response. No fallback to all students or arbitrary year occurs.

The list now always requires a matching current-year `room_student` enrollment joined to a room with the same year. The same predicate applies to name/number search, class/section filters, pagination and totals. EXISTS avoids duplicate Student rows. The page's enrollment display loads all distinct current-year contexts in one batch; exact duplicate projection rows collapse for display, while different class/section contexts remain visible with the existing multiple-enrollment warning. Historical placements are neither used to guess current membership nor modified.

Removed year selection and its JavaScript dependency. Page size remains available beside Search/Reset; the current year appears unobtrusively above the list. Old/tampered `year_id` query parameters are ignored and omitted from generated pagination filters; they cannot select historical/future students or sections. Old-year or future section IDs fail current-context validation. Empty searches use a current-year-specific Arabic empty state. The old no-enrollment label is no longer rendered in normal results; an unexpected missing class/section display is explicitly identified as unreadable context rather than invented.

**Restriction scope is unchanged:** permanent Student identity, all relevant Student Web result years, existing global/publication/ownership rules. Audit history remains accessible for authorized Admins even for identities outside the current list or when year configuration is unavailable. The writer, transactional service, UUID receipts, revision checks, CSRF and type-2 Admin authorization are unchanged. This is list scoping, not a new enrollment requirement for the underlying identity-based service.

## Files changed

1. `app/Http/Controllers/Admin/StudentGradeRestrictionController.php`
2. `resources/views/admin/student_grade_restrictions/index.blade.php`
3. `public/assets/admin/css/student-grade-restrictions.css`
4. `public/assets/admin/js/student-grade-restrictions.js`
5. `resources/lang/ar/student_grade_visibility.php`
6. `tests/Feature/StudentGradeRestrictionAdminTest.php`
7. `tests/Frontend/student-grade-restrictions.test.js`
8. This report.

No shared year resolver, service, Student/Teacher controller, route, migration or previous report was changed. Unrelated unfinished work is preserved.

## Read-only local database and HTTP evidence

Confirmed Laravel target: **`127.0.0.1:3306 / aladham_oct`**.

| Check | Actual result |
| --- | --- |
| Configured current year | Exactly one: ID 6, **2026/2027**. This ID is evidence only, not hardcoded in application code. |
| All permanent students / previous default total | 1,205. |
| Current-year enrollment rows / distinct enrolled identities | **949 / 949**. |
| Expected list count using Student + matching room/year EXISTS | **949**. |
| Multiple distinct current-year contexts in local data | Zero; duplicate/conflicting contexts are covered by disposable fixtures. |
| Real controller/kernel index | 200; **949 total, 25 on the first page**. |
| Pagination at 200/page | **200 + 200 + 200 + 200 + 149**; all 949 IDs exactly match the independent current-year SELECT, without omissions or duplicates. |
| Legacy `?year_id=5` | Still 949 current-year students; no year override. |
| Search `170` | Two current-year matches; every returned ID checked against current-year eligibility. |
| Class 1 / section 130 | 200; 20 students. |
| Class 1 section endpoint | 200; five sections, individually checked against current year/class. |
| Audit for identity 170 | 200; history remains independent of list membership. |

Authenticated checks above used the **real Laravel HTTP kernel, middleware, controller and Admin V2 layout**, a persisted type-2 Admin in a process-only guard, and a SQL read-only transaction. Array sessions/cache and temporary compiled views/logs avoided account/login-event/session writes. These are not graphical browser or actual browser-login acceptance.

Actual port-8000 guest access returns 302 to `/ar/adh-login`; updated CSS and JavaScript return 200 with response-byte hashes matching disk. Browser inventory is empty: no authenticated graphical screenshots, modal rendering, computed responsive measurements or console acceptance is claimed.

## Regression results

All write-capable tests used fresh disposable MariaDB databases or SQLite memory and isolated storage.

| Suite | Result |
| --- | --- |
| Updated Admin suite, disposable MariaDB | **15 tests / 394 assertions, PASS**. |
| Foundation MariaDB, including concurrency and migration safety in fixtures | **14 tests / 178 assertions, PASS**. |
| Student A+B1/B2 HTTP visibility, MariaDB | **17 tests / 514 assertions, PASS**. |
| Supervisor authorization, MariaDB | **8 tests / 1,705 assertions, PASS**. |
| Broader relevant isolated regressions | **338 tests / 10,081 assertions**, no failures/errors; **3 expected skips**. |
| Frontend Node tests and JS syntax | PASS, including no year-control dependency and class-only section requests. |
| PHP lint, four relevant Admin Blade compilation/lint checks | PASS. |
| Local Blade cache clear/rebuild, UTF8 without BOM, `git diff --check` | PASS. |

New/updated cases cover previous-year-only/unenrolled/future identities, scoped Arabic/English name and number searches, invalid room/year pairs, duplicate enrollments, multiple distinct contexts without arbitrary selection, 201-result pagination and explicit 200-target operations, projection changes A -> B -> A, unchanged identity restriction after year activation, missing/ambiguous current year with no fallback, audit access, persisted Admin roles, CSRF, stale revisions, replay and rollback. Existing Student publication/global precedence, Teacher/Admin Gradebook and Supervisor boundaries continue to pass. The broad-suite skips remain two MariaDB-only cases separately exercised above and the opt-in large-media disk case.

Complete-page read count is **15 queries at 25 students and 15 at 200**, down from Phase D's 17 after removing redundant year-list/context reads. No per-student query growth was introduced.

Evidence root is recorded in `%TEMP%\aladham-grade-visibility-current-year-root.txt`:

```text
C:\Users\Lenovo\AppData\Local\Temp\aladham-grade-visibility-current-year-19a7aae22b8744dd8da52db49c87802b
```

Logs/manifests: `admin-mariadb.log`, `foundation-mariadb.log`, `student-http-mariadb.log`, `supervisor-mariadb.log`, `regressions.log`, `runtime-read-only.json`, `listener-checks.json`, `before-context.json`, `after-context.json`, `before-tables.json`, `after-tables.json`, `preservation-verified.json`, `blade-cache.log`. Disposable database names and isolated storage locations are retained in the suite logs.

## Preservation and remaining acceptance

Before/after table sets, row counts and ordered row-value fingerprints match across **all 172 operational tables**, including students, users, enrollments, placements/visits, grades/results, academic history, finance, migration registration and the three grade-visibility tables. Restriction/state/event/receipt tables remain at **zero rows each**, as found at the start; no operational restriction was inserted for testing. Nonempty restriction preservation is separately verified in fixtures. `.env` and `.env.example` hashes are unchanged; effective global visibility remains **true**.

**Ready for manual local Block/Unblock acceptance.** No code/schema blocker remains for the requested scope. Manual browser checks: login as Admin; verify 2026/2027 and 949 results; search and change class/section; change page size/paginate; inspect clear current-year empty states; select one or several approved fixture students, confirm Block/Unblock, check feedback and audit; verify Student result visibility and unchanged Teacher access; inspect mobile/desktop, console and Network. Use disposable fixture accounts for write acceptance, not real school students merely to test the feature.

This remains Student Web visibility, not mobile/Parent API or external-push enforcement. Earlier documented excluded-channel/publication/legacy-view limitations are unchanged. No real-student action, migration or deployment was performed in this pass.
