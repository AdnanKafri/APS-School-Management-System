# Student Portal performance and global grade control investigation

2026-11-26. **Investigation only. No implementation or activation authorized by this report.**

## 1. Executive summary

1. The measured navigation delay is primarily database work in the shared Student layout, **not the individual restriction lookup**. The unread-notification count alone took approximately **5.5-7.7 seconds**. Together, notification count/feed reads consumed **64-96%** of measured request handling time.
2. `notifications` has no student-filter index. EXPLAIN reports a full scan of approximately **255,384 estimated rows** for the unread count. Its data occupies about **35.6 MiB**, exceeding the configured **16 MiB InnoDB buffer pool**. The small pool is a supporting environmental risk, not a separately proven cause from a tuning experiment.
3. Quiz/history paths have additional, independent problems: **207 queries** for five current quiz definitions; **157 queries** for historical detail; missing result/mark access-path indexes and repeated continuity/relationship lookups.
4. The effective global flag is currently **false**. All profiled Student pages made **zero restriction-state queries**. A separate read-only enabled-policy probe cost **0.64-0.85 ms per new request**, with one indexed lookup; twenty decisions on one Request shared one lookup.
5. An Admin-controlled global setting is feasible. Recommend **Option B: audited database global state, with an environment emergency deny**, using request-local memoization and fail-closed behavior. Approval is needed for actor permissions, one-time environment cutover and existing API-global behavior before implementation.

Only this report is added to the repository. No school-data writes, migrations, cache clearing, runtime restarts, deployment, commit or push occurred.

## 2. Method, runtime and limitations

- Confirmed local target: **`127.0.0.1:3306 / aladham_oct`**, PHP 7.4.33, Laravel 7.30.6. The port-8000 process uses this project's `server.php` and `C:\php74\php.exe`.
- Profiled operational Student **748**, linked user **909**, current year **6 / 2026/2027**, term **20**, section **132**. A current published lesson and this Student's owned historical placement were resolved from stored relationships. No identity, assignment or grade was created or changed.
- Real Laravel HTTP kernel, middleware, controllers and full Student Blade layout, authenticated through a process-only guard. Profiling connections used **SQL read-only transactions**. They were started through PDO, not Laravel's transaction counter, so ordinary Request-level visibility memoization remained enabled rather than being artificially bypassed.
- Temporary sessions/cache/compiled-view/log I/O was redirected inside the CLI harness only. Existing filesystem disk roots, academic/global configuration and Gradebook JSON input files retained their real values. No running HTTP configuration or configuration file changed.
- Seventeen sequential page samples, not concurrent/load testing. Repeated sampling was reduced after identifying the expensive shared scans. No EXPLAIN ANALYZE, ANALYZE TABLE, index creation, database tuning, general/slow-query-log enabling or operational DDL was performed.
- Times below are **instrumented kernel handling/rendering times**, not browser navigation or measured wire TTFB. They exclude fresh process bootstrap, connection/authentication setup and original file-session I/O. DB times include driver execution/fetch time, not exclusively MySQL CPU time. A normal browser session can add a user-provider query.
- Fresh process bootstrap measured approximately **164-204 ms** for page probes; initial preflight was 706 ms. First renders compiled into disposable view storage; their additional compilation cost must not be attributed to the already-cached real application. Warm samples are supplied where available. This is a local baseline, not production capacity evidence.
- No browser surface/session is available. No authenticated graphical acceptance, HAR, JS execution/console timings, LCP, external CDN latency or hosted runtime measurements are claimed.

## 3. Navigation and measured responses

Active flow: `web` -> complaint-role isolation -> `rolestudent` ownership/operational-account check -> `studentscontroller` -> selected view -> `students.layouts.app4`.

The router inventory contains **81 `studentscontroller` registrations**. Dashboard and Subjects are two URLs for the same `lessons()` action. Subjects lead to lecture lists and content; assessment landing leads to current-section quiz/exam lists; Results and Academic Record have separate current/historical paths. Start/save/read-notification/token actions can mutate state and were **not** executed.

All measured pages returned **200**, with the existing private/no-store header and global visibility false. Results therefore measures the authorized **blocked-results page**, not an enabled grade grid. Historical detail still performs substantial history loading before redaction.

Paths are relative to `/SMARMANger`:

| Page / active path | Samples | Kernel time, seconds | Queries/request | DB/driver time, seconds | Notification share |
| --- | --- | --- | --- | --- | --- |
| Dashboard `/dashboard/student` | 2 | 8.147 / 6.010 | 40 | 8.041 / 5.987 | 94-95% |
| Subjects `/dashboard/student/lessons/748` | 2 | 8.125 / 6.071 | 40 | 8.044 / 6.045 | 94% |
| Lessons `/dashboard/student/lesson/lectures/15/132/748` | 2 | 8.606 / 6.208 | 43 | 8.438 / 6.188 | 91-92% |
| Content `/dashboard/student/lesson/lecture/content/15/748/5095` | 2 | 9.016 / 6.036 | 51 | 8.209 / 6.013 | 85-91% |
| Assessment landing `/dashboard/student_exam` | 2 | 8.087 / 7.014 | 32 | 8.021 / 6.994 | 95-96% |
| Quizzes `/dashboard/student/room/main_quizes/132/748` | 2 | 10.475 / 9.708 | 207 | 10.344 / 9.637 | 81-82% |
| Exams `/dashboard/student/room/main_exams/132/748` | 2 | 8.381 / 7.822 | 42 | 8.224 / 7.800 | 91-93% |
| Results `/dashboard/student/results/748` | 1 | 8.322 | 34 | 8.242 | 96% |
| Academic Record `/dashboard/student/academic-record` | 1 | 8.063 | 35 | 7.989 | 96% |
| Historical detail `/dashboard/student/academic-record/383` | 1 | 15.505 | 157 | 15.027 | 64% |

### A. Dominant: shared notification scans

`resources/views/students/layouts/app4.blade.php:149-160` executes these on every full Student page:

```sql
SELECT * FROM notifications
WHERE student_id = ? AND (type IS NULL OR type NOT IN (?, ?, ?))
ORDER BY id DESC LIMIT 100;

SELECT COUNT(*) FROM notifications WHERE student_id = ? AND view = ?;
```

- Dashboard first/warm unread counts: **6,177 / 5,492 ms**; feeds: **1,557 / 159 ms**.
- Historical detail count/feed: **7,696 / 2,200 ms**. These two reads explain **9.896 seconds** of its 15.505 seconds.
- SHOW INDEX finds only the primary key. The count plan is `type=ALL`, no possible key; the feed walks the primary index while testing student/type rather than starting from a student's indexed range.
- Information-schema row counts are **estimates**, not an exact counted population. No extra full notification COUNT was run merely to confirm cardinality.
- The count currently includes all unread notification types, while the blocked feed excludes types 3/7/9. Preserve that existing behavior in a performance-only index change; aligning badge/feed semantics would be a separately reviewed correctness change.

**Recommended first fix, approval required:** test additive nonunique indexes suited to `(student_id, view)` for counting and `(student_id, id)` for the ordered feed, checking existing definitions and exact plans on representative disposable data. Do not delete/archive notifications to solve the scan or cache grade-bearing notification payloads across users.

### B. Additional large scans and academic-reader query growth

- `students_marks` has no student/year/room secondary index. Its approximate data size is **14.5 MiB**. The historical marks read took **3,089 ms**; a base-predicate EXPLAIN walks PRIMARY with no selective possible key. A candidate `(student_id, year_id, room_id)` access path requires isolated verification, not historical data normalization.
- `exam_result2` similarly lacks secondary indexes. Its estimated population is **29,923 rows**; EXPLAIN for student/exam selection is a full scan. The quiz list's initial student-result batch cost **652 ms**. A candidate `(user_id, exam_id)` index needs checking against other existing query shapes and index/write costs.
- The five-definition quiz list repeats continuity resolution. In its 207 queries: **30 room reads, 30 lesson-context existence checks, 30 term reads, 16 schema-table probes**, plus repeated student membership/placement and sibling-result batches. `StudentAssessmentReadService::listing()` calls `AssessmentContinuityService::resolve()` within its definition map; validation revisits sibling contexts. These guards protect original results and cannot simply be removed.
- Historical detail includes **51 individual lesson reads**, **45 assessment-definition reads**, and seven placement-count checks. Existing historical ownership, visit attribution and original publication rules must survive any batching/eager loading.

**Recommendation:** after indexing, batch equivalent definition/context/result reads per request, preload lessons and exams for historical projections, and reuse reliable schema/context metadata within the request. Compare complete DTOs, zero/null values, original IDs, ambiguous attribution, A -> B -> A and privacy/publication behavior, not only totals/query counts.

