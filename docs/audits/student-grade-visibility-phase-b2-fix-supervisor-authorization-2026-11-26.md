# Phase B2-Fix: Supervisor grade route authorization

2026-11-26. Local corrective pass only. No operational migrations, school-data writes, environment edits, deployment or Phase C work.

## Decision

**GO for the Phase C approval gate:** the alternate Supervisor Web boundary identified in B2 is corrected and independently exercised with disposable fixtures. Proceeding to Phase C still requires owner approval. **This is not activation approval or a claim of cross-channel grade confidentiality.** The operational visibility schema remains unapplied, browser acceptance is pending, and the previously documented API/push/publication limitations remain.

## Root cause and intended authority

`routes/supervisor.php` closed its protected group before twelve `dashboard/edu_supervisor/...` definitions. They inherited `web` only. The controller constructor supplied flash alerts, not role authorization. B2 demonstrated a restricted Student entering the total-marks action and constructing staff view data; the final null-Supervisor layout crash did not protect that data boundary.

The established role is **type 3**, through `rolesupervisor`, linked by `users.supervisor_id` to `supervisors`. It is not type 5 (`roleacadsupervisor`, a separate portal). The role middleware, account creation in `admincontroller`, login navigation, Supervisor dashboard/subject relationships and active Admin assignment writer agree on this distinction.

Responsibility comes from `supervisor_class_lesson(supervisor_id, class_id, room_id, lesson_id)`. `DashboardController::store_supervisor_set_task` and its update counterpart write explicit section/subject tuples; “all sections” expands into individual rows. Supervisor navigation uses that same table. Read-only inspection of the local school database found one responsibility row with a valid exact class/room/subject context and no null room. No responsibilities were inferred, expanded or repaired.

## Exact formerly orphaned routes

All paths below retain their existing names and the prefix **`/dashboard/edu_supervisor/`**, without adding `/SMARMANger` or redirecting old URLs elsewhere.

| Suffix | Final authorized behavior |
| --- | --- |
| `classes/{supervisor_id}` | Own linked Supervisor only; existing class page. |
| `subjects/{room_id}` | Assigned room with valid responsibility; existing subject index. |
| `subjects/lectures/{lesson_id}/{room_id}` | Exact assigned room/subject. |
| `lecture_details/{lesson_id}/{room_id}/{lecture_id}` | Exact responsibility and matching lecture context. |
| `lesson/homeworke/{room_id}/{lesson_id}` | Exact responsibility; existing homework list. |
| `homeworke,/marks/{room_id}/{lesson_id}/{content_id}` | Exact responsibility and matching content; comma retained for compatibility. |
| `lesson/quize/{room_id}/{lesson_id}` | Exact responsibility; existing quiz list. |
| `quize/marks/{room_id}/{lesson_id}` | Clean **404** after authorization: existing action requires an assessment ID absent from this URL. No assessment is guessed. |
| `lesson/quize1/{room_id}/{lesson_id}` | Clean **404** after authorization: existing controller action is missing. |
| `exam/marks/{room_id}/{lesson_id}/{exam_id}` | Exact responsibility and matching assessment definition. |
| `lesson/exams/{room_id}/{lesson_id}` | Exact responsibility; existing exam list. |
| `lesson/total/marks/{room_id}/{lesson_id}` | Exact responsibility; existing official-marks page. |

These are not collectively retired routes: the live Supervisor dashboard links into the subject/lecture chain, and homework/quiz/exam lists link into grade readers. No evidence established an intentional retirement policy for the two malformed targets. They remain non-operational, denied cleanly rather than repaired through guessed IDs or a new assessment workflow.

## Correction

- Added the existing `rolesupervisor` boundary around all twelve routes and a focused `AuthorizeSupervisorAcademicContext` middleware. Guests and other roles retain the established **302 to `/SMARMANger`**, including JSON negotiation; no grades or staff views are constructed. Linked-profile/responsibility failures return **403**. Foreign nested content/lecture IDs return **404**.
- The context middleware verifies the linked Supervisor and a real, consistent class/room/lesson tuple before entering the action. Room-only indexes use assigned rooms; subject-specific readers require the exact subject too. A class-level or stale/inconsistent tuple does not implicitly grant every section.
- The same guard protects five related existing controller actions: `book_details`, `file_answers`, `StudentsRoomLesson`, `students_rooms`, `student_results`. These remain under their original `/SMARMANger/dashboard/supervisor/...` role-protected URLs. The full-student marks reader retains its existing report contents for assigned rooms; authorization checks its active-year enrollment first. Missing/multiple distinct current enrollments are denied, not reconciled. No report-card issuance, publication, calculation or certificate implementation changed.
- Nested IDs must belong to the authorized room and lesson. Grouped `whereIn`/collection selection prevents ungrouped legacy `orWhere(type)` clauses from pulling other sections' content. Assessment grade readers no longer eager-load every room or unrelated assessment results into view data.
- Official-marks/roster readers now retain the authorized room/year scope after rebuilding the student collection. A disposable same-year transfer fixture reproduced another section's preserved `941.125` mark appearing beside the authorized `817.25` mark before this correction. Afterward only the authorized context appears; the raw historical rows remain byte-for-byte unchanged. No grade arithmetic or stored result was altered.
- No Student grade-restriction scope was added to Supervisor readers. Positive tests deliberately restrict the fixture Student and disable the global Student switch while authorized Supervisors continue reading grades.

