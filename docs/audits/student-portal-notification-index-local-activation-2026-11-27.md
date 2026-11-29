# Notification indexes - verified local activation

2026-11-27. **P1 locally activated and verified on `127.0.0.1:3306 / aladham_oct`.** The first attempt failed safely on a legacy zero-date default. After explicit owner approval, a narrowly corrected migration passed disposable tests and succeeded locally. No production activation, P2, global-switch work, environment edit, cache clearing, service restart, commit or push.

## 1. Preflight and recovery point

- Bootstrapped Laravel target: **127.0.0.1:3306 / aladham_oct**, MariaDB **10.4.32**, hostname `DESKTOP-TBR5S6P`. The listener is local `C:\xampp\mysql\bin\mysqld.exe`; no remote/URL/socket override. Configuration is uncached. Global grade visibility remains **false**.
- **172 InnoDB tables**, zero views/routines/events, four triggers. No competing transactions/statements, partial indexes or existing P1 registration at either immediate guard. Approximately **13.1 GiB free** on C:, covering datadir/tmpdir. No forced locks or killed connections.
- Initially `notifications` had only PRIMARY: **262,922 actual rows**, 37,289,984 data bytes, zero secondary-index bytes. Its legacy zero-date `updated_at` default is preserved.

**NEW complete protected backup**, current Windows user access only:

```text
C:\Users\Lenovo\.codex\backups\notification-p1-local-20261127-221306-b55a40aeb797446fbc8a8c6d333fe2d6\aladham_oct-before-notification-p1.sql
```

- **70,821,389 bytes**, SHA-256 **`6d2042beb36708d8f10624b9a23bfa25b2228ae2a07caea8991c258598658549`**.
- Compatible MariaDB dump: single transaction/quick, routines, triggers, events, hex-blob, UTF8MB4, direct result file. No credentials in arguments; temporary protected client credentials removed.
- Successfully restored into **`aladham_p1_backup_verify_8fb490ed7eef2934`**: **172 tables / 347,470 rows**, full table definitions, every table's sorted row-multiset SHA-256, four trigger definitions/metadata, zero routines/events match. `verification.json` and `table-fingerprints-and-schema.json` accompany the dump.
- First restore database used UTF8MB4 database defaults, causing only trigger `DATABASE_COLLATION` mismatch while table data/schemas matched. Activation stopped; a second complete restore with exact source defaults **utf8 / utf8_general_ci** passed everything. Both verification databases are retained, not used for mutation tests. Preserve database defaults in future restores too.
- After the failed first migration, every school row/schema/object still matched this backup. Immediately before the approved retry, the guard reverified backup hash, full 172-table snapshot, corrected migration SHA, indexes/registry, quiet state and disk. A replacement dump was unnecessary because the fresh verified recovery point was still exact.
- Uploaded storage was untouched. This is a database recovery point, not a claim of a fresh media-file backup.

## 2. Initial failure and owner-approved correction

Only the following explicit command was executed: once initially, once after explicit approval and retesting. No blanket migration/rollback or alternate operational DDL.

```powershell
& C:\php74\php.exe artisan migrate --database=mysql --path=database/migrations/2026_11_26_000002_add_student_notification_read_indexes.php
```

**First attempt:** exit 1, about **9.96 seconds**, MariaDB **1067 Invalid default value for `updated_at`**. No partial indexes, registry entry or school row/schema/object change. This was not lock error 1205, permissions, disk failure or corrupt student data.

Laravel's strict session mode contains `NO_ZERO_DATE`; MariaDB revalidates the legacy `updated_at DEFAULT '0000-00-00 00:00:00'` during additive index DDL. The prior synthetic benchmark had a valid timestamp default, missing this exact legacy compatibility case. See MariaDB [SQL modes](https://mariadb.com/docs/server/server-management/variables-and-modes/sql_mode) and [ALTER TABLE](https://mariadb.com/docs/server/reference/sql-statements/data-definition/alter/alter-table).

**Approved migration-only guard**, for up/down:

- Save session SQL mode and lock timeout; omit **only `NO_ZERO_DATE`** on the DDL connection.
- Retain `STRICT_TRANS_TABLES`, `NO_ZERO_IN_DATE`, `ERROR_FOR_DIVISION_BY_ZERO`, `NO_ENGINE_SUBSTITUTION`, existing index/partial-state checks, nonunique definitions, one ALTER, `ALGORITHM=INPLACE, LOCK=NONE`, 10-second metadata-lock wait.
- Restore exact original mode in finally, then timeout in nested finally. No global-mode/configuration/default/timestamp changes.

Original migration SHA-256: `949339779f390c674267154d5a259d9514fec799d96ae90286a606648340e6bd`.
Corrected approved SHA-256: **`2fcb17e84bdd9bd75554e81b6963f5ff438e493dda8624e679b2fc71dc480a4b`**.

**Approved retry: exit 0**, Artisan **9.91 seconds**, whole process **10.80 seconds**. Registered exactly once: **id 58, batch 29**.

