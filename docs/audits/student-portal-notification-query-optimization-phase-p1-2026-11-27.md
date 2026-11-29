# Student Portal notification query optimization - Phase P1

2026-11-27, Asia/Damascus. Implementation and disposable verification only. **NOT applied to `aladham_oct`. P2 and global-switch work are excluded.**

## 1. Finding and unchanged contract

Read the preceding performance investigation and inspected the actual Student shell, `App\Notification`, notification writers/readers, legacy fixture schema, migration inventory and role/visibility tests. `notifications` is the legacy custom notification table, not `admin_complaint_notifications`; its base table is not created by a current repository migration.

The effective Laravel connection is local **127.0.0.1:3306 / aladham_oct**, MariaDB **10.4.32**, XAMPP `C:\xampp\mysql\bin\mysqld.exe`. School diagnostics used SELECT/SHOW/EXPLAIN inside read-only transactions, then rollback. No operational DML, DDL, ANALYZE, cache clearing or service restart occurred.

Actual table: InnoDB, signed INT primary `id`; nullable signed INT `student_id`, `view` and `type`; `view` defaults to zero. Title/body have existing UTF8MB4 overrides on a legacy latin1 table. No charset/column/data change is included. Only PRIMARY exists. Exact SELECT aggregates found **262,922 rows**, **4,946 distinct student IDs**, **262,892 unread** and **261,468 eligible under the blocked-feed type predicate**. Student 748 has 284 rows, all unread; 1068 has 149, all unread. Metadata estimates 255,384 rows; DATA_LENGTH is 37,289,984 bytes and secondary INDEX_LENGTH is zero.

`students.layouts.app4` performs two queries on every full page:

```sql
SELECT * FROM notifications
WHERE student_id = ? /* plus (type IS NULL OR type NOT IN (3,7,9)) when grades denied */
ORDER BY id DESC LIMIT 100;
SELECT COUNT(*) FROM notifications WHERE student_id = ? AND view = 0;
```

The operational count has `ALL`, no candidate key, approximately 255,384 estimated examined rows. The feed scans PRIMARY while testing student/type. The preceding real HTTP investigation measured 5.5-7.7-second counts and 64-96% notification share; P1 does not repeat those expensive page scans merely to reproduce latency. The measured 16 MiB buffer pool is smaller than this table; it is not tuned here.

**Semantics preserved:** newest 100 owned notifications, NULL types retained, grade-bearing types 3/7/9 filtered according to the existing global AND individual decision; unread count still includes all types. No year/section filter, read-state update, Firebase/push change or positive visibility cache is introduced. The old dropdown markup is currently Blade-commented, but these queries still execute and feed/foreground policy remains untouched. P1 does not enable or remove UI.

## 2. Candidate comparison and chosen indexes

Chosen nonunique BTREE indexes:

```sql
notifications_student_view_idx (student_id, view)
notifications_student_id_idx   (student_id, id)
```

