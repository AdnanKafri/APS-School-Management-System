# Global grade visibility - G1 foundation and verification

2026-11-27. **G1 implemented and isolated verification passed. GO for a separately approved G2; NOT activated and NOT approved for operational migration/cutover.** Existing P1/P2 and individual restrictions are preserved. No visible switch, new management route, environment edit, cache clear, runtime restart, school write/DDL, P2-index work, deployment, commit or push.

## 1. Architecture and precedence

`StudentResultsVisibility::enabled()` keeps its Boolean interface and now delegates to `GlobalGradeVisibility`. `published()`, legacy JSON redaction and blocked response shapes are unchanged. Student Web continues through `StudentGradeVisibility` for the additional permanent-identity restriction; existing ownership, academic context and publication checks still apply afterward.

Effective precedence in explicitly activated database mode:

1. `STUDENT_RESULTS_PAGES_ENABLED=false` (effective Laravel configuration) is an emergency DENY and skips all global/individual storage reads.
2. Missing, invalid, inconsistent or unreadable database state DENIES, with no environment-true fallback. A valid stored global DENY also wins.
3. Student Web individual DENY/unavailable still wins over global allowance.
4. Global allowance never substitutes for ownership, actual placement/visit context, publication or other academic authorization.

New configuration key: `student_results.global_control_mode`, sourced from **`STUDENT_RESULTS_GLOBAL_MODE`**, default **`legacy`**. Legacy mode preserves the old environment Boolean semantics and performs **zero global-table queries**. Table existence never selects database mode. Explicit `database` mode requires validated storage; unknown modes deny. Missing new configuration in an old configuration cache defaults to legacy, not automatic activation. Database mode also rejects malformed emergency-allow values. No `.env` or `.env.example` was edited.

The immutable `GlobalGradeVisibilityDecision` reports `enabled`, `reason`, `mode`, `emergency_denied`, and optional `stored_state`. Emergency short-circuit does not pretend the unknown stored value is OFF. Authorized management must read stored state separately when needed.

Caching is owned only by the current Request attributes. Mode/emergency configuration is checked before using a cached database decision. A new Request re-reads storage; service writes invalidate global and individual Request snapshots. Reads inside Laravel-managed transactions bypass memoization. No static/container/Redis/file positive TTL cache. An already in-flight response/download cannot be recalled.

## 2. Schema, integrity and transactional contract

One additive, unapplied migration:

```text
database/migrations/2026_11_27_000001_create_student_grade_global_foundation.php
```

Separate InnoDB tables:

| Table | Responsibility |
| --- | --- |
| `student_grade_global_state` | Singleton id 1, strict Boolean, unsigned revision, last actual change actor/time and operation anchor |
| `student_grade_global_events` | Initialization and actual transitions, old/new values/revisions, actor, UUID/source/time; unique new revision and operation |
| `student_grade_global_operations` | Actor-bound UUID, canonical payload hash, final receipt, source/time; also records idempotent no-ops |

- Five RESTRICT foreign keys reference actual unsigned BIGINT `users.id` and owned operation UUIDs. No Student/academic/notification/financial/individual table is altered. Four owned triggers enforce singleton INSERT/UPDATE and reject audit UPDATE/DELETE in both MariaDB and SQLite.
- **No seed row.** An explicit, authenticated `initializeFromCurrentConfig(expectedEnabled, UUID, source)` may run only while legacy mode is selected and the captured effective Boolean still matches. It audits the actual value, true OR false, at revision 1; no fake actor or historically assumed false value.
- Routine `setEnabled(bool, expectedRevision, UUID, source)` requires database mode. State, actual transition event and final receipt commit in one transaction. No-op confirmations retain a receipt but do not increment revision, move the last-change actor/time or create a false audit event.
- Every write and replay validates the persisted web-guard type-2 actor, including revalidation under lock; no caller-supplied actor ID, permission-only Gate shortcut or privileged hardcoded ID. Source and UUID/payload/revision/state are strictly validated.
- Locking and optimistic revisions serialize changes. Identical actor/payload/UUID retry returns the original receipt with `replayed=true`; mismatched reuse or stale revision rejects. Replaying an old receipt is **not** a claim that the current state is unchanged; G2 must refresh effective state.
- Active reads use one joined singleton/audit/receipt query, including indexed maximum audit revision. Value/revision/actor/time/source/receipt anchors must agree and the state must be the **latest** audit revision. Rewinding to an older otherwise-valid ALLOW snapshot cannot override a newer audited DENY.
- Failures roll back state/event/receipt together. No historical grade/result/restriction is modified. Provider diagnostics log exception class only, never SQL, bindings or private data. Complete DB failure may still break unrelated identity/page queries; a privacy denial is not an availability guarantee.

