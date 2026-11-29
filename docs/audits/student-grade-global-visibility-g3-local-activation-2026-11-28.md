# Global grade visibility - G3 local activation

2026-11-28. **GO: G3 activated locally; stored and effective global visibility remain OFF.** This is not production activation or deployment approval. No real ON/OFF test was performed.

## 1. Final state

| Item | Verified final value |
| --- | --- |
| Project | `C:/Users/Lenovo/Desktop/aladhamedu` |
| Database | `127.0.0.1:3306 / aladham_oct`, local XAMPP MariaDB 10.4.32 |
| Mode | `STUDENT_RESULTS_GLOBAL_MODE=database` |
| Environment allowance | `STUDENT_RESULTS_PAGES_ENABLED=true` |
| Emergency override | Inactive; setting the allowance false remains an emergency DENY |
| Stored state | OFF, singleton 1, revision 1 |
| Effective state | OFF, reason `database_denied` |
| Admin control | Enabled for authorized persisted type-2 Admins |
| Individual restrictions | Original identity-based state/audit/receipts unchanged |
| Configuration cache | Absent, as before; see the existing cache-command limitation below |

The true environment allowance is **not** a global ON operation. The database remains OFF, so Students and existing globally gated API consumers remain blocked. Future Admin ON still respects individual Web restrictions, ownership, publication and academic rules.

## 2. Preflight and recovery backup

Confirmed the effective Laravel connection, server data directory resolving to `C:/xampp/mysql/data`, listener PID 5968 and local XAMPP executable. No remote/production connection or database synchronization was used. PHP is `C:/php74/php.exe`, version 7.4.33; Laravel is 7.30.6. The port-8000 router references this exact project. XAMPP Apache serves its unrelated default htdocs, not this application. There were no other serving Laravel workers for this installation; the editor language server was left alone.

Before DDL: effective legacy/OFF verified independently in CLI, authenticated actual HTTP and Student HTTP-kernel checks; all three global tables/owned trigger names and migration registration absent; 172 InnoDB tables; users key BIGINT unsigned; CREATE/REFERENCES/TRIGGER permissions available; no active transactions or conflicting school work at the migration gate. Approximately 17 GiB was free against approximately 88 MiB of existing table/index allocation. Existing strict SQL mode, including NO_ZERO_DATE, was preserved.

New protected backup directory:

```text
C:\Users\Lenovo\.codex\backups\grade-global-g3-2026-11-28-e00a876256ba4561b5814e0e474752cb
```

Dump: `aladham_oct-before-global-g3.sql`, **70,821,575 bytes**.

SHA-256:

```text
39958902b44c0a1fdcc965d52ebc56fda8a6ab6e414448b6efdd0b16edcdaf75
```

Restored into **`aladham_g3_backup_verify_1847436e5fee20f0`**, a separate local verification database, using the source database's `utf8 / utf8_general_ci` defaults so trigger metadata also matches. Verified **all 172 tables, 347,471 rows, full row fingerprints, complete schemas, migration registry and four existing triggers**. Routines/events were empty. The source database also matched its snapshot after the restore. Backup hash was checked again at final preservation verification. No operational restore or blanket migration occurred.

The backup directory is restricted to the current Windows user and SYSTEM. It retains original environment/configuration recovery copies, verification metadata and fingerprints. Temporary client credentials were removed. These backups contain sensitive school data and must not be put in public_html, Git or a public download directory.

## 3. Migration and explicit initialization

Executed only:

```powershell
& C:\php74\php.exe artisan migrate --database=mysql --path=database/migrations/2026_11_27_000001_create_student_grade_global_foundation.php
```

Result: success, registration **id 59 / batch 30**, exactly once. Verified exactly three new global tables, five exact RESTRICT foreign keys and four owned BEFORE integrity/append-only triggers. All original rows/schemas/objects were preserved apart from the approved registry increment. No zero-date/default/SQL-mode workaround was required.

