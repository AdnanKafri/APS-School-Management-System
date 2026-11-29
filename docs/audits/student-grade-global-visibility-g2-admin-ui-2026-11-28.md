# Global grade visibility - G2 Admin UI and isolated verification

2026-11-28. **Implementation only. No operational migration, initialization, cutover or global operation is authorized or performed.** The current school installation remains in legacy mode with the emergency environment allowance false and all three global tables absent.

## 1. UI and behavior

The existing `/SMT/admin/student-grade-restrictions` page now has a separate compact Arabic RTL global panel above the unchanged individual management controls. It shows stored versus effective status, emergency blocking, last actual actor/time in Asia/Damascus, a switch, refresh action and separate global audit link. The effect is explicitly all Students/all academic years, not the selected current-year rows.

Legacy mode shows an understandable inactive notice, unknown/not-initialized stored state and a disabled switch. It performs no global-table queries, even if the schema happens to exist. Missing inactive tables do not break individual management. There is no UI or endpoint for initialization or activation.

Database mode requires validated G1 storage. Missing/broken state disables the switch, shows unavailable/blocked status and returns 503 from the status endpoint. The main page can still render working individual controls. The global setting is independent of selected students, filters and current-year configuration; individual listing safety remains unchanged.

The switch opens a Bootstrap confirmation modal describing all-student/all-year impact. Native buttons, switch ARIA state, labelled dialog, live feedback, busy state, scoped wrapping and mobile single-column layout are included. Existing individual selection/modal/script remain separate. After a save or receipt replay, the response refreshes actual current state, never an old receipt's historical state. Saving ON under emergency DENY explicitly says results remain unavailable.

Double clicks are locked. Lost/uncertain responses retain the exact UUID/revision/target for retry. Cancelling an uncertain operation requires a successful state refresh before another operation. Conflicts and validation/auth/session errors require refreshed state before reconfirmation. A network failure does not falsely claim that actual grades are blocked. A confirmed commit followed by unavailable status returns 503 with `committed=true`, an explicit saved-but-unverified message and disabled controls.

## 2. Routes and authorization

| Method / URL suffix | Purpose |
| --- | --- |
| GET `/student-grade-restrictions/global/status` | JSON management snapshot; legacy 200, unavailable active backend 503 |
| POST `/student-grade-restrictions/global` | Confirmed global mutation, delegated exclusively to G1 |
| GET `/student-grade-restrictions/global/history` | Separate read-only HTML audit, bounded cursor pagination |

All URLs are under `/SMT/admin`. They inherit Web session/CSRF middleware. The dedicated controller rejects guests and non-Admins with 403 and checks both authenticated model and persisted `users.type=2` before global queries. It intentionally does not inherit the legacy role middleware's non-Admin redirect or depend on Gate permissions. Existing individual routes/middleware/permissions are not changed. Responses are private/no-store.

POST requires an actual JSON Boolean `enabled`, literal Boolean `confirmed=true`, a positive expected revision and UUID. Strings such as `"true"` and numeric `1` are not Boolean targets. Actor and source cannot be supplied by the caller; the fixed mutation source is `admin.global_grade_visibility`. G1 revalidates the persisted actor under its transactional lock and supplies audit, concurrency, rollback and idempotency behavior unchanged.

Stale revisions and conflicting UUID reuse return localized 409; invalid/missing confirmation/input returns localized 422; authorization returns 403; CSRF remains 419; storage failures return safe 503 without SQL, exception details or paths. Inactive POST returns 409 without touching the new tables. No GET mutation exists.

Audit uses G1 `auditForAdmin` with at most 26 events read to display 25 and determine the next exclusive `before` cursor. Actor names are fetched in one batch. Previous/new states, actor, localized time, source and revision are displayed. Initialization is not mislabeled as an ordinary OFF state. No edit/delete action exists and individual history remains separate.

## 3. Exact files

Existing files changed:

- `app/Http/Controllers/Admin/StudentGradeRestrictionController.php`: add the authorized global management projection to index view data only.
- `routes/admin.php`: three separately guarded global routes; existing individual routes untouched.
- `resources/views/admin/student_grade_restrictions/index.blade.php`: separate global partial/assets replace the old single-line global warning.
- `tests/Feature/StudentGradeRestrictionAdminTest.php`: include G2 checks and update assertions for the replacement global panel.
- `tests/Concerns/GlobalGradeVisibilityWebChecks.php`: registered Admin POST to existing legacy API global-gate agreement test.