Migration checks supported driver, users key/engine and absence of all owned tables before creation. Pre-existing partial schema refuses without deleting it. DDL error compensation drops only this attempt's empty owned tables; populated state requires review. Empty up/down/reapply is supported; any retained state/audit/receipt blocks destructive down. New DATETIME columns have no zero-date defaults; MariaDB 10.4 strict-mode compatibility was tested with a legacy zero-date parent column without changing that parent during migration or changing migration SQL mode. Production must separately verify CREATE/REFERENCES/TRIGGER privileges; do not weaken immutable auditing if TRIGGER is unavailable.

## 3. API compatibility audit

All application `StudentResultsVisibility` consumers were searched: Student current/detail/result/report/certificate helpers, `StudentGradeVisibility`, assessment listing, existing Admin individual-restriction global notice and `Api\websitecontroller`. No consumer was split into a Web-only database switch plus an environment-only API flag.

The API controller's helper, publication checks and existing JSON middleware all use the unchanged `StudentResultsVisibility` interface. Its existing response middleware covers 15 actions: `get_student_lesson_details`, `get_student_quest_exam`, `student_main_exams`, `student_main_quizes`, `view_test_exam`, `view_quize_exam`, `student_medals`, `student_graduate`, `student_graduate222`, `get_certificate`, `homeworke`, `test`, `quize`, `exam`, `certificates`. Some additionally have early blocked envelopes; others redact JSON in place. No route, authentication, ownership contract or response serializer was rewritten.

Isolated registered-route tests compare complete published mobile quiz-review and list JSON before/after database-mode allowance; verify global/emergency denial and unpublished results; verify the Parent quiz/exam early-denial envelope and Parent test redaction shape. The legacy Parent test endpoint does **not** use the same blocked envelope: its existing payload keys are preserved. Existing lesson/homework grade redaction and other API/privacy regressions also run.

**Individual restrictions still do NOT cover legacy mobile/Parent APIs.** Tests explicitly prove that distinction: an individually blocked Student Web account remains blocked on Web, while a globally permitted legacy API retains its previous response. Existing ID-based/unauthenticated API access and incompletely gated routes remain separate security debt; this phase neither fixes nor certifies the whole API. FCM outbound delivery, arbitrary uploaded/annotated files and previously downloaded data are not newly governed by this foundation. During future cutover, the shared global provider prevents the specific environment-allow/API-reopening regression for currently globally gated consumers.

## 4. Authorization and G2 UI contract

`roleadmin` currently uses type 2; `AuthServiceProvider::Gate::before` grants type 2 broadly. The new service does **not** rely on `can()` or that override: both authenticated model and persisted actor must be type 2. All such Admins are allowed regardless of role permission list, as approved. Guests, Students, Teachers, Officers and other types reject. A stale Admin model after persisted role change and a transient model reject. Legitimate Supervisor academic reading remains independent of Student grade controls.

No controller/route/button is added in G1. G2 belongs in `/SMT/admin/student-grade-restrictions`, independent of selected students/class/section/year. Its contract must combine:

| UI concern | Foundation contract / required G2 handling |
| --- | --- |
| Stored value | `GlobalGradeControl::stateForAdmin()` returns enabled/revision/last actual actor/time, or unavailable; never invent a missing OFF row |
| Effective value | Global decision DTO, separate from stored state; explicitly show inactive legacy mode or emergency override |
| Enable/disable | Separate CSRF-protected action, explicit confirmation naming all Student result years, strict Boolean, current revision, crypto UUID, fixed trusted source; not a selected-student bulk action |
| Conflicts/retries | Map stale revision/operation conflict to localized 409; keep exact UUID/payload for retry; refresh current state after replay |
| Other failures | 403 persisted-role denial; localized 422 invalid input; neutral unavailable/503 for broken backend; never expose internal SQL or raw foundation error keys |
| Audit | `auditForAdmin(beforeId, limit)` provides immutable id-desc cursor history, max 100; retain source/actor/time; no delete/edit action |

Foundation mutation receipts describe stored operations, not effective public visibility. Saving ON while emergency DENY is active must never produce a G2 message claiming grades are visible. G2 needs Arabic copy, confirmation/error UX, accessible controls, actual browser acceptance and the existing Admin/student regression boundaries before activation approval.