While still in legacy mode, re-read the actual effective Boolean as **false**. Resolved existing persisted **Admin id 1, `الإدارة`, type 2** and called G1 `initializeFromCurrentConfig(capturedBoolean, UUID, 'activation')` under that identity. No account was created, reset or fabricated; no page-load side effect initialized storage.

- State: id 1, enabled false, revision 1, updated_by 1.
- Audit: event id 1, kind `initialize`, previous value NULL / revision 0, new value false / revision 1.
- Receipt UUID: `80d8d998-097a-49aa-9449-271970864b26`.
- Source: `activation`; raw application timestamp: `2026-11-28 18:38:01`; Admin display uses Asia/Damascus.
- Exactly one row in each global table; receipt/audit/state anchors match. There are no subsequent ON/OFF or no-op receipts.

Confirmed actual HTTP visibility remained OFF after initialization while the UI was still inactive in legacy mode.

## 4. Configuration cutover and runtime

Changed **only two local `.env` keys**: appended database mode, then changed the existing emergency allowance false to true after all database-DENY gates passed. The edits were guarded and atomically replaced the environment file; all unrelated bytes/configuration were preserved. `.env.example` was not edited.

First stage: database mode + environment false + stored OFF. Authenticated actual HTTP status and all 11 persisted Admin HTTP-kernel status reads confirmed database mode, effective OFF and emergency active. The current/historical Student pages remained available without earned-grade access. Seven live globally gated API responses remained blocked with identical response-body hashes.

Second stage: only after those checks, environment allowance true with database stored OFF. Actual HTTP status confirmed database mode, emergency inactive, stored OFF revision 1 and effective OFF. The switch became operable; audit loaded. The same seven live API responses remained byte-for-byte blocked. No real global POST was used to demonstrate ON/OFF.

### Existing config-cache limitation

`artisan config:cache` failed because `routes/web.php:24` unconditionally defines `paginate_num`; Laravel's fresh-configuration bootstrap loads that route file a second time in the same process. **This pre-existing route was not modified.** The attempted cache build left `bootstrap/cache/config.php` absent, matching the baseline.

Used the approved cache-free runtime refresh instead: verified and retired only the local artisan serve launcher **4528** and PHP serving worker **17924**, then started the same project/PHP router on loopback with grade-related inherited environment variables removed. Current serving PID at verification: **7308**. MySQL, Apache, editor processes and their configuration were untouched. No PHP ini or server-wide setting changed.

The actual serving command is:

```text
C:\php74\php.exe -S 127.0.0.1:8000 C:\Users\Lenovo\Desktop\aladhamedu\server.php
```

Working directory: `C:\Users\Lenovo\Desktop\aladhamedu\public`. It runs hidden with private stdout/stderr under the evidence directory. The worker has no OPcache module. Authenticated TCP status proved it read both stages correctly; no CLI-only configuration assumption or stale artisan-parent environment was accepted as proof. Final resolved configuration matches the original in every field except the two approved global keys.

**Local operation is verified without config caching.** A separately approved small fix is needed before relying on `config:cache` in a deployment workflow. This report does not claim that command or production deployment is ready.

## 5. Web/API and Admin acceptance evidence

Used a normal, non-remembered login to an existing authorized local Admin account, through the real public login form/CSRF flow. Credentials were hash-checked locally, sent only to `127.0.0.1:8000`, never printed and never reset. Actual TCP GETs verified the Admin page, status endpoint and audit before and after cutover. The page has one global panel, switch OFF/enabled, confirmation modal, CSRF field and existing 25-row individual management list. Delivered global JavaScript/CSS both return 200 and match the tested source hashes.

HTTP-kernel checks additionally use process-only authenticated existing accounts, temporary compiled views/logs, array sessions and PDO READ ONLY transactions. All **11 real persisted type-2 Admins** read active status successfully. Available guest/Student/Teacher/Officer denial checks return 403 before global-table queries. Supervisor and other role boundaries are covered in disposable regressions, not claimed as real-account browser tests.

Student 748 current quiz/exam and Academic Record/list/detail requests return 200, including historical placement 383, with the global policy OFF. The stored original academic data remains intact. No active linked Student account with a completed, individually published `exam_result2` sample was found by the read-only selection using `Student::operational()`; none was fabricated or published. Published/unpublished direct-result and ON cases are verified in isolated HTTP fixtures, not falsely claimed against real school results.