## 3. Verified schema, data and plans

Exact nonunique BTREE indexes, alongside unchanged PRIMARY:

```text
notifications_student_view_idx (student_id, view)
notifications_student_id_idx   (student_id, id)
```

- Secondary-index bytes **10,518,528**, approximately 10.03 MiB; data bytes remain 37,289,984. Final size is not peak online-DDL headroom.
- All **171 non-registry tables' counts/row fingerprints unchanged**, including all **262,922 notifications/read states**, grades, accounts, enrollment/history, restriction states/events/receipts and finance.
- Existing migration rows unchanged; exactly one approved row added. All schemas match after removing only the two added KEY lines and permitting migration registry AUTO_INCREMENT advancement. Trigger/routine/event definitions and inventory unchanged.
- Nine before/after payload hashes match for Students **748**, **1068** and an absent identity: count, owned newest-100 feed, privacy-filtered newest-100 feed. Student 748 remains **284 unread**, both feeds the same 100 owned IDs/order/payloads; Student 1068 remains 149 unread. No mark-read route called.
- EXPLAIN count: ALL / about 255,384 estimated rows becomes **ref / notifications_student_view_idx / 284 rows / Using index** for Student 748.
- Ordered normal/blocked feeds use **notifications_student_id_idx**, range by student, about 284 rows, no filesort. No FORCE INDEX or ownership/privacy predicate change.
- Global SQL mode and ordinary Laravel strict mode remain unchanged; normal timeout 86400. Disposable tests observe exact mode inside six successful DDL operations and restoration after success, SQL error and lock timeout.

## 4. Operational before/after performance

Authenticated process-only Student **748 / user 909**, actual routes/middleware/controllers/shared Blade, year 6, room 132, subject 15 and owned historical placement 383. Read-only PDO transactions, array session/cache, temporary views/logs, preserved filesystem/academic roots and effective configuration. **Not graphical browser, JS/push, wire TTFB or LCP measurements.**

Times exclude bootstrap/auth setup. Before: one sample per page, warmed second Dashboard sample. After: both fresh-process samples disclosed. All **HTTP 200 / private no-store**. Results is the legitimate globally blocked-results page, not an enabled grades grid. Both global states/individual restrictions are tested in isolated fixtures, not changed operationally.

| Page | Request before s | Request after s (1 / 2) | Notification SQL before ms | Notification SQL after ms (1 / 2) | Queries before = after |
| --- | ---: | ---: | ---: | ---: | ---: |
| Dashboard | 7.828 | 0.564 / 0.101 | 7,339.13 | 44.55 / 3.64 | 26 |
| Subjects | 8.356 | 0.116 / 0.130 | 8,200.16 | 3.96 / 4.29 | 26 |
| Lessons | 9.428 | 0.376 / 0.122 | 8,740.34 | 5.00 / 21.36 | 29 |
| Quizzes | 11.038 | 1.490 / 1.509 | 8,631.12 | 6.77 / 199.97 | 193 |
| Results | 8.526 | 0.124 / 0.074 | 8,074.52 | 5.20 / 2.41 | 20 |
| Academic Record | 8.335 | 0.142 / 0.069 | 7,879.04 | 9.75 / 2.11 | 21 |
| Historical detail | 15.525 | 4.871 / 5.135 | 9,915.07 | 112.51 / 174.81 | 143 |

Two notification queries per page unchanged; zero restriction-state queries under global false. Cold pre-index Dashboard was 13.623 seconds, not used to inflate the improvement. Post-index bootstrap 147-364 ms. These are diagnostic samples, not percentiles/load tests/hosted predictions; cache/I/O variance remains visible rather than reporting only the fastest sample.

Exact routes:

```text
/SMARMANger/dashboard/student
/SMARMANger/dashboard/student/lessons/748
/SMARMANger/dashboard/student/lesson/lectures/15/132/748
/SMARMANger/dashboard/student/room/main_quizes/132/748
/SMARMANger/dashboard/student/results/748
/SMARMANger/dashboard/student/academic-record
/SMARMANger/dashboard/student/academic-record/383
```

Compared with Nov 26, common queries were already 14 lower BEFORE activation due to the day-dependent schedule helper (six slots/seven lessons/one teacher). Existing data matches the previous P1 snapshot. Do not attribute the calendar difference to indexing. No P2 changes.

## 5. Regression evidence

Every write test used guarded new disposable MariaDB databases or SQLite memory and isolated storage, never the school database or verified restore.