## 5. Isolated verification

| Suite | Final result |
| --- | --- |
| Broad isolated Student/API/Admin/Teacher/Supervisor/Gradebook, visits/transfers/history, follow-ups, lessons/participation, visibility, P1/P2 and foundation suites | **365 tests / 11,249 assertions**, no failures/errors, **4 expected skips**: three MariaDB-specific checks covered in disposable runs and opt-in large media |
| New global MariaDB foundation | **14 tests / 154 assertions**, DB `aladham_grade_visibility_test_9b036893b769d42f` |
| Actual combined Web/API MariaDB HTTP (B1/B2/P1/P2/G1) | **29 tests / 1,540 assertions**, DB `aladham_grade_visibility_test_a07a7e94709e237f` |
| Supervisor MariaDB authorization, including global database ON/OFF | **9 tests / 1,716 assertions**, DB `aladham_grade_visibility_test_05f2ed723c37b0ae` |
| Existing frontend save/continuity/restrictions/transfer/P2 checks | **5 Node files passed** |
| Syntax, rendering and source checks | **12 PHP files lint passed**; affected views render in isolated HTTP tests; all 13 G1 files are valid UTF-8 without BOM; `git diff --check` passed |

Coverage includes both initialized values, explicit activation mode, emergency ceiling, invalid/missing storage, read failure, malformed audit/receipt anchors, old-snapshot rewind, request caching/write invalidation/transaction bypass, cached configuration, stale revisions, actor/payload conflicts, no-op and duplicate UUID replay, rollback compensation, empty scoped Artisan migration/rollback/reapply, partial schema refusal, retained rollback refusal, FK/trigger definitions and legacy-parent compatibility. Real multiple-process MariaDB tests hold the state lock: different Admin operations at one revision yield one transition/one conflict; identical retries yield one transition and one replay. No forced locks/killed school transactions.

HTTP fixtures cover global/emergency/individual combinations, published/unpublished and zero/null current results, previous-year and transferred historical results, original values/ownership, retained submissions, automated participation, homework/uploads, Teacher/Admin grade access under global DENY and Supervisor access/denial to assigned/unrelated rooms. Existing P1 notification/privacy and P2 agreement suites remain passing. Counts overlap between broad and integration suites; do not sum them as unique cases.

Initial test failures were fixture expectations, not application repairs: the API review fixture lacked its empty questions table, and the Parent test endpoint preserves a redacted payload rather than a blocked envelope. Only fixtures/assertions were corrected. No API implementation changed.

## 6. Operational preservation and inactive smoke checks

Read-only local target confirmed: **127.0.0.1:3306 / aladham_oct**. Effective console/HTTP-kernel configuration is uncached, mode **legacy**, global Boolean **false**, zero global-policy storage queries. All three global tables are **absent** and matching migration registration is **zero**. No initialization, global toggle or real-student restriction operation was attempted.

Real registered Student HTTP-kernel GETs, process-only Student 748 authentication and read-only PDO transactions: quiz page **200 / 107 queries**, historical placement 383 **200 / 55 queries**, exactly the P2 counts and HTML byte counts. No global-table queries; navigation cleanup and P1 feed/index behavior remain. These are not graphical browser measurements or authenticated live-browser acceptance.

Full before/after snapshots verify **all 172 tables, every row/count/fingerprint, complete schemas, four existing triggers, empty routines/events and migration registry unchanged**. Includes 262,922 notifications/read states, individual states/events/receipts, accounts, enrollment, visits, marks/results/reports/submissions and finance. P1 indexes/migration and all P2 application/UI files remain unchanged. No uploaded file touched. All write tests use guarded disposable databases/SQLite memory and temporary storage; no operational cache clear, environment edit or runtime restart.

Evidence root:

```text
C:\Users\Lenovo\AppData\Local\Temp\aladham-grade-global-g1-cf126b23798742e5a04eddcc110474a7
```

Includes source baseline, consumer inventory, broad/integration/frontend logs, `inactive-operational-context.json`, read-only kernel profiles, full snapshots and `school-preservation.json`. No credentials or school earned values are printed; preservation evidence uses hashes. A future activation requires a **new** recoverable backup/restore review, not this read-only audit alone.

Final `source-preservation.json` verifies 6,048 baseline source entries: only the four existing files listed below changed during G1, alongside nine new files. `.env`, `.env.example`, API/route files, P1/P2 implementation and all unrelated existing working-tree changes are preserved. Git emitted existing LF/CRLF conversion warnings, but no whitespace errors.