### C. Smaller repeated shell work and local runtime

- The common shell performs roughly **26-29 view-phase queries**, including three direct current-year reads, two message counts, current term/report settings and another School_data read even where supplied by the controller.
- `studentscontroller::available_schedule()` is invoked by Blade on every page. It already eager-loads limited lesson/teacher fields but then separately fetches each lesson and slot. Dashboard has **six individual lesson and six slot reads**. Batch the same records while retaining language/religion/eligibility checks. The helper is not current-term scoped; changing its academic selection requires a separate correctness review, not a silent optimization.
- Local configuration: `APP_ENV=local`, debug true, file sessions/cache, config/routes uncached, query logging off, no Xdebug/Debugbar/Telescope detected, CLI OPcache disabled. These do not explain the measured multi-second SQL scans. Session blocking is not configured and no Student route lock was found; actual disk/antivirus/session-contention latency remains unmeasured.
- A development server can amplify stalls because it serializes requests; PHP documents its development-only purpose and Windows worker limitation. No server change or concurrency experiment was performed. [PHP development server manual](https://www.php.net/manual/en/features.commandline.webserver.php).
- Config caching and an appropriate OPcache-enabled runtime can reduce startup cost, but only in a separately approved deployment/runtime pass. Existing route closures mean route caching must be verified rather than blindly enabled. Cached configuration also changes environment-update behavior. [Laravel 7 configuration caching](https://laravel.com/docs/7.x/configuration#configuration-caching), [PHP OPcache configuration](https://www.php.net/manual/en/opcache.configuration.php).

### D. Frontend loading is separate

Dashboard HTML is about **56.9 KB**; historical detail about **82.3 KB**. The shell directly references **25 existing local assets totaling 1,700,937 bytes**, including a logo, plus seven external references (two are preconnect hints, not payload downloads). This excludes nested font/image imports, external payload sizes and browser cache/compression effects.

Unconditional local costs include legacy theme CSS **565 KB**, vendor bundle **331 KB**, MDI CSS **163 KB**, Chart.js **157 KB** and Flot **123 KB** plus plugins. The dashboard's subject-card markup has no chart canvas; page-specific asset loading is worth reviewing without removing core Bootstrap/tab/sidebar dependencies.

Google Fonts, animate.css, AOS and Firebase scripts involve external loading. The notification initialization also contains an existing token-save URL on `aladham.school`; it was **not called**. This is frontend/runtime debt, not an observed PHP outbound wait. No browser waterfall exists to rank these above measured SQL. No top-level local asset was missing in the file inventory; HTTP/recursive assets were not fully browser-tested.

### E. Does individual grade blocking cause the slowness?

**No material contribution was found.** Actual global false requests use the immediate `global_blocked` path, before database/cache work: **zero individual queries on every measured route**.

A standalone read-only probe injected an enabled global provider into a temporary policy object, without changing configuration or binding it into any live response:

- Twenty decisions, same Request: **one state query / 1.50 ms DB**, 6.56 ms total including first-call overhead.
- Five new Requests: **one query each / 0.48-0.66 ms DB**, **0.64-0.85 ms total**.
- Twenty disabled decisions: **zero queries**, approximately 0.006 ms total.
- EXPLAIN uses PRIMARY `const` lookups on Student and restriction identity. There is no audit-history scan, mark calculation or per-assessment lookup in the decision itself.

The policy deliberately avoids memoizing reads inside Laravel-managed transactions. Ordinary profiled GETs have Laravel transaction level zero. Never introduce static/container-global student decisions or positive cross-request caches that can outlive a restriction change.

The unchanged unread-count/schedule code and the assessment-continuity loop are already present in repository **HEAD `a79551fa`**, before the uncommitted individual-visibility integration. Therefore these expensive code paths predate that integration. No historical latency recording or hosted before/after benchmark exists, so the date of the owner's perceived slowdown cannot be proven.

## 4. Global switch: existing contract and exact affected components

| Component | Current responsibility / integration concern |
| --- | --- |
| `config/student_results.php:4` | Sole application read of `STUDENT_RESULTS_PAGES_ENABLED`; false means deny. Cached configuration wins over later environment edits. |
| `app/Services/StudentResultsVisibility.php` | Global `enabled()`, completion/publication predicate, legacy blocked JSON and redaction adapters. Global-only; no DB today. |
| `app/Services/StudentGradeVisibility.php` | Global deny -> valid identity -> request-memoized individual state -> allow/deny DTO. Allow never substitutes for ownership/publication. |
| `app/Services/StudentGradeRestrictionService.php` | Identity state, authorized transactional mutations, revisions, receipts/events; invalidates the current Request's individual cache after writes. Must not become a bulk-all global toggle implementation. |
| `app/Http/Controllers/studentscontroller.php` | Effective helper plus result/publication helpers; current results/lists, subject marks, lecture result properties, reviews, medals/rewards, historical detail, reports and seven certificate render actions. The separate settings-file fallback is used only for blocked title/message, not boolean eligibility. |
| `app/Services/StudentAssessmentReadService.php` | Effective visibility before projecting owned/published current or carried originals; participation actions retained. |
| `resources/views/students/layouts/app4.blade.php` | Effective decision for notification SQL/feed and embedded foreground boolean. Previously rendered tabs cannot be recalled. |
| `app/Http/Controllers/Admin/StudentGradeRestrictionController.php`, its index/history Blades, Arabic strings and scoped CSS/JS | Current read-only global notice plus individual management. A future global action needs distinct state/revision/confirmation, not the selected IDs or their 200 limit. Current-year list scope does not limit a global restriction's historical/all-student effect. |
| `routes/student.php`, `routes/admin.php`, Web/Student middleware | Existing ownership/auth/type-2 boundaries; no global participation-denial middleware should be added. New protected global-management routes would require approval. |
| `app/Http/Controllers/Api/websitecontroller.php`, `routes/api.php` | Also consumes the same global service: selected lists/reviews/medals/reports/Parent responses and response redaction. It does **not** use the individual Student Web decision. This is a migration compatibility gate, not an already protected identity contract. |
| Foundation/global/HTTP tests, `tests/Concerns/StudentGradeVisibilityWebChecks.php`, `GradebookSafetyTest`, Supervisor/Admin regressions | Test fresh/cached configuration, fail-closed reads, published/unpublished/zero values, historical originals, role isolation, participation and future global concurrency. |

No other application Boolean reads bypassing the services were found by source search; tests and the configuration definition are separate. Teacher/Admin Gradebook writers/readers do not depend on the Student eligibility decision. Keep class/term Gradebook OPEN/LOCKED files and report issuance separate.

### Existing settings storage is not a suitable reusable security store

Live schema/code inspection found `school_data` (branding), `terms_settings` (registration document text), `fee_settings` (financial fees), and **`options` (question answers, not generic settings)**. None provides the required singleton revision, actor authorization, immutable audit and idempotent operation contract. Gradebook config/status JSON is class/term-specific and lacks the necessary database transaction coupling. Do not overload these tables/files with a security flag or put a fake Student ID into student restriction events.

## 5. Architecture options

| | A: keep environment control | B: database + emergency environment deny | C: database-only control |
| --- | --- | --- | --- |
| Architecture | Existing Boolean config and individual policy; no Admin writer. | Dedicated singleton global state plus audit/receipts; existing environment Boolean becomes an allow ceiling/emergency deny. | Dedicated singleton global state plus audit/receipts; environment Boolean no longer governs this policy after explicit cutover. |
| Advantage | Smallest code/schema footprint; existing behavior. | Routine audited Admin operations without environment editing; independent emergency stop. | Simplest everyday operator mental model; no config-cache dependency for routine or emergency global changes. |
| Disadvantage | Requires operator/config-cache handling, no application actor/revision history; does not meet requested routine workflow. | One-time cutover and clear dual-state UX required; cached emergency settings still need operator reload. | No separate emergency lever if management/storage/code fails; application rollback can silently restore old environment behavior without a plan. |
| Security | Existing ownership/publication/individual denies remain; cached true can frustrate an intended environment block. | Allow only if environment permits AND stored global allows AND individual allows AND ownership/publication pass. | Allow only if strict stored global and individual/ownership/publication allow. No automatic environment-true fallback. |
| Performance | No global DB query; individual zero/one. | Zero global/individual queries under emergency deny; otherwise one indexed singleton read plus at most one individual read, memoized per request. | One indexed global read plus at most one individual read per request. |
| Failure | Global false short-circuits; global true still requires working individual storage. Current literal/missing/invalid config defaults deny. | Missing/broken/malformed active backend denies grades, never falls back to environment true. | Missing/broken/malformed backend denies grades; repair/approved code operations needed for recovery. |
| Migration | None. | New global foundation, initial-value capture and explicit backend activation. Existing individual tables untouched. | Same foundation plus deliberate deprecation of old config consumers and careful rollback compatibility. |
| Operations | Low development cost, high routine operator dependency. | Moderate implementation; low routine cost; explicit emergency/deployment procedure. | Moderate implementation/cutover; greater reliance on application/DB for incident recovery. |

**Recommend B**, not a general settings-framework rewrite. Preserve the current service Boolean/publication/response interfaces with a reviewed global read provider and a richer Admin-only effective-state DTO. A singleton plus append-only events and operation receipts follows the existing foundation pattern. Its table names/schema remain proposals, not files or migrations created here.

## 6. Recommended global safety contract

1. **Precedence:** emergency deny -> active DB global deny/unavailable -> individual deny/unavailable -> existing ownership/context/publication checks. None can override a denial above it. Enabling global visibility never clears individual restrictions, publishes a result, changes a grade or grants another Student's history. Current/historical grade surfaces and grade-bearing direct/download responses keep their existing gates; lessons, homework, attempts, attendance and schedules remain usable.
2. **Permission decision required:** individual management currently permits every persisted type-2 Admin. Recommend a separately approved explicit global-control capability for designated type-2 Admins because of its all-student blast radius. Alternatively, approve all persisted type-2 Admins for consistency/simplicity. **An ordinary `can()` permission alone will not narrow current Admin access:** `AuthServiceProvider::Gate::before` unconditionally returns true for type 2. Any narrower policy must explicitly check a persisted capability and actor, without changing unrelated Admin authorization. Do not invent a privileged Admin ID or infer it from a name.
3. **Mutation contract:** separate CSRF-protected POST/PATCH, explicit enable/disable confirmation naming all Student Web result years, expected revision, cryptographic UUID and canonical actor/payload/source receipt. Lock the singleton and persisted actor; state/event/receipt commit together. Stale revision or incompatible reuse returns 409, not silent overwrite. Identical retries and no-ops must not create false transitions. Audit initialized/changed states with actor/time/source; never edit/delete history from UI. No loop changing 1,205 individual rows.
4. **Read consistency:** one strict global snapshot per Request shared by `enabled()`, `published()` and serializers; one Student decision per identity as today. Memoizing an object globally in a singleton or static property is unsafe across workers/requests. A successful global write invalidates the same Request snapshot. Do not add a positive Redis/file/TTL cache that can postpone a block. An already in-flight response cannot be recalled; promise enforcement on fresh authorized requests, not retroactive revocation.
5. **Fail closed:** active backend with missing singleton/table, invalid state/revision, query failure or unreadable data yields neutral/blocked grade output and a concise Admin availability error. Never interpret it as globally allowed. Emergency false can short-circuit storage access. A complete DB outage may still fail the whole page; privacy denial is not a guarantee of unrelated application availability.
6. **Initial value:** capture the actual effective Web setting at activation, including cached configuration, not an assumed `.env` string. It is **false in this audit**. Bootstrap global state to that value under a recorded initialization source; do not invent an Admin actor. Keep existing individual states/events/receipts untouched. Once database mode is explicitly activated, missing storage is an error, not an implicit return to legacy mode.
7. **Emergency cutover:** retaining the existing positive environment flag as a ceiling means the present false value prevents an Admin global enable from taking effect. Routine operation requires a **separately approved one-time transition** to environment-allow with the DB state still false, after uniform new-code/config verification. Do not change it merely to make acceptance pass. Show an understandable emergency-deny notice, never a misleading effective-success state.

### API and notification approval gate

Replacing `StudentResultsVisibility::enabled()` can change existing legacy API global reads too. Conversely, implementing a Web-only DB switch while changing the old environment flag from false to true can **unblock previously globally-redacted API responses even while Web DB state remains blocked**. This must not happen silently.

Before cutover, approve either a shared global provider for all currently-global-gated consumers (retaining response contracts, with explicit API regressions), or a separately designed legacy API ceiling that preserves its old denied state. This is not approval to alter API authentication here. The known ID-based mobile/Parent authentication exposure and lack of individual restrictions remain unresolved; some endpoints have global redaction but that is not proof of whole-API protection.

Server notification delivery/background FCM senders do not consult individual eligibility. Foreground JavaScript suppression and the Web feed are not outbound delivery enforcement. Arbitrary teacher messages/annotated files and already downloaded pages/reports cannot be recalled. No cross-channel privacy claim is justified by an Admin Web toggle.

## 7. Separately approved implementation order

| Slice | Goal / likely work | Risk / acceptance |
| --- | --- | --- |
| P1 | Notification access-path indexes, after disposable representative-data plans/timings and backup/deployment review. | Highest measured impact; low semantic risk, DDL/locking/storage risk must be tested. Same feed IDs/order, unread count and privacy predicate; no notification deletion. No speedup figure claimed before indexed tests. |
| P2 | Mark/result index candidates, then request-level continuity/history relationship batching. | Medium complexity/risk: compare full outputs, original IDs, zeroes/nulls, transfers/returns, ambiguity, authorization and publication. Do not simplify safety predicates. |
| P3 | Shared per-request academic context and bounded timetable eager loading; conditional legacy assets after a real browser waterfall. | Medium UI/context risk; preserve current-section/history boundaries, tabs, menus and notification behavior. Reprofile rather than assume every duplicate query is the dominant cost. |
| P4 | Approved runtime/staging review: DB memory, OPcache/config deployment, representative FPM/Apache measurements and session I/O. | Operator change with its own rollback; never resize/repair/restart MySQL based solely on this report. |
| G1 | Owner approves actor scope, environment precedence, initial value and API-global compatibility. Finalize global state/audit/receipt/read contract and isolated tests. | Blocks global write implementation, not P1. No UI or operational activation yet. |
| G2 | Additive global schema and service in disposable MariaDB; code supports explicit legacy-vs-database rollout mode. | Missing active storage denies. Test false/true/invalid/absent state, cached config, multi-process concurrency, idempotency/no-op/rollback and no academic/financial writes. |
| G3 | Minimal global control in existing Admin page; effective vs emergency state, confirmation and global audit. | No selected-student dependence; test fresh Student/current/history/direct responses, publication, Teacher/Admin/Supervisor access, homework/attempts and approved API behavior. |
| G4 | Separately approved local/staging activation, then independent production decision. | Verified backup, exact new migration only, initial state matching captured setting, emergency deny during uniform deployment, fresh-request negative tests and browser acceptance before enable. |

For a future rollout, prefer schema-first under verified global blocking, explicit backend activation and current-code/cache/worker verification. Only then approve the one-time environment ceiling change while DB global is still false. Both mixed-release handling and existing API consumers must be tested before opening results. Do not use a blanket migration or stamp incomplete schema as applied.

For rollback, first establish/verify emergency blocking, then roll back code if necessary while retaining global/individual states, events and receipts. Old code does not understand a DB global deny; running it with environment true can expose results. Do not drop retained audit tables or restore an old whole-school backup over newer activity as ordinary feature rollback.

## 8. Evidence and close-out

Evidence root is recorded in `%TEMP%\aladham-student-performance-audit-root.txt`:

```text
C:\Users\Lenovo\AppData\Local\Temp\aladham-student-performance-audit-a02d81c3b81d4042bef789a8f1d45055
```

Per-page JSON includes query counts/groups, driver times, view-phase counts and asset references, not earned values or raw response bodies. Supporting files include `measurements-summary.json`, `query-plans-and-policy.json`, `indexes-and-environment.json`, `settings-schema.json`, `registered-route-inventory.json`, `asset-inventory.json`, `source-before.json`, `closure-tables.json` and `preservation.log`.

All **2,016 captured source/environment files** match their starting hashes. Eleven identity/restriction/academic-context table fingerprints match the closing verification; the final 172-table SELECT snapshot is retained without claiming a full beginning/end comparison that was not performed. Existing restriction records are preserved: **one state row, two events, two receipts**. No write-capable school query or mutation test ran. The temporary enabled-provider measurement did not modify the real global flag or any binding used by a live response.

No application code, migration, schema, academic/financial record, environment file, persistent configuration, API contract or UI was changed. No cache was cleared and no runtime was restarted. Temporary compiled views/evidence are outside the project. A CLI metadata probe initially used a SHOW VARIABLES placeholder unsupported by this MariaDB version; it was corrected to quoted allowlisted names. Its diagnostic may appear in the existing Laravel log; logs were not cleared, rewritten or hidden. This is not a Student route failure or an application patch.

**Next recommendation:** approve the focused P1 index experiment/implementation first, while deciding the global-control permission and API/environment cutover policy. Wait for owner approval before any performance or switch implementation.