| Verification | Result |
| --- | --- |
| Corrected migration / exact legacy schema | **56 assertions passed**: raw 1067, scoped Artisan up/rollback/registration, retry, unchanged zero/valid timestamps/rows, missing-column 1072, lock 1205 after 10.02 seconds, no partial changes, mode/timeout restoration, only approved mode omission during six successful ALTERs |
| Corrected migration / representative benchmark | **243 assertions / 263,222 synthetic rows passed**: six candidates, outputs/order/hashes, actual scoped migration/retry/down/conflict guards |
| Before activation: combined Student HTTP privacy/notification/history/participation and real Dashboard shell | **18 tests / 1,138 assertions passed** |
| Before activation: MariaDB foundation/concurrency | **14 tests / 178 assertions passed** |
| Before activation: MariaDB Admin/current-year/actions/audit/CSRF | **15 tests / 394 assertions passed** |
| Before activation: MariaDB Supervisor authorization | **8 tests / 1,705 assertions passed** |
| Before activation: broad Student/Teacher/Admin/Supervisor/Gradebook/transfers/history/follow-up/timetable/content | **339 tests / 10,704 assertions**, no failures/errors, three expected skips (two MariaDB-only covered separately, opt-in large media) |
| Frontend save/continuity/restrictions/transfer | **4 Node files passed** |
| After activation: fresh disposable MariaDB Student HTTP suite | **18 tests / 1,138 assertions passed**, database `aladham_grade_visibility_test_0dacb1b6453979c5`; real routes/views, both global states, individual restrictions, notifications, history and participation |
| After activation: full isolated broad rerun | **339 tests / 10,704 assertions**, no failures/errors, same three expected skips; 3.71 minutes; includes Student, Admin, Teacher, Supervisor, Gradebook, academic history/transfers, notification and privacy regressions |
| After activation: frontend rerun | **4 Node files passed**, no failures/skips |
| Final syntax/encoding/diff/source validation | Both changed PHP files lint; all four files strict UTF-8 without BOM/trailing whitespace; `git diff --check` passes; 1,827 pre-existing files hash-checked, only the approved migration differs |

Final school-wide snapshot after profiling and regression tests again confirms all 171 non-registry tables unchanged, the exact two indexes, unchanged schema/objects otherwise, and only registry id 58/batch 29 added. Runtime mode/timeout checks exactly match the pre-activation values; global grade visibility remains false. Real shared Blade compiles/renders in isolated test storage; no operational cache clearing. No application calculations, authorization, publication or notification behavior patched.

## 6. Changed files and evidence

1. `database/migrations/2026_11_26_000002_add_student_notification_read_indexes.php`: approved connection-local zero-date guard, existing index safeguards retained.
2. `tests/Fixtures/student-notifications-legacy.sql`: synthetic actual legacy types/charsets/defaults, no school content.
3. `tests/Integration/student-notification-legacy-schema-mariadb.php`: opt-in disposable migration/rollback/error/locking/mode regression.
4. `docs/audits/student-portal-notification-index-local-activation-2026-11-27.md`: this report.

All unrelated existing working-tree changes preserved. No controller/service/model/route/Blade/CSS/JS/environment/API/JSON/status change by this activation correction.

Protected evidence root:

```text
C:\Users\Lenovo\AppData\Local\Temp\aladham-notification-p1-activation-f3782ebfd7734514a620cfbc96250c72
```

Includes backup/full snapshots, original failure, owner approval/corrected hash, renewed guard, `migration-corrected-execution.json`, `activation-verified.json`, `final-database-preservation.log`, `final-notification-equivalence.json`, before/after HTTP queries, `final-performance-comparison.json`, `final-runtime-settings.json`, `final-source-validation.json`, `http-mariadb-corrected.log`, `regressions-corrected.log` and `frontend-corrected.log`. Profiling uses hashes instead of notification bodies/earned grades; protected backups contain recovery data.

## 7. Rollback and remaining work

No operational rollback needed/performed. If separately approved later, verify this is still the latest/sole rollback target, exact indexes/registration and quiet window. Only then:

```powershell
& C:\php74\php.exe artisan migrate:rollback --database=mysql --path=database/migrations/2026_11_26_000002_add_student_notification_read_indexes.php --step=1
```

Laravel 7 selects latest migrations before path filtering: **stop if another migration has run since P1**, never expand rollback blindly. Corrected down removes only matching indexes and preserves rows/defaults, verified in disposable MariaDB. It returns slow scans, not lost records. No restore over the school database is indicated.

Remaining costs: **193 quiz queries**, **143 historical-detail queries**. Historical second sample: scoped marks read about 2.65 s, result read 0.69 s, marks existence check 0.68 s, plus repeated assessments. Local 16 MiB InnoDB buffer-pool/cache pressure may affect timing; no tuning done. Recommend discussing the documented P2 scope separately; none implemented.

Separate pre-existing security item: `studentscontroller::read_notification($id)` looks up an unowned notification before marking read. Not exercised/changed here; indexes do not fix mutation authorization. Review ownership/method hardening under separate approval.

Graphical authenticated browser acceptance/performance remains pending. HTTP-kernel verification is not browser acceptance. Production needs separate preflight/backup/approval and was untouched. Stop after P1; no P2 or global-switch work.

**Final verdict: P1 LOCAL ACTIVATION COMPLETE AND VERIFIED.** Remaining latency and notification mutation hardening are separate approval scopes, not changes made here.