Compared PRIMARY-only, each single candidate, a student-only feed index, and both two-index combinations. A student-only InnoDB secondary index can exploit the appended primary key: it and explicit `(student_id,id)` had the same 4,734,976-byte allocation and no feed filesort here. The explicit definition makes ordering intent clear without extra measured space. A `(student_id,view)`-only feed uses filesort and cannot directly provide global per-student ID order across read states; a student-only index requires table-row access to evaluate unread state. The pair provides both covering counts and ordered student-range feeds without sorting. Do not also add a redundant student-only index. MariaDB documents the underlying optimization in [Extended Keys](https://mariadb.com/docs/server/ha-and-performance/optimization-and-tuning/query-optimizer/extended-keys).

After the actual migration, all 12 sampled plans use an owned secondary key: counts use `notifications_student_view_idx`, `ref`, `Using index`; feeds use `notifications_student_id_idx`, `range`, `Using where`, **no filesort**. For synthetic student 748, estimates fall from the whole table to 315 owned rows; absent identities estimate one and return zero.

## 3. Disposable MariaDB evidence

Guarded opt-in runner creates a new random local database; it refuses cached operational configuration, remote hosts, database URLs/sockets, unsafe names and target mismatches. No operational notification body/name/grade was copied. Fixture columns model actual signed/nullable legacy fields; 262,922 synthetic base rows span 4,946 identities, predominantly unread, plus 300 NULL/mixed-state/type edge rows. Total **263,222**, about 44.6 MiB data. Fixtures also include an absent student, fewer-than-100 feeds, and multiple grade-bearing types. Existing school records are never used as write fixtures.

Two independent benchmark runs passed. Final database: `aladham_notification_p1_68edf886cc9749d4`. Three sequential executions per query per variant, no buffer flush or runtime tuning; medians below include first-after-DDL reads. These are local synthetic driver/fetch timings, **not operational after-index or browser page timings**.

| Query / synthetic student | PRIMARY only, ms | Chosen pair, ms | Output |
| --- | ---: | ---: | --- |
| 748 unread | 581.501 | 1.239 | 315, unchanged |
| 748 feed | 489.038 | 3.917 | 100 IDs, same descending order |
| 748 blocked feed | 537.862 | 6.083 | 100 IDs, same descending order |
| 4946 unread | 611.195 | 0.809 | 54, unchanged |
| 4946 feed | 1,694.654 | 2.650 | 54 IDs, unchanged |
| 6000 mixed-state unread | 625.396 | 0.793 | 75, unchanged |
| Absent student unread | 601.525 | 0.757 | zero |
| Absent student feed | 1,498.234 | 0.733 | empty |

| Candidate | Secondary bytes | Median 748 count/feed, ms |
| --- | ---: | --- |
| PRIMARY only | 0 | 581.501 / 489.038 |
| student/view only | 5,783,552 | 1.602 / 3.061, feed filesort |
| student only | 4,734,976 | 3.542 / 3.068 |
| student/id only | 4,734,976 | 4.908 / 3.110 |
| student/view + student | 10,518,528 | 1.216 / 4.047 |
| student/view + student/id | 10,518,528 | 1.239 / 3.917 |

The pair adds about **10.03 MiB** in this fixture. Individual candidate-changing ALTERs took 1.42-2.51 seconds; initial actual migration plus migration registration took 2.79 seconds. This is not a guaranteed operational lock duration. A first feed read after DDL reached 88.5 ms, so warm medians are not a cold-cache guarantee.

Three identical 1,000-row insert loops per variant were rolled back. PRIMARY-only ranged 543-609 ms; chosen pair 456-572 ms; the other pair 604-779 ms. Noise/order/cache effects preclude a credible percentage write-overhead claim. Two secondary BTREEs necessarily add insert/delete/read-state-update maintenance, redo and buffer demand; no concurrent throughput or hosted-capacity claim is made.

Across all variants and the actual migration/retries, complete ordered row payloads, unread counts and SHA-256 signatures agreed. Full fixture row digest remained `62c141c3eb4c23b200d7db72f7914c0ba1ca2921fe519d043e202cb93b28b0e4`. **243 benchmark/migration assertions pass**, including real targeted Artisan registration, nonunique definitions, exact-state retry, down/up, and conflicting/partial-index refusal without modifying rows. First independent candidate-only run passed 222 assertions.

## 4. Files and regression verification

Only P1 additions/edits:

- `database/migrations/2026_11_26_000002_add_student_notification_read_indexes.php`: two nonunique indexes, InnoDB guard, exact-definition/partial-state checks, one INPLACE/NONE ALTER, session metadata-lock timeout restored in finally; down drops only the two exact owned indexes.
- `tests/Integration/student-notification-index-mariadb.php`: opt-in guarded synthetic benchmark and actual migration checks; retained disposable database/evidence.
- `tests/Concerns/StudentNotificationIndexChecks.php`: real Student route/controller/shared shell before/after index equivalence in all four global/individual states, feed ownership/order/type filter and unchanged badge-count query.
- `tests/Feature/GradebookSafetyTest.php`: one additional test-trait import only, preserving its pre-existing unfinished changes.
- This report.

No application controller/service/model, route, Blade, CSS/JS, Gradebook JSON/status, environment or permission file is changed by P1.

| Verification | Result |
| --- | --- |
| Broad isolated SQLite Gradebook, Student privacy, Teacher/Admin/Supervisor, history/transfers, visits, follow-ups, timetable, content and workspace suites | **338 tests / 10,081 assertions**, no failures/errors, three expected skips: two MariaDB-only checks and opt-in large media |
| New real-shell SQLite HTTP equivalence regression | **1 test / 623 assertions**, pass; 16 authenticated fixture GETs across Dashboard and quiz listing, both index states and all four privacy combinations |
| MariaDB foundation/concurrency | **14 tests / 178 assertions**, pass |
| MariaDB Admin current-year listing, authorization, CSRF, actions and audit | **15 tests / 394 assertions**, pass |
| MariaDB Supervisor authorization and grade boundary | **8 tests / 1,705 assertions**, pass |
| MariaDB combined existing visibility + notification HTTP regression | **18 tests / 1,130 assertions**, pass, DB `aladham_grade_visibility_test_fd8750afb6180448` |
| Final MariaDB notification/Dashboard regression, including the additional Dashboard assertions | **1 test / 624 assertions**, pass, DB `aladham_grade_visibility_test_00f347e14c258d3c`; same real migration, Student route/controller/shared Blade and four privacy states |
| Disposable metadata-lock contention and exact scoped Artisan rollback/reapply | **10 checks**, pass: another connection holds a table metadata lock; migration refuses with error 1205 after 10.02 seconds, no partial indexes, original session timeout restored, successful retry after release; scoped CLI rollback removes only owned indexes/registration, reapply restores both, original ordered row fingerprint unchanged |
| Relevant frontend save/continuity/restrictions/transfer checks | **4 Node test files**, pass |
| PHP syntax / shared Blade rendering | Modified PHP files lint successfully; actual shared Blade compiles/renders into isolated test storage, not the operational view cache |

School preservation: all **172 tables' row counts and sorted row-multiset SHA-256 fingerprints match** the preceding investigation, including notifications, restriction/audit/receipt tables, accounts/enrollment, grades/history and finance. Final school SHOW INDEX still contains only PRIMARY and the P1 migration registry count is zero. Existing tracked unrelated changes and `.env`/`.env.example` are preserved. No API contract changes.

Initial diagnostic test failures were fixture deficiencies, not school/application fixes: the generic test scaffold used TEXT notification identity/type columns, and lacked the Dashboard's `teacher_events` table. The new focused fixture matches the inspected INT types and adds an empty events table only inside disposable tests. A legacy badge-HTML assertion was removed because its markup is commented out; the actual executed count query is asserted instead. Row-digest checks use the original PDO representation consistently, avoiding driver scalar-conversion false differences. Final reruns above pass. No production/school schema or page was altered to accommodate tests.

Evidence root: `%TEMP%\aladham-notification-p1-660ed95e49004f089ddc081252359c45`; pointer `%TEMP%\aladham-notification-p1-root.txt`. Final benchmark JSON is under `%TEMP%\aladham-gradebook-2a-dbf9365415084d57cb706ba0eb0ca261`. HTTP harness reuses existing fixture tests with temporary MariaDB key-type/connection/quoting adapters; it does not replace real routes/controllers/shared Blade or create school identities. No browser surfaces/sessions are available; graphical/login/network acceptance is pending, not inferred from HTTP tests.

Reproduce synthetic benchmark only on an approved local development instance:

```powershell
& C:\php74\php.exe tests/Integration/student-notification-index-mariadb.php --create-disposable-database
```

This creates a disposable database and temporary storage, not school migrations. Retained fixtures must be reviewed/removed separately, never by a broad database-name wildcard.

## 5. Local activation safety - approval still required

**Do not run the following during P1. No blanket migrate or blanket rollback.** Adding indexes changes access paths immediately; no config/view cache clear, environment edit, application release or restart is needed for P1.

Preflight at the eventual execution time:

1. Obtain explicit owner approval and a quiet local window. Verify the effective Laravel mysql host/port/database, any cached configuration and database URL/socket overrides without printing credentials. Confirm `SELECT DATABASE(), VERSION(), @@hostname` is the intended local XAMPP instance, not a tunnel/hosted server. This report does not authorize production.
2. Create a **fresh full backup** including migration registry, schema/data, triggers/routines/events; use a coordinated snapshot/write quiescence if any tables are nontransactional. Preserve storage files; this migration does not touch them. Use secure credentials/prompt, never a password in a command or report. For a verified all-InnoDB local schema, a compatible example is:

```powershell
& C:\xampp\mysql\bin\mysqldump.exe --host=127.0.0.1 --port=3306 --user=VERIFIED_LOCAL_USER --password --single-transaction --quick --routines --triggers --events --hex-blob --default-character-set=utf8mb4 --result-file="APPROVED_BACKUP_DIRECTORY\aladham_oct-before-notification-p1.sql" aladham_oct
```

Use a real protected backup directory/user, check exit status and hash/size, restore into a separately named disposable verification database, compare tables/rows/triggers and samples. Do not test recovery over `aladham_oct`. `--result-file` avoids PowerShell output-redirection encoding damage.

3. Existing recovery evidence is **not a fresh activation backup**: `C:\Users\Lenovo\.codex\backups\grade-visibility-phase-d-20261126-203023-47ce4cfdf9204b89a2192b4f8a6423a4\aladham_oct-before-grade-visibility.sql`, 70,816,272 bytes, verified SHA-256 `453bf256be7591c23f311f0d2470cb24c8612e8d77b7da69a096b1c7ce692a0c`. P1 rechecked its hash and retained restore's 169 tables/four triggers; the prior restore verification recorded 347,464 rows and matching definitions. It predates the three visibility tables/current restriction state. **Create/restore-verify a new backup before activation.**
4. Recheck engine/size, exact columns, SHOW INDEX, registry and available space on datadir AND tmpdir volumes. Here both resolve to C: (`C:\xampp\mysql\data`, `C:\xampp\tmp`); roughly 13 GiB was free. Allow generous temporary/online-DDL-log headroom beyond the measured 10 MiB final indexes; a conservative local floor is 1 GiB free, not an engine guarantee. Do not proceed if disk pressure or recovery errors appear.

```sql
SELECT ENGINE, TABLE_ROWS, DATA_LENGTH, INDEX_LENGTH, DATA_FREE
FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='notifications';
SHOW CREATE TABLE notifications;
SHOW INDEX FROM notifications;
SELECT migration,batch FROM migrations
WHERE migration='2026_11_26_000002_add_student_notification_read_indexes';
SELECT COUNT(*) FROM information_schema.INNODB_TRX
WHERE trx_mysql_thread_id<>CONNECTION_ID();
```

Currently zero other active transactions, neither owned index, and no migration registration were observed. These are point-in-time facts: recheck. Stop on partial/conflicting definitions, unexpected equivalent manual indexes, missing/mismatched registration, long transactions or other DDL; review rather than dropping/rebuilding or adding duplicate indexes blindly.

5. Online secondary-index construction still requires metadata locks and consumes I/O/CPU. `ALGORITHM=INPLACE, LOCK=NONE` refuses a stronger locking/copy fallback on this tested MariaDB/InnoDB combination. The migration temporarily sets **session** `lock_wait_timeout=10`, then restores it. This limits lock acquisition waits, not total build time or downtime. Do not kill transactions, alter server settings or retry endlessly. MariaDB 10.4 DDL is not application-transactional/crash-atomic; after any error/crash verify both indexes AND migration registration before retry. Exact complete definitions permit a harmless retry; partial/conflicting state fails closed for review. See MariaDB's [INPLACE operations](https://mariadb.com/docs/server/server-usage/storage-engines/innodb/innodb-online-ddl/innodb-online-ddl-operations-with-the-inplace-alter-algorithm) and [metadata locking](https://mariadb.com/docs/server/reference/sql-statements/transactions/metadata-locking).

After approval and backup verification, from the verified project root run only:

```powershell
& C:\php74\php.exe artisan migrate --database=mysql --path=database/migrations/2026_11_26_000002_add_student_notification_read_indexes.php
```

6. Confirm both nonunique exact indexes, one migration registration, unchanged notification row count/fingerprints and improved EXPLAINs for both privacy states. Load authorized Student Dashboard/lessons/results/history; compare feed IDs/order/unread count and permissions with the captured baseline. Inspect logs, time a few sequential reads, check normal Teacher/Admin access. Do not mark notifications read or alter a real restriction as a smoke test. Never infer hosted performance from this local test.

## 6. Rollback / abort plan

- Before execution: simply leave this migration unapplied. Existing runtime remains unchanged; existing scan latency remains until separately approved activation.
- On lock timeout/error: stop, inspect SHOW INDEX/registry/disk/transactions, retain diagnostics privately. Do not change the algorithm, force a lock, delete records or edit the registry to pretend success. Resume only after reviewed state and approval.
- After successful activation, reverting the indexes affects performance only. Verify this P1 migration is the **latest migration/sole intended rollback target**, both owned definitions still match, and a quiet window exists. Then:

```powershell
& C:\php74\php.exe artisan migrate:rollback --database=mysql --path=database/migrations/2026_11_26_000002_add_student_notification_read_indexes.php --step=1
```

- Laravel 7 chooses the last migration before filtering paths: if another migration has run since P1, **stop and prepare a separate exact rollback**, do not increase `--step` or run a blanket rollback. The guarded down method removes only the two matching indexes, never the table/data or visibility foundation. Verify index absence, registry removal and unchanged rows. It uses the same bounded online DDL safeguards. Returning to scans is expected; there is no data restore/notification regeneration required for a normal rollback.

## 7. Recommendation and scope boundary

**GO for separately approved local index activation, conditional on a fresh recoverable backup and renewed preflight. NOT activated now.** Evidence supports reducing notification scan latency substantially; the exact school request improvement remains unmeasured until approved application. No browser acceptance or production readiness guarantee is claimed.

No notification cleanup, caching-policy change, Firebase change, buffer-pool tuning, P2 batching/index work, global switch or school-data modification is included. Other known quiz/history query growth and frontend costs remain deferred. Stop here and await owner approval before any operational migration.

Separate pre-existing hardening note, not a P1 change: `studentscontroller::read_notification($id)` uses `Notification::find($id)` then updates `view`, without checking the notification's student owner. Its Student-only GET route does not carry a `student_id` for the middleware's identity check. No operational mark-read request was executed. Indexing neither creates nor fixes this mutation-authorization issue; scope a separate ownership/method hardening task rather than claiming a full notification security repair here.