## Changed files

1. `routes/supervisor.php`
2. `app/Http/Middleware/AuthorizeSupervisorAcademicContext.php`
3. `app/Http/Controllers/supervisorscontroller.php`
4. `tests/Feature/SupervisorGradeRouteAuthorizationTest.php`
5. `tests/Integration/supervisor-grade-authorization-mariadb.php`
6. This report.

Existing Phase A/B1 files, migrations, `.env` and `.env.example` remain unchanged. Existing reports are preserved.

## Verification

PHP 7.4.33, Laravel 7.30.6, MariaDB 10.4.32. All mutation fixtures use owned random disposable databases and temporary storage, never `aladham_oct`.

| Run | Result |
| --- | --- |
| New Supervisor MariaDB HTTP suite | **8 tests / 1,705 assertions, PASS**. DB `aladham_grade_visibility_test_c810078b76b797f3`. |
| Combined A+B1/B2 MariaDB HTTP regression | **17 tests / 514 assertions, PASS**. Latest run DB `aladham_grade_visibility_test_97a95df0cc29d649`. |
| Additional global-denied participation/homework HTTP cases | **2 tests / 32 assertions, PASS**. |
| Existing Phase A MariaDB migration/service/concurrency suite | **14 tests / 178 assertions, PASS**. DB `aladham_grade_visibility_test_cfad0019aefc3682`. |
| Broad isolated regressions including new Supervisor cases | **323 tests / 9,687 assertions; no failures/errors; 3 intentional skips**. |
| Supervisor Blade compilation and compiled PHP lint | **33 views, PASS**, temporary compiled-view directory only. |
| Modified PHP lint, UTF-8/no-BOM checks, `git diff --check` | PASS. |

The three broad-suite skips are two MariaDB-only foundation checks (independently run on MariaDB above) and an opt-in large-media disk test. Coverage includes Gradebook, templates, Admin/Teacher reads, timetable authority, login navigation, follow-up eligibility/reporting, transfers/visits, lesson workspaces, uploads and Student visibility. The pre-existing class-index reader has an unqualified `ORDER BY id` accepted on MariaDB but ambiguous on SQLite. Its positive render is explicitly MariaDB-only; negative authorization and grade-reader tests still run on both engines. No unrelated application portability patch was made.

New HTTP cases cover all twelve route registrations, guest access, types 0/1/2/4/5/6/7/8, restricted Students under both global states, wrong/missing Supervisor profiles, other rooms/subjects, corrupt assignments, foreign nested IDs, malformed legacy URLs, HTML/JSON requests, the real Supervisor layouts, authorized navigation and full-student report, ambiguous/missing enrollment, and preserved same-year marks. Negative assertions inspect bodies and query logs and assert no Supervisor view composition: **500 is never counted as denial**.

The test runner is repeatable:

```text
C:\php74\php.exe tests/Integration/supervisor-grade-authorization-mariadb.php --create-disposable-database
```

It refuses unknown/nonlocal configuration or cached operational configuration, creates a new random database without `IF NOT EXISTS`, uses an identity manifest and isolated storage, and checks the connected database before fixture DDL. The Phase A migration is exercised only inside fixtures. Disposable databases are retained for inspection; no operational migration or reconciliation ran.

Evidence directory is recorded in `%TEMP%\aladham-supervisor-b2fix-root.txt`. Logs include `supervisor-mariadb-release.log`, `historical-row-reproduction.log`, `student-http-mariadb-complete.log`, `global-participation-final.log`, `foundation-mariadb.log` and `regressions-release.log`. Early discarded runs found missing temporary Blade directories, a wrong subject-index expectation and SQLite's legacy ordering difference; these were fixture/coverage corrections, not hidden application failures.

Operational before/after SELECT-only fingerprints match across sixteen identity, enrollment, placement/history, mark/result, submission, financial and Supervisor tables. Local operational visibility foundation remains **zero tables**. Existing A/B1/environment source hashes also match the pre-B2 snapshots. No school accounts, assignments, marks, restrictions, finance or uploaded files were modified.

## Remaining gates

- **Graphical browser acceptance pending:** browser inventory is empty. In-process authenticated HTTP rendering is not a claim of browser login, screenshots, asset/JavaScript behavior or production runtime acceptance. In an approved disposable browser fixture, check own dashboard -> room -> subject -> lecture -> assessment/marks, direct unrelated contexts, and the two clean 404s.
- This is the focused academic-reader boundary correction, not a wholesale rewrite/audit of Supervisor messaging, profile administration or every legacy staff workflow. Existing coarse role semantics elsewhere are unchanged.
- The B2 report's unauthenticated legacy API contract, external push-delivery gaps, missing enabled certificate renderers and publication inconsistencies remain separately documented and untouched. No all-channel confidentiality claim is made.
- Before an approved release, verify route-cache invalidation in the target runtime; stale cached routes must not retain the old boundary. No operational cache, environment or deployment action was performed here.
- No Phase C or visibility-schema activation has started. Owner approval, the existing backup/schema plan and actual browser acceptance remain required before activation.

**Conclusion: orphaned Supervisor grade boundary fixed; GO for Phase C review/approval, not operational activation.**