New files:

- `app/Services/GlobalGradeVisibilityAdminStatus.php`
- `app/Http/Controllers/Admin/GlobalGradeVisibilityController.php`
- `resources/lang/ar/global_grade_visibility.php`
- `resources/views/admin/student_grade_restrictions/global_control.blade.php`
- `resources/views/admin/student_grade_restrictions/global_history.blade.php`
- `public/assets/admin/css/global-grade-visibility.css`
- `public/assets/admin/js/global-grade-visibility.js`
- `tests/Concerns/GlobalGradeVisibilityAdminChecks.php`
- `tests/Frontend/global-grade-visibility.test.js`
- `docs/audits/student-grade-global-visibility-g2-admin-ui-2026-11-28.md`

No dependency, migration, visibility policy/calculation, existing G1 transactional foundation, API implementation, individual restriction service, timetable, academic membership or financial code is changed.

## 4. Isolated verification

Final acceptance results (overlapping suites, not additive unique test counts):

| Suite | Result |
| --- | --- |
| Broad isolated Student/API/Admin/Teacher/Supervisor/Gradebook, history/transfers, participation/uploads, follow-ups, timetable, P1/P2 and visibility | **360 tests / 11,271 assertions**, no failures/errors; four expected skips (three MariaDB-specific checks and opt-in 2040 MiB media) |
| Existing individual Admin suite plus G2 endpoint checks on MariaDB | **24 tests / 651 assertions**, `aladham_grade_visibility_test_d95bfca38a4f965a` |
| Additional global year/filter independence and inactive schema-present check on MariaDB | **1 test / 10 assertions**, `aladham_grade_visibility_test_375af7d31aa02316` |
| Combined actual Web/API HTTP MariaDB B1/B2/P1/P2/G1/G2 | **30 tests / 1,557 assertions**, `aladham_grade_visibility_test_85a25b573583ae37` |
| G1 global foundation MariaDB, including actual row-lock concurrency and migration safety | **14 tests / 154 assertions**, `aladham_grade_visibility_test_c29a2f076088e33b` |
| Individual foundation MariaDB, including real parent key metadata and row-lock concurrency | **14 tests / 178 assertions**, `aladham_grade_visibility_test_f97a65be557bfcfc` |
| Supervisor MariaDB, including global ON/OFF academic access | **9 tests / 1,716 assertions**, `aladham_grade_visibility_test_a4b244f2b0f5454d` |
| Frontend | **All 20 Node test files passed**, including new global interaction and existing individual controls |
| Syntax/encoding | **8 PHP files linted; 3 Blade views compiled/linted in temporary storage; all 15 G2 files UTF-8 without BOM; `git diff --check` passed** |

Evidence is retained at:

```text
C:\Users\Lenovo\AppData\Local\Temp\aladham-grade-global-g2-080ee83679ad49cea951f8eef1c20b29
```

Tests include persisted role boundaries before global queries, both global directions, emergency precedence, inactive mode without tables, schema presence without activation, strict confirmation/input, CSRF, stale revisions, UUID replay/conflict, refreshed current state after replay, unavailable storage, transaction failure rollback, bounded audit, independent individual state/audit/receipts and retained school fixture records. Existing search/filter/pagination/bulk/individual tests still run.

All three MariaDB-only skips in the broad SQLite run are covered by the dedicated foundation runs above. The opt-in 2040 MiB media test was intentionally not repeated for this unrelated UI change. All write-capable runs use guarded disposable databases and temporary storage; fixture databases are retained for evidence, not operational use.

Initial MariaDB failures were in the new preservation assertion, not application behavior: individual receipt tables are keyed by `operation_id`, and individual state by `student_id`, not `id`. The assertion now orders by actual keys. No schema or application workaround was made.

## 5. Student/API privacy and academic regression