Actual TCP API comparisons covered:

- `/api/dashboard/student/main_quize/132/748`
- `/api/dashboard/student/main_exam/132/748`
- `/api/dashboard/student/exam/view_quize/2569/1068`
- `/api/dashboard/student/medals/748`
- `/api/dashboard/student/graduate/748/132`
- `/api/quize/748/409/1`
- `/api/exam/748/409/1`

All return the same blocked status/code/body hashes before and after cutover. Other existing globally gated consumers retain the same G1 provider; source audit found the raw allowance is read only by its configuration entry and shared global provider. Isolated Web/API regressions cover publication, ownership, historical/transfer contexts, zero/null grades, participation and homework. The legacy GET `get_student_quest_exam` can start an attempt, so it was not invoked against real records; assessment participation/mutations use disposable fixtures only.

The temporary actual-HTTP verification session was closed by removing only its verified owned session file, not calling the legacy logout controller or rotating account remember tokens. Reusing its stale cookie returned 403. Its private cookie jar was removed; other sessions and account rows are unchanged. No Student FCM tokens were removed.

## 6. Regression and performance

| Suite | Result |
| --- | --- |
| Broad isolated regression before activation | 360 tests / 11,271 assertions; no failures/errors; four expected skips |
| Broad isolated regression after activation | 360 tests / 11,271 assertions; no failures/errors; same four expected skips |
| Admin global/individual MariaDB, before and after activation | Each run: 25 tests / 661 assertions |
| Combined B1/B2/P1/P2/G1/G2 registered Web/API MariaDB, before and after | Each run: 30 tests / 1,557 assertions |
| G1 global foundation MariaDB | 14 tests / 154 assertions, including actual concurrency, FKs, triggers and migration safety |
| Individual foundation MariaDB | 14 tests / 178 assertions, including metadata and row-lock concurrency |
| Supervisor MariaDB | 9 tests / 1,716 assertions, including global ON/OFF academic access |
| Frontend | All 20 Node files passed |
| Final static checks | All 14 relevant PHP files lint clean; `.env` and this report are valid UTF-8 without BOM; `git diff --check` passed (existing line-ending warnings only) |

Overlapping suites are not summed as unique cases. Three SQLite skips are MariaDB-specific and covered by the dedicated runs. The opt-in 2040 MiB media stress test was not repeated for this activation. All write tests use guarded disposable databases and temporary storage, never aladham_oct. Post-activation fixture processes explicitly set a legacy baseline environment, while the G1/G2 tests select database mode for their combinations; these process-only fixture defaults do not change the serving runtime or local `.env`.

P1 notification indexes/data and P2 reader implementations are unchanged. Read-only HTTP-kernel query counts show the expected **one** global-policy read per Student request after the environment allowance:

| Route | Before | After | HTTP |
| --- | --- | --- | --- |
| Student 748 quiz list | 107 queries / 0 global | 108 / 1 global | 200 |
| Historical detail 383 | 55 / 0 global | 56 / 1 global | 200 |

No per-student growth was introduced. This is query/kernel evidence, not graphical-browser performance measurement.

## 7. Preservation and exact changes

Full final comparison verifies original **347,471 school rows** are preserved, including accounts, enrollment/visits, grades/results/reports/files, individual restrictions/audit/receipts, all **262,922 notifications/read states** and finance. Original 172 table schemas and existing objects remain intact, apart from the approved migration-registry auto-increment effect. There are now **175 tables / 347,475 rows**: exactly three initialization rows plus one migration row were added. Eight triggers comprise four unchanged existing triggers and four approved new ones. The new global event counter advances normally to 2 after event 1.

Compared 2,285 pre-existing source entries: only `.env` differs, exactly in the two approved grade keys. All application controllers/services/routes/views/tests/migration files, P1/P2/G1/G2 and `.env.example` are unchanged. No uploaded content was moved, renamed or deleted. No real grade, account, publication, individual restriction, enrollment, notification state or financial row was edited.

