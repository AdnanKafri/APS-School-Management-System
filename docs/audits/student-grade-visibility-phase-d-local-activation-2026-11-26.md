# Student grade visibility Phase D: local activation and acceptance

2026-11-26. **Local implementation and activation complete; ready for manual local use. Graphical browser acceptance remains pending. Not a production release or all-channel privacy sign-off.**

Reviewed the existing feasibility, A, B1, B2, B2-Fix and C reports and implementation. Retained the existing policy, transactional writer, authorization and audit contracts. No Phase E, API remediation, grade/publication changes or deployment.

## UI and changed files

The existing Admin V2 navigation remains **الإدارة الأكاديمية > إدارة حجب العلامات**, at `/SMT/admin/student-grade-restrictions`.

- Compact heading; one prominent name/number search with class and dependent section filters. Existing year and page-size filters remain available under **خيارات إضافية**, automatically expanded when nondefault values are selected.
- Five-column list: selection, student/identifier, class/section, individual restriction and actions. One direct Block/Unblock button; audit history is a secondary **السجل** link. Last-modifier metadata remains a small secondary line when available.
- Selected count, select-visible, explicit bulk block/unblock and one small confirmation dialog remain. Existing current-page-only selection, 200 limit, stale-revision conflicts, exact UUID retries, CSRF and duplicate-click protection are unchanged.
- One compact global-blocking notice only when global visibility is disabled. Individual status remains explicitly separate. Removed repeated effective-state columns, explanatory paragraphs and technical storage/environment wording from the normal page. Confirmation specifies current/historical Student Web results and that marks/publication/finance are not changed.
- Scoped bordered controls, compact spacing, existing Admin colors/typography and responsive table-to-cards layout. No shared shell redesign or new dependency.

Files changed in Phase D only:

1. `resources/views/admin/student_grade_restrictions/index.blade.php`
2. `public/assets/admin/css/student-grade-restrictions.css`
3. `resources/lang/ar/student_grade_visibility.php`
4. `tests/Feature/StudentGradeRestrictionAdminTest.php`
5. This report.

No controller, service, authorization, route, JavaScript, migration source, environment or unrelated application file changed in this phase. Existing unfinished work and earlier reports remain preserved.

## Local database and verified backup

Effective bootstrapped Laravel connection: **MariaDB 10.4.32, `127.0.0.1:3306 / aladham_oct`**, PHP 7.4.33, Laravel 7.30.6. Local listener is XAMPP `mysqld.exe`. Port 8000 runs `C:\php74\php.exe -S 127.0.0.1:8000` with this project's `server.php`. No hosted production connection or service was accessed.

Preflight: 169 InnoDB base tables, signed INT `students.id`, unsigned BIGINT `users.id`, four triggers, zero routines/events, no foundation tables and no matching migration registration. No partial-schema conflict was present. Global visibility was **true**, config/routes uncached.

Backup directory (restricted to the current Windows user):

```text
C:\Users\Lenovo\.codex\backups\grade-visibility-phase-d-20261126-203023-47ce4cfdf9204b89a2192b4f8a6423a4
```

- SQL file: `aladham_oct-before-grade-visibility.sql`, **70,816,272 bytes**.
- SHA-256: `453bf256be7591c23f311f0d2470cb24c8612e8d77b7da69a096b1c7ce692a0c`.
- `verification.json` and `table-fingerprints.json` accompany the dump.
- Compatible `mysqldump` used single-transaction/quick, routines/triggers/events, hex-blob and UTF8MB4. Temporary client credentials were held in the restricted directory and removed; no credentials were put in command arguments or this report.
- Successfully restored into separate **`aladham_backup_verify_51232c79d0a23173`**. All **169 tables / 347,464 rows**, their value fingerprints and four trigger definitions matched. The original database was unchanged during backup. The verified restore is retained, not used for mutation tests.
- Verification tooling initially exceeded buffered-query memory and then detected differing PDO integer/string fetch types. Verification was changed to streaming reads and equivalent PDO fetch settings; no server/PHP settings or school data were changed. Migration remained blocked until full restore verification passed.

Existing uploaded/storage files were not moved, deleted or altered. This is a database backup; it does not purport to be a new uploaded-file backup.

## Approved migration and integrity

Executed only:

```text
C:\php74\php.exe artisan migrate --path=database/migrations/2026_11_26_000001_create_student_grade_visibility_foundation.php --force --no-interaction
```

Verified:

- `student_grade_visibility_restrictions`, `student_grade_visibility_events`, `student_grade_visibility_operations`: all present, InnoDB, **zero rows each**.
- Required columns, primary keys, actor FK indexes, student/event index and unique operation/student index present in SHOW CREATE/SHOW INDEX evidence.
- All **six** foreign keys point to the intended student/actor/operation keys and use **DELETE RESTRICT**.
- Exactly one migration registration. A second execution of the same explicit path returned **Nothing to migrate**.
- **1,205 students initially individually unrestricted**; no restriction backfill or real-student test operation occurred.
- Post-activation fingerprints of **all 168 existing non-migration tables** match the pre-backup snapshot. The existing migration registry differs only by the approved new row; previous migration rows match exactly.

No existing accounts, grades, enrollments, visits, publication, academic history, submissions, finance or assignments were modified. No unrelated migration ran.

## Runtime verification