Registered Admin POSTs are tested through actual Student result and legacy API routes. Global OFF hides published results; ON restores the same authorized response; emergency DENY and Web individual restriction still win. Publication, original result values and identity are retained. Existing G1/B1/B2 tests cover current, historical/transfer, ownership, zero/null, unpublished results, participation, homework/uploads and Teacher/Admin/Supervisor access.

**No broader API protection claim:** individual restrictions still do not cover legacy mobile/Parent APIs, and their pre-existing authentication/ID-based ownership gaps remain deferred. Only already globally gated consumers use the shared global ceiling. Outbound push, previously downloaded files and arbitrary grade-bearing uploads are not recalled by this switch. No API contract/security refactor is included.

## 6. Operational preservation

Actual local target verified read-only: **127.0.0.1:3306 / aladham_oct**. The registered Admin index, global status and global history were executed through the HTTP kernel with process-only Admin authentication, array sessions/cache, temporary compiled views/logs and a PDO READ ONLY transaction. Results:

- Index: 200, 16 queries, exactly one global panel, disabled switch, inactive notice and 25 individual rows; both new assets referenced.
- Status: 200, 2 queries. History: 200, 4 queries. All three responses private/no-store and **zero global-table queries**.
- Effective mode `legacy`, uncached configuration, environment allowance false, global tables absent, matching migration registration zero.
- Full before/after snapshots match: **172 tables, all rows/fingerprints, complete schemas, triggers/routines/events and migration registry unchanged**. Includes notification read states, individual restrictions/audit/receipts, students/users, academic and financial history.

Source comparison checked 10,089 pre-existing entries and found only the five intended existing files above changed. G1 providers/foundation/migration, P1/P2 implementation, API implementations/routes and unrelated existing work are preserved. `.env` and `.env.example` also match their G1 baseline hashes. Existing Git LF/CRLF conversion warnings are not whitespace failures. See `source-preservation.json` and `school-preservation.json`.

These were read-only HTTP-kernel checks, not authenticated graphical browser testing. No operational toggle or restriction operation was attempted. No cache clear, runtime restart, environment edit or production action occurred.

## 7. Browser acceptance

Computer-use inventory returned no enabled browser/app session. **Graphical acceptance remains pending**, not inferred from HTTP or DOM/unit tests. Check the inactive panel first on the real local page. Active switch acceptance must use disposable fixtures until separately approved activation.

Manual checks: desktop/tablet and 320/390/430px; RTL wrapping of long actor names; clear stored/effective/emergency distinction; keyboard switch activation and dialog focus/return; confirm/cancel; loading lock; simulated lost response exact retry; conflict refresh; audit next cursor; unchanged individual search/class/section/page size/selection/block/unblock/history. Confirm no overflow, console errors, missing assets or duplicate modal IDs. Do not toggle real school state as a browser test without approval.

## 8. Activation gate - not executed

G2 does not authorize local or production activation. Follow the G1 report's separately approved runbook: verify target/runtime/privileges, take and restore-test a new complete backup, apply only `2026_11_27_000001_create_student_grade_global_foundation.php`, verify three tables/five RESTRICT foreign keys/four triggers and registration, and explicitly initialize under a real persisted Admin from the **then-effective** configuration Boolean. Never seed an assumed value or auto-initialize through page loading.

Only after separate approval select database mode and verify all serving processes. With the currently false emergency allowance, keep stored DENY and environment DENY while proving Web/API denial. A separately approved environment-allowance cutover must occur only with stored DENY and every worker using database mode. Verify emergency, individual, publication and ownership boundaries before any separately approved Admin ON operation. Routine future ON does not clear individual restrictions or publish results.

New code before migration is safe in legacy mode; premature database mode is unavailable/fail-closed, not automatic legacy fallback. Rollback first establishes emergency DENY on every process. Do not revert to legacy/old code while the environment is true and assume database DENY still protects Students. Preserve populated state/audit/receipts; do not blanket rollback, delete history or restore an old whole-school database over newer activity.

Stop after G2. No commit, push, deployment, operational migration, initialization or cutover.

**G2 code and isolated acceptance are complete, subject to the explicitly pending graphical acceptance. GO for owner review and separately approved activation preparation only; operational activation remains unapproved.** Existing legacy API security debt and already-distributed content limitations remain as described above. No G3, operational switch action or cutover is started.