Application/workspace files changed in G3:

- `.env`: the two explicitly approved local keys only.
- `docs/audits/student-grade-global-visibility-g3-local-activation-2026-11-28.md`: this report.

The approved migration was executed, not edited. Configuration cache remains absent. New private backup/evidence files and normal session/view/log I/O are outside application-code changes. No production request, SSH/deployment, commit or push occurred.

Evidence directory:

```text
C:\Users\Lenovo\AppData\Local\Temp\aladham-grade-global-g3-d84f18ef78094721a42ca17d2c9669ff
```

Key evidence: `preflight.json`, `backup-verification.json`, `migration-verified.json`, `initialization-verified.json`, `database-deny-tcp-admin.json`, `database-allow-tcp-admin.json`, `api-database-allow.json`, `database-allow-kernel.json`, `final-preservation.json`, `source-preservation.json`, `query-comparison.json`, fixture logs and `http-session-cleanup.json`.

## 8. Remaining acceptance and security limits

No graphical browser/app session was available. Authenticated actual HTTP and DOM verification **was performed**, but screenshots, mobile visual acceptance, real keyboard/focus behavior and actual modal clicks remain manual checks. On `/SMT/admin/student-grade-restrictions`, inspect desktop/320/390/430px, open the global confirmation and cancel, confirm the all-student/all-year wording, audit link, status separation and unchanged individual search/class/section/pagination. Leave stored OFF during read-only acceptance. Routine ON should be an intentional school decision, not an exposure test.

There was no real ON/OFF or individual restriction mutation. Those functional paths, CSRF, strict inputs, stale revision/UUID conflicts, retries, rollback, publication and role boundaries were exercised on isolated fixtures. Missing/broken active storage and migration rollback safety were not tested by damaging operational tables.

Existing legacy API authentication/ID-based ownership gaps and lack of individual restrictions on mobile/Parent APIs remain deferred. Only the existing globally gated consumers share this global ceiling. Already distributed files, arbitrary grade-bearing attachments and outbound push are not recalled. No broad API/financial/academic redesign or security contract change is implied.

## 9. Recovery and rollback instructions

1. First set **only** local `STUDENT_RESULTS_PAGES_ENABLED=false`. Keep database mode until actual serving processes show emergency active/effective OFF. Do not assume editing `.env` alone overrides an inherited artisan environment or a later config cache.
2. If a config cache exists, clear that specific cache with `C:\php74\php.exe artisan config:clear`. Do not use blanket optimize/cache clearing. Do not run `config:cache` until the constant collision has a separately approved fix.
3. If the actual Web state is stale, inspect the **current** port-8000 listener, executable, router path and launcher ancestry. Refresh only this verified local PHP server in a quiet window, removing inherited grade/config-cache overrides. Start the exact loopback router command above from `public`. PIDs in this report are historical evidence, not safe future kill commands. Do not restart MySQL/Apache or terminate unrelated processes/transactions.
4. Verify authenticated actual `/SMT/admin/student-grade-restrictions/global/status`: database mode, `emergency_denied=true`, `effective=false`; verify blocked Student/API responses. Only after DENY is proven on every serving process consider reverting code or selecting legacy mode. **Never roll back to legacy/old code with the environment allowance true.**
5. Retain global singleton, append-only events and receipts, and all individual restrictions. Populated migration down intentionally refuses; do not blanket rollback, delete audit rows, forge registration or drop tables to disable the feature. Deactivation does not require data destruction.
6. The new dump, original private environment/configuration and verified restore database are available for genuine recovery. Restore into a separate reviewed database first and compare fingerprints. A whole-school operational restore over newer activity requires a new backup, explicit maintenance/recovery review and exact local target verification; it is not the normal feature rollback.

**Final verdict: GO for the approved local G3 activation, with global OFF.** The actual local Admin switch is available; immutable history and independent restrictions are preserved. Graphical acceptance and the separate config-cache compatibility fix remain explicit limitations. Hosted production is untouched and requires its own approval, backup and runtime/privacy gates.