Cleared local config/route/view caches and rebuilt Blade cache successfully. Config/routes remain uncached, using current code; no blanket optimize/cache or environment edit. Relevant Admin Blades also compiled and PHP-linted in isolated storage. The existing global switch remains **true**, unchanged in `.env`; both `.env` and `.env.example` hashes match the start of Phase D.

Read-only transaction, real local database, persisted type-2 Admin loaded into an in-process Web guard, real Laravel HTTP kernel/middleware/controller/layout:

| Request | Result |
| --- | --- |
| Admin index | 200, storage available, 1,205 students / 25 on page. |
| Identity search | 200, matching permanent identities returned. |
| Class 1 / section 130 filter | 200, 20 students. |
| Class 1 section endpoint | 200, five sections, each checked against active-year/class scope. |
| Individual audit page | 200, empty audit state as expected. |

All management responses above are private/no-store. An existing Student's read-only policy decision is allowed under global true/empty individual state. No restriction/event/receipt rows were created. Array sessions/cache and temporary view/log storage were process-only; no account login event, school-account update or operational session was created. These are **in-process authenticated HTTP checks, not a graphical browser or real browser login**.

Actual port-8000 HTTP: guest index request returns 302 to `/ar/adh-login`, not 503/500. CSS and JavaScript return 200, with response-byte hashes matching the current files. No restart was needed; CLI-server OPcache is disabled in the inspected PHP configuration. The protected listener's authenticated global value was not independently inspected through a browser; the real Laravel kernel reads true after cache clearing, and both states are covered by isolated HTTP/config-cache tests.

## Regression evidence

All mutation tests used new disposable databases or SQLite memory and isolated storage, never `aladham_oct` or the backup restore.

| Suite | Result |
| --- | --- |
| Admin Phase C + new compact Phase D render checks, MariaDB | **12 tests / 290 assertions, PASS**. |
| Foundation MariaDB, including concurrency/migration/receipt safety | **14 tests / 178 assertions, PASS**. |
| Existing Student A+B1/B2 HTTP integration, MariaDB | **17 tests / 514 assertions, PASS**. |
| Supervisor authorization regression, MariaDB | **8 tests / 1,705 assertions, PASS**. |
| Relevant isolated broader suite | **335 tests / 9,977 assertions, no failures/errors; 3 expected skips**. |
| Frontend Node checks and JS syntax | PASS: selection, confirmations, CSRF, UUID uniqueness, exact retry snapshot, double clicks, conflicts, dependent-section race/empty cases. |
| Blade cache/compiled-PHP lint, modified PHP lint, UTF8/no BOM, whitespace | PASS. |

The three broad-suite skips are two MariaDB-specific cases separately passed above and the opt-in large-media disk test. Existing Gradebook, earned zeroes, transfers/visits, publication, historical visibility, participation/homework, follow-ups, uploads, timetable and Teacher/Admin regression coverage remains intact. No new calculation or issuance behavior is implied. Complete-page read budget remains **17 queries for 25 students and 17 for 200**.

Evidence root:

```text
C:\Users\Lenovo\AppData\Local\Temp\aladham-grade-visibility-phase-d-5a4a28b56738423bb6b3a3f5bd0f2019
```

Logs/manifests: `admin-mariadb.log`, `foundation-mariadb.log`, `student-http-mariadb.log`, `supervisor-mariadb.log`, `regressions.log`, `local-migration.log`, `migration-repeat.log`, `local-schema-verified.json`, `backup-verification.json`, `all-tables-before.json`, `all-tables-after.json`, `runtime-read-only.json`, `http-listener.json`, `http-asset-checks.json`, `blade-cache.log`. Test databases are retained and identified in those logs. The read-only kernel checks produced no runtime error log.

## Remaining acceptance and rollback

**No graphical browser session is available. No screenshots, authenticated browser login, real modal rendering, console inspection or computed responsive-width acceptance are claimed.** CSS/DOM checks do not replace those checks.

Short manual acceptance checklist, using isolated fixture accounts for write tests:

1. Login as Admin; open **الإدارة الأكاديمية > إدارة حجب العلامات**. Search Arabic name and number; verify unenrolled identities remain searchable without academic filters.
2. Select class/section; change class and verify section/selection reset. Check no-section state, advanced year/page size and pagination.
3. Confirm individual Block/Unblock and selected-only bulk actions. Verify count, confirmation, success and same filter/page after refresh. Open **السجل**.
4. In two Admin tabs test stale state; simulate a lost response and retry the same action. Verify no silent overwrite or duplicate event.
5. Login as fixture Student: own published current/history grades hide/reappear after restriction changes; unpublished results stay hidden. With global false in a separate fixture runtime, individual unblocking must not reveal grades. Teacher/Admin access, participation and homework remain available.
6. Check 320/390/768px and desktop: controls, wrapping, card rows, modal scroll/focus/actions, no overflow, browser console and Network errors.

No code/schema blocker remains for **manual local use**. Graphical acceptance remains the local sign-off gate. Legacy mobile/Parent API and external push exposure, report-release inconsistencies and missing legacy certificate renderers remain separately documented limitations; this is Student Web visibility, not all-channel confidentiality.

Rollback: prefer retaining the additive tables and audit/receipts while forward-fixing code. Do not automatically run migrate:rollback or restore the whole backup over newer school activity. The migration refuses destructive rollback when any state/event/receipt exists. If emergency global blocking is needed, obtain approval, change the existing setting through normal operations, clear/rebuild config and verify denial in the actual runtime; no such setting change was made here.

**Stop after Phase D local activation. No production deployment, commit, push or subsequent phase.**
