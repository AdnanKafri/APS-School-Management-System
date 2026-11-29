# Student grade visibility Phase A contract

Phase A only, 2026-11-26. No HTTP integration, activation, school migration or school-data changes. The earlier feasibility audit remains a historical read-only report; its deferred API/report/certificate findings are not repaired here. Existing unrelated working-tree changes are preserved.

## Persistence

Migration: `2026_11_26_000001_create_student_grade_visibility_foundation.php`.

- `student_grade_visibility_restrictions`: signed INT `student_id` primary key, boolean `restricted`, unsigned INT `revision`, unsigned BIGINT `updated_by`, creation/update timestamps.
- `student_grade_visibility_events`: unsigned BIGINT ID, signed INT student, unsigned BIGINT actor, previous/new booleans and revisions, operation UUID, source, timestamp. Unique operation/student; indexed student/event ID.
- `student_grade_visibility_operations`: UUID primary key, actor, source, canonical payload SHA-256, serialized operation result and timestamp. This small extra table is necessary to deduplicate **no-op operations too**, including a retry after a later opposite change. No-op receipts do not create false transition events. No reason, password, grade or other private school content is stored.

Six foreign keys use RESTRICT, never cascade. Student and actor identities cannot be hard-deleted while referenced; Archive remains separate. Live SELECT preflight confirmed InnoDB and signed `students.id INT` versus unsigned `users.id BIGINT`. The migration also checks those parent types/engines before its own DDL. No existing tables are altered. An already/partially present foundation requires explicit migration-state review, not automatic reuse.

Audit events are insert-only through the management service; it exposes no event-edit/delete operation. This is an application contract, not a claim that a privileged database operator cannot issue raw SQL. No model global scopes or automatic Student relations are introduced.

## Internal interfaces

`StudentGradeRestrictionService`:

```php
state($studentId): array; // student_id, restricted, revision; absent row = false/0
restrict($studentId, $expectedRevision, string $operationId, string $source = 'internal'): array;
unrestrict($studentId, $expectedRevision, string $operationId, string $source = 'internal'): array;
setForStudents(array $studentIds, $restricted, array $expectedRevisions,
    string $operationId, string $source = 'internal'): array;
```

Mutations require a persisted authenticated Web-guard type-2 Admin, rechecked under lock, independent of permission names/role IDs. All existing type-2 Admins are eligible; no account is created or changed. Actor IDs cannot be supplied by callers. State reading is an internal identity lookup, **not** ownership authorization.

Explicit unique IDs only, maximum 200 per atomic batch. Every target needs its expected revision (zero if absent). IDs/revision maps are sorted/canonicalized for stable request fingerprints. Sources are bounded ASCII identifiers; operation IDs are UUIDs. Invalid targets, stale revisions and conflicting token reuse produce field-keyed ValidationExceptions; unauthorized actors produce AuthorizationExceptions. SQL failures propagate, never become a successful/unrestricted state.

Student locks are ordered. State, actual transition events and the receipt commit/roll back together, with deadlock retry. No-op actions preserve the prior revision/last modifying actor and generate only a receipt. Identical retries return the original result with `replayed=true`, not a claim about the current state after subsequent changes. Changed actor/payload/source using the same UUID conflicts.

`StudentGradeVisibility::decide($studentId, Illuminate\Http\Request $request)` returns an immutable `StudentGradeVisibilityDecision` with `allowsGrades()`, `reason()` and `toArray()`. Reasons: `global_blocked`, `individual_blocked`, `allowed`, `invalid_student`, `unavailable`. No actor, audit, reason text or administrative metadata is exposed by this DTO. `allowed` is visibility eligibility only: callers must still enforce ownership/context/publication.

Global denial short-circuits with no restriction queries. When globally enabled, a single indexed student/state join distinguishes absent state from an invalid identity. Missing/broken state storage fails closed. Reuse the actual current Request for at most one committed-state lookup per target/request; no static/container or cross-request cache exists. Reads inside a database transaction intentionally bypass memoization so rolled-back state cannot survive in the cache. A successful management operation invalidates the bound current Request's state cache. Do not reuse a Request object for separate CLI jobs/HTTP requests.

`StudentResultsVisibility` is entirely unchanged: its existing `enabled()`, publication predicate and JSON adapter remain global-only. There are no new call sites in existing routes, views, APIs or shared academic services. Individual restrictions therefore are **not yet enforced on Student pages** in Phase A.

## Activation and rollback

No new enablement flag or automatic activation is added. Schema presence alone does not connect this foundation to Student output. Phase B must explicitly integrate the decision and verify readiness of all three tables, while preserving all existing authorization/publication controls. Phases B/C/D require separate approval.

Only disposable test databases received the named migration. A future operational deployment requires an approved backup, explicit migration path, schema/registration verification and channel-by-channel acceptance. Never run blanket pending migrations.

`down()` removes an empty foundation in FK-safe order. Any state row, audit event **or no-op receipt** blocks rollback before dropping anything. Once used, preserve tables/history and forward-fix. Before rolling back to application code which ignores individual restrictions, set the existing global switch to blocking (`STUDENT_RESULTS_PAGES_ENABLED=false`) through approved operations and verify effective runtime configuration. Otherwise old code could expose restricted results. No such configuration action was performed here.

## Verification

The fixture test class asserts SQLite `:memory:` or a guarded random `aladham_grade_visibility_test_*` database. Its migration, fixtures, triggers, concurrent workers and deletion checks never target the school DB. The MariaDB launcher uses only SELECT metadata from the operational connection, then creates a new empty fixture DB; it copies no school records. Temporary storage and test caches remain outside school storage. Existing academic/financial regression suites are run separately with isolated fixtures.

```powershell
# SQLite: ALADHAM_TEST_STORAGE must be a nonce-protected temporary test root.
C:\php74\php.exe vendor/phpunit/phpunit/phpunit --do-not-cache-result --process-isolation tests/Feature/StudentGradeVisibilityFoundationTest.php
# Guarded MariaDB fixture, including physical row-lock overlap and FK/type checks:
C:\php74\php.exe tests/Integration/student-grade-visibility-mariadb.php --create-disposable-database
```

No browser management flow is available to test in Phase A by design. No live Student blocking, Admin UI or mobile protection is claimed.

Completed local checks: foundation SQLite 14 tests / 143 assertions (two MariaDB-only skips); disposable MariaDB 14 tests / 178 assertions, including two-process lock overlap, migration registration/repeat/up/down, incompatible parent rejection and six RESTRICT FKs. The wider isolated regression run completed 301 tests / 7,565 assertions with three intentional skips (two MariaDB-only checks plus the opt-in large media disk test). No failures. Ordered-row fingerprints matched across 24 operational academic/identity/financial/content tables before and after testing.

All seven new PHP files lint; all eight Phase A files pass strict UTF-8/no-BOM and whitespace checks. Repository-wide `git diff --check` reports existing trailing whitespace in the separately modified `public/teachers_2/assets/js/lesson-upload-selection.js:98`; that pre-existing user change is not edited or included in Phase A.
