# Final targeted fixes: notifications, configuration cache, Student timetable

2026-11-29. Local installation only. **PASS for the three targeted corrections.** No production deployment, migration, commit or push.

## Baseline and authorization

The attachment's OFF baseline was historical. Independent read-only inspection found database mode, environment allowance true, effective/stored global **ON, revision 6**, actor 414, raw application update time `2026-11-29 08:16:19`, emergency override inactive. Work on operational caching paused for clarification. The owner explicitly approved preserving this actual ON baseline. No real global toggle or individual restriction operation was performed.

## 1. Notification ownership

- Registered GET `SMARMANger/dashboard/student/read_notification/{id}` uses `studentscontroller::read_notification`, under the Web/session stack and `rolestudent`. Middleware checks authenticated type-0 identity and operational Student eligibility, but does not establish notification ownership.
- Previously `Notification::find($id)` accepted another Student's notification and saved `view=1`. An isolated cross-owner request reproduced HTTP 200. Missing records also had an unsafe null dereference.
- The action now rejects nonpositive/malformed/out-of-range integer IDs and resolves through **both** `notifications.student_id = authenticated users.student_id` and the supplied primary key, using `findOrFail`. Foreign and missing IDs both return 404, with no target write. Legitimate requests still return `1`; creation time and unrelated records are preserved. Repeat requests remain safe.
- The existing GET contract is preserved, not redesigned into a new notification API. No related Student notification-ID read/update endpoint with the same defect was found. FCM token and messaging workflows were not changed.
- Three new real-route isolated tests cover own/repeated reads, foreign/missing/malformed IDs, guests, Teacher/Admin denial, and unchanged unrelated notification rows. They also pass on disposable MariaDB.
- P1 indexes remain untouched. Operational read-only EXPLAIN uses `notifications_student_view_idx` for unread count and `notifications_student_id_idx` for ordered feed; each estimates 284 rows for the inspected Student rather than scanning the whole table.

## 2. Pagination constant and configuration cache

`routes/web.php` unconditionally defined `paginate_num`. Laravel 7's `config:cache` obtains a fresh application configuration by bootstrapping a second application in the same PHP process, loading the routes again. The second definition became an ErrorException.

The only application correction is an idempotent `if (!defined('paginate_num'))` guard around the existing definition. Its exact name and string value `'10'`, and all consumers in Admin/Gradebook/transport/other controllers, remain unchanged. No configuration or route architecture rewrite was needed.

Verification:

1. New isolated regression exercises real pagination (23 rows, 10 per page, second page IDs 11-20), actual `config:cache`, fresh cached bootstrap, Student route names and API registration.
2. Built a separate cache using the actual local configuration before touching the serving installation. All resolved configuration values matched exactly.
3. Confirmed the existing loopback PHP server, PID 7308, uses this project's router. No server, MySQL, Apache or worker restart was performed.
4. Executed `C:\php74\php.exe artisan config:cache` successfully on the local installation. Cache is now present and valid. Its complete configuration array exactly matches the isolated baseline, not merely the two grade flags.
5. Actual TCP requests through normal non-remembered existing Admin and Student logins verified the serving application before/after caching. Admin page/status/audit remain 200; mode database, effective/stored ON, revision 6, emergency inactive, control enabled, unchanged policy metadata. Five Student routes remain 200: timetable, quiz cards, exam cards, Academic Record and historical placement 383.
6. All four grade-bearing Student page bodies are byte-identical after CSRF-input normalization. The timetable table itself is byte-identical. Its full-page hash differs because the accessible legend `role="group"` was intentionally added between captures, not because of a data/visibility change.
7. Seven actual API responses are byte-identical before/after caching. Five return 200. Two pre-existing Parent API errors are explicitly documented below, not counted as successful API functionality.

No `.env` or `.env.example` value changed. The current PHP server successfully serves requests with the cache present; no stale-mode workaround remains. Future environment changes require the normal explicit cache refresh. Routine global operations remain database-backed.

## 3. Timetable correction

The actual authorized route renders `students.new_student_schedule` inside `students.layouts.app4`. Existing controller membership checks, schedule selection, language/religion filtering, timezone adjustment, attendance/entry decisions and stream routes are unchanged.

Confirmed layout causes:

- Shared Student CSS imposed a **860px minimum** and hid horizontal overflow, clipping rather than fitting the timetable.
- The timetable-local stylesheet imposed **678px header widths**, oversized headings, broad table selectors and legacy positioned wrappers.
- Five Bootstrap legend columns added up to more than twelve columns before margins.
- The shared `.btn` rule prevented long cell names from wrapping. A first headless measurement caught this inherited nowrap rule; the final timetable-specific selector overrides it without changing buttons elsewhere.

The view now loads a dedicated scoped stylesheet, uses one fixed-layout RTL table at desktop widths, removes unnecessary nested grid/offset wrappers, and has a wrapping legend. Below 1200px the **same table rows/cells** reflow into vertical day sections, with each period name/time shown next to its lesson. Below 360px those pairs stack for readable text. Slots are presented chronologically using their already-adjusted start times; no stored/calculated dates or schedule queries change. Break names, empty periods, all seven days, Teacher/subject labels, existing status colors and authorized stream links are retained. Long text wraps naturally.

No horizontal scrolling, content-hiding container, transforms or tiny-font workaround was introduced. The mobile table heading is visually clipped only as accessible redundant column labeling; all day/period/time/lesson information remains visible in the reflowed body. The two offending shared rules were removed only for `.sp-schedule-page`. Teacher/Admin timetables and the portal shell are unchanged.

Removed unused timetable-local print styles and repeated html2canvas/ESM/PrintArea imports. Their print button was already Blade-commented, so no rendered print action was removed. There is no new timetable JavaScript or dataset duplication.