## 7. Future activation and rollback - NOT EXECUTED

After G2 and separate activation approval:

1. Quiet window; verify actual target/configuration and uniform release/runtime, exact users BIGINT unsigned/InnoDB schema, privileges, all three table/trigger names and migration registry. Stop on partial/conflicting state. Create a new complete protected backup and restore/verify it separately, including every table/schema/trigger and migration registry. Preserve application/configuration rollback copies.
2. Re-read the **actual effective Web global Boolean**, including cached configuration and each serving process, not a raw `.env` assumption. Record mode/value and an explicitly authorized persisted Admin actor. Keep legacy mode initially; do not change the emergency ceiling automatically.
3. Apply **only** the new migration path after approval:

```powershell
& C:\php74\php.exe artisan migrate --database=mysql --path=database/migrations/2026_11_27_000001_create_student_grade_global_foundation.php
```

4. Verify three empty InnoDB tables, five exact RESTRICT foreign keys, four triggers and one migration registration. Schema presence alone must not change effective visibility. Under the approved persisted Admin identity, explicitly call `initializeFromCurrentConfig(capturedBoolean, freshUUID, trustedActivationSource)`; verify revision 1 and matching initialization event/receipt. Do not fabricate an actor or seed a historically assumed Boolean.
5. Explicitly select database mode and handle configuration caching through the separately approved deployment procedure. Verify actual HTTP mode and effective state, fresh Student current/historical/direct/AJAX results, publication, ownership and legacy API deny/allow. Teacher/Admin/Supervisor, participation/homework and individual restrictions must remain unchanged. **No automatic legacy fallback** if active storage is broken.
6. If captured Boolean was **false**: keep emergency false; verify database stored DENY and effective DENY under database mode on **every** serving process/client path. Only with separate one-time cutover approval may the environment allowance become true while **database state remains DENY**. Refresh the intended configuration/runtime under that separate approval and verify Web AND legacy API remain blocked. Only then may a separately confirmed Admin ON operation open results subject to individual/publication/ownership rules. Never set environment true while any old release/legacy-mode worker remains. If captured Boolean was already true, initialization true and explicit database mode should preserve that outcome; do not silently toggle it.
7. Smoke-test both directions and UUID/conflict behavior using approved fixtures/accounts. Record effective versus stored status. Do not alter real grades, publish results or reset restrictions to prove the switch.

**Rollback:** first establish and verify emergency DENY on all actual Web/API processes, with approved configuration-cache/runtime handling. Only then consider reverting to legacy mode/old code. Old code ignores database DENY: rolling back with environment true can expose grades. Preserve populated global and individual tables/events/receipts; normal rollback must not restore an old whole-school backup over newer activity or delete audit history. Empty, never-initialized schema may be rolled back only after exact target/path/latest-migration review. Populated down intentionally refuses. On partial migration/lock/error, stop and inspect; no blanket migrate/rollback, forged registration or destructive cleanup.

## 8. Exact files and next gate

Existing files changed:

- `app/Services/StudentResultsVisibility.php` - delegate existing Boolean read to shared provider.
- `config/student_results.php` - explicit inactive-by-default rollout mode only.
- `tests/Feature/GradebookSafetyTest.php` - G1 fixture trait registration.
- `tests/Feature/SupervisorGradeRouteAuthorizationTest.php` - database ON/OFF regression only.

New files:

- `app/Services/GlobalGradeVisibility.php`
- `app/Services/GlobalGradeVisibilityDecision.php`
- `app/Services/GlobalGradeControl.php`
- `database/migrations/2026_11_27_000001_create_student_grade_global_foundation.php`
- `tests/Feature/GlobalGradeVisibilityFoundationTest.php`
- `tests/Concerns/GlobalGradeVisibilityWebChecks.php`
- `tests/Integration/global-grade-visibility-mariadb.php`
- `tests/Integration/global-grade-visibility-worker.php`
- `docs/audits/student-grade-global-visibility-g1-foundation-2026-11-27.md`

**GO for G2 design/implementation only after owner approval. NO activation in G1.** No API cutover blocker remains for the existing globally gated consumers; broader legacy API authentication/individual/privacy coverage, outbound notifications and already distributed files remain explicit separate risks. G2 still needs the minimal Admin control and global history/status UX, localization, CSRF/confirmation/conflict handling, independent acceptance and a separately authorized rollout. No browser acceptance claimed for a switch that does not exist yet. Stop here.