## 4. Verification

| Check | Result |
| --- | --- |
| Relevant isolated SQLite suites | **287 tests, 8,893 assertions**, no failures/errors, four expected skips |
| Combined actual Web/API + notification ownership + timetable, disposable MariaDB | **34 tests, 1,623 assertions**, passed |
| Admin global/individual controls, disposable MariaDB | **25 tests, 661 assertions**, passed |
| Global foundation, disposable MariaDB | **14 tests, 154 assertions**, passed |
| Individual foundation, disposable MariaDB | **14 tests, 178 assertions**, passed |
| Supervisor authorization, disposable MariaDB | **9 tests, 1,716 assertions**, passed |
| P1 notification benchmark / index regression | **243 assertions, 263,222 synthetic rows**, passed, output/index equivalence preserved |
| Node frontend checks | All **21 test files** passed |
| PHP / Blade | Six changed PHP source files lint clean; compiled timetable PHP lint clean; `view:clear` and complete `view:cache` succeeded |
| Encoding / whitespace | Changed files UTF-8 without BOM; `git diff --check` passed |

Overlapping suites are not summed as unique cases. Three SQLite skips are MariaDB-specific and covered by dedicated runs; the opt-in 2040 MiB media stress case was not repeated. An initial broad fixture run inherited the installation's database rollout mode, which the legacy fixtures do not initialize. It was discarded and rerun with process-only legacy/OFF fixture defaults; global/individual integration tests explicitly exercise their own state combinations. Neither run changed the serving environment or school data.

### Responsive evidence and limitations

An isolated **headless Chrome** rendered the real full Student shell/timetable captured through the authorized read-only HTTP kernel. Tested **1920, 1440, 1366, 1024, 768, 430, 390 and 320px**, expanded/collapsed sidebar CSS states: 16 measurements, with `document.documentElement.scrollWidth <= clientWidth`, all seven days / 56 period cells fitting, no clipped cell content. The unchanged mobile sidebar script passed open/backdrop-close checks at all four mobile widths. Long Arabic subject/Teacher names were stressed in browser DOM only at 1366/768/320px, including a 600px-high viewport. No tested sidebar JavaScript exception occurred.

Saved screenshots at 1920/1024/390/320px; inspected desktop/mobile captures. This is **not full authenticated graphical-browser acceptance**: the private captured document removes application scripts except the existing sidebar script and blocks external font/CDN resources. Separately, actual authenticated Admin/Student TCP HTTP testing was performed, but not a connected interactive browser session. Final manual checks remain: normal browser fonts/icons, real desktop toggle interaction, complete application JS console, keyboard/assistive-technology behavior and an intentionally authorized live-class stream link. No real attendance/notification mutation was triggered to test a link.

### Pre-existing API limitations, unchanged

With the owner-approved ON state, `/api/quize/748/409/1` and `/api/exam/748/409/1` return 500 because **`App\Parents` is missing**, at `app/Http/Controllers/api/websitecontroller.php:3172` and `:3206`. This was reproduced **before** operational cache creation and remains byte-identical afterward. The other five sampled API endpoints return 200 unchanged. No API code, authentication or ownership contract was modified; existing legacy API security debt is not claimed resolved by this task.

## 5. Exact files changed

- `app/Http/Controllers/studentscontroller.php`: ownership-bound notification lookup and ID validation only, preserving pre-existing changes.
- `routes/web.php`: guard the existing pagination constant.
- `resources/views/students/new_student_schedule.blade.php`: scoped responsive markup/style inclusion, chronological display and removal of conflicting page-local legacy styles/imports.
- `public/student/assets/css/student-portal-v2.css`: remove only the two schedule-specific min-width/clipping rules.
- `public/student/assets/css/student-timetable.css`: new timetable-only responsive styles.
- `tests/Feature/GradebookSafetyTest.php`: include the two focused regression traits, preserving existing work.
- `tests/Concerns/StudentNotificationOwnershipChecks.php`: new.
- `tests/Concerns/StudentTimetableResponsiveChecks.php`: new.
- `tests/Feature/ConfigurationBootstrapTest.php`: new.
- `tests/Frontend/student-timetable.test.js`: new.
- `docs/audits/final-targeted-notifications-config-cache-student-timetable-2026-11-29.md`: this report.

Generated local runtime artifacts: `bootstrap/cache/config.php` and compiled Blade views, not environment/application source changes. No new dependencies.

## 6. Preservation and close-out

Independent full read-only snapshots before/after compare **all 175 tables / 347,497 rows**, full row fingerprints, complete table schemas, triggers, routines and events. Everything matches exactly, including notifications/read states/P1 indexes, global state/audit/receipts, individual restrictions, grades, timetable/assignments, accounts, enrollments, history and finance. `.env` and `.env.example` match their original bytes. No operational database DML/DDL or migrations were run; write-capable tests used new guarded disposable databases and temporary storage only.

The two temporary normal-login sessions were closed by deleting only their verified owned session files, without calling legacy logout or changing remember tokens/FCM records. Stale Admin and Student cookies return 403 and 401 respectively. Other sessions are untouched.

Private evidence directory:

```text
C:\Users\Lenovo\AppData\Local\Temp\aladham-final-targeted-1033bcc96db94fb5b6acae0c7d32ade4
```

Evidence includes full preservation snapshots, isolated/actual cache comparisons, actual TCP before/after checks, responsive measurements/screenshots, query plans and test logs. Private login cookies were removed.

**Final state:** local cache operational; global ON/revision 6 and emergency inactive preserved exactly as explicitly approved. The three scoped fixes pass. Full interactive-browser acceptance and the unrelated legacy Parent API defects remain disclosed; this is not a blanket production-readiness or API-security approval.
