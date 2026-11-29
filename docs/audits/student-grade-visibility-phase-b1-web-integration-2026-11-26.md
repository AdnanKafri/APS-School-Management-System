# Student grade visibility Phase B1 Web integration

2026-11-26. Local implementation and isolated acceptance only. Phase B2, Admin management and operational activation are not included.

## Contract and implementation

The effective Student Web eligibility is `global enabled AND NOT individual restricted`, followed by the existing ownership, academic-context, completion and publication checks. The target is the permanent authenticated `users.student_id`, never a supplied result/placement ID. An absent restriction row preserves the old allowed behavior; a failed lookup or missing restrictions table denies grades. The global `StudentResultsVisibility::enabled()` and `published()` contracts are unchanged.

- `studentscontroller::studentResultsPagesEnabled()` now uses Phase A's `StudentGradeVisibility::decide(auth()->user()->student_id, request())`. Existing whole-page gates, official subject marks and historical redaction use that effective decision.
- Its small `studentResultPublished()` adapter combines the decision with the existing publication predicate for original modern/legacy results and lesson/history projections. Direct completed reviews return the existing neutral blocked response before questions, answers or grading feedback are loaded into view data.
- `StudentAssessmentReadService::listing()` resolves one decision for the authorized Student before mapping cards. Restricted cards contain neither an earned value nor a result URL/ID, including carried originals. Definitions, subjects and participation actions remain available.
- `students.layouts.app4` uses the same request-cached decision for the notification SELECT and rendered foreground visibility boolean. Structured types 3/7/9 are excluded from the feed on denial. Administrative restriction reasons/events never enter Student HTML/JSON.
- Existing private/no-store headers on result controllers and historical submission downloads remain intact. No shared Gradebook reader, result model, scoring, publication, transfer, visit or write hook changes.

Outside transactions: zero restriction queries on global denial; one indexed state lookup per student/request when globally enabled, reused by cards and the real shell. The 26-card fixture and full-shell fixture both verify one lookup. Phase A's deliberate transaction-cache bypass remains unchanged.

## Student Web route coverage

Prefixes below are `/SMARMANger/dashboard/student` unless specified. `W1` to `W14` refer to the ordered `test_b1_*` methods in `tests/Concerns/StudentGradeVisibilityWebChecks.php`. Existing global privacy, transfer, visit and authorization tests remain in `GradebookSafetyTest` and its other traits.

| Route / surface | Previous gate | B1 integration and evidence |
| --- | --- | --- |
| `/room/main_quizes/{room}/{student}`, `/room/main_exams/{room}/{student}` | Global publication and safe card DTO | Student-aware reader; HTML and JSON-negotiated HTML bodies, all four combinations, null/zero, absent state, safe metadata and one-query budget: W1, W5, W8; existing global/publication tests. |
| `/view/main_exam/{exam}` | Owned result/context, global/completion/publication | Effective decision before traditional/automated rendering. No result/questions/answer feedback in denied view data: W1, W4, W5, W9. |
| `/view/exam/{exam}` | Owned legacy result and global/publication | Same presentation boundary; denied HTML/JSON and foreign identity, allowed published review: W3, W9. |
| `/room/exams/{room}/{student}` | Whole-page global gate | Existing gate now effective; denied HTML/JSON: W2. Legacy enabled-list DTO behavior is not redesigned. |
| `/results/{student}` | Whole-page global gate and own identity | Effective gate before raw marks/totals: W2, W13; existing context/publication regressions. |
| `/lessons/details/{lesson}/{student}` | Global decision before official mark query | Effective decision returns `student_mark=null`; preserves subject/student/room metadata: W14 controller/query verification, not graphical legacy-view acceptance. |
| `/lesson/lecture/content/{lesson}/{student}/{lecture}` | Global publication for projected homework/quiz marks | Effective publication before adding result properties. Current learning content and homework/upload remain usable: W11, existing workspace/upload regressions. |
| `/academic-record` | Own timeline; future-year exclusion, one card/year | Unchanged non-grade timeline; effective shell only. W2, W6 and existing visit/history tests. |
| `/academic-record/{placement}` including `legacy_context=1` | Selected placement ownership, visit context, global redaction | Effective historical marks/terms/totals/report-outcome redaction; raw marks/results/report models cleared before view. Attendance/files/context remain: W2, W6; existing old-year, zero and publication tests. |
| Carried originals / return visits | Original attribution and publication | Decision follows permanent student, not destination placeholder; no copying/reparenting. W5, W6 plus existing A -> B -> A and historical integrity tests. |
| `/view/report/card` and browser print | Whole-page global gate plus existing issuance/release behavior | Effective presentation gate before generic or shared Admin report templates. W2. No report calculations, release rules or issuance changed. |
| `/medals/{student}` | Whole-page global gate | Existing gate now effective; no award/result models rendered on denial: W2. |
| `/SMARMANger/dashboard/{edit_2,newcertificate,new44,ncertificate12,newcerti12,certificate_22,new22}/{id}` | Certificate ownership before global gate | Effective presentation denial after ownership, HTML/JSON: W7. Enabled issuance/render acceptance remains deferred; seven target views are missing in this checkout. |
| `/SMARMANger/dashboard/certificates/{room}` and `certificates_stor` | Own metadata/template choice | No numeric result payload; unchanged. Do not block metadata or alter issuance. |
| Dashboard `/SMARMANger/dashboard/student`, `/SMARMANger/dashboard/student_exam`, shared header | Metadata pages; global notification filtering | No earned widget found on dashboard. Student-aware shell decision, notification SQL and foreground boolean: W12 renders real shell through the main quiz route; W2 loads assessment landing. Dashboard body inspected, not authenticated browser-tested. |
| `/start_main_exam/{exam}`, `/exam/save_main_exam`; legacy start/save | Existing participation/context guards, not grade gates | No new participation gate. W10 exercises real modern start, resume and submit with restriction, confirms stored mark and denied review. Legacy start/save unchanged and inspected; not a new legacy end-to-end write test. |
| `/upload_files`, `/upload_exam_files` | Existing owner/current membership/visit and upload validation | No visibility gate added. W11 uploads homework; existing multi-upload/rollback tests retained. |
| `/academic-record/{placement}/submissions/{kind}/{id}` | Owned visit/file and private/no-store response | Student-owned files are not generated grade reports. Access retained: W2, W6 and existing foreign/path traversal tests. |
| Protected learning attachments and legacy lecture category routes | Current lesson authorization / existing legacy rendering | No result-bearing attachment response contract or historical expansion introduced. Current protected uploads/downloads and workspace regressions retained. Missing legacy sibling views/controller actions are not restored. |

Student result AJAX/direct JSON denial retains the existing HTTP-200 `STUDENT_RESULTS_BLOCKED` envelope. Main list `getJson()` requests still return the existing HTML representation, not a newly invented JSON API. Tests inspect both response bodies and sensitive view data, not just hidden buttons.

## Verification

- New B1 suite: **14 tests / 418 assertions, all pass**.
- Broader isolated regression suite: **315 tests / 7,983 assertions, zero failures/errors/risky tests, three intentional skips** (two MariaDB-specific foundation cases under SQLite; one opt-in large-media disk test).
- Separate disposable MariaDB foundation suite: **14 tests / 178 assertions, all pass**, including physical row-lock concurrency, idempotency and migration/FK safety. This is foundation-engine verification; B1 HTTP integration itself was tested on SQLite memory databases, not claimed as MariaDB browser acceptance.
- Existing Gradebook calculations/zeroes/source IDs, Teacher/Admin reads, assessment/publication, transfer/visit/history, follow-up, timetable, login, workspace and private-media regressions included.
- Effective router inspection recorded 81 `studentscontroller` registrations. Modified PHP files and compiled shell lint. All Blade templates compile through `view:clear` / `view:cache` using temporary compiled storage, not school caches. Modified files validate as UTF-8 without BOM.
- No graphical browser/session was available. Full shell rendering is an authenticated in-process HTTP fixture, not an actual browser login. Legacy subject overview was verified at controller/data boundary only.
- Read-only before/after ordered-row fingerprints and counts matched across 24 school identity, enrollment, academic, visit, follow-up, financial, assignment and content tables. Restriction foundation remains physically absent and unregistered on the school database.
- Repository-wide `git diff --check` still reports the pre-existing user-added trailing whitespace in `public/teachers_2/assets/js/lesson-upload-selection.js:98`. It is preserved untouched; B1 tracked changes pass the scoped check.

## Activation and explicit limits

The operational local connection is `127.0.0.1:3306 / aladham_oct`. The Phase A migration is still **unapplied**, with **zero** foundation tables and zero migration registration. No operational migration or school-data write was performed. Consequently this code intentionally denies grade visibility on that database until a separately approved foundation activation; it does not pretend missing storage means an unrestricted student. No additional migration is introduced by B1.

Unrestricted behavior after schema readiness remains the existing authorized/published output, including earned zero. Clearing a restriction never publishes a result or bypasses existing release rules. Existing report-release divergence (historical outcomes and generic/KG early branch), missing legacy certificate views and legacy rendering debt are unchanged, not repaired or endorsed here. Restricted grade output is gated before those report/certificate renderers; shared Admin templates and issuance are untouched.

All identified Laravel Student Web earned-result output boundaries above use the effective decision. This is **not system-wide or external-delivery confidentiality**:

- Mobile and Parent APIs are excluded and unchanged. The known unauthenticated legacy API identity exposure remains unresolved; individual restrictions are not enforced there.
- Web HTML notification feed selection is server-side protected. The foreground handler receives only the effective boolean from Laravel, not grades embedded in the page. External FCM delivery/background workers and already-delivered messages are not protected by this change. Structured mark notifications inspected carry titles/assessment names rather than numerical marks; manual award notifications can carry award labels. Suppressing a callback does not retract a delivered payload. A separate recipient/payload security review is required before claiming grade-derived award/push confidentiality; no Teacher/job/mobile notification delivery was silently changed.
- Arbitrary teacher messages, learning files and student-owned submissions may contain human-authored grades. These lack a reliable grade-document classification; they are not blanket-hidden. Already downloaded files/pages/screenshots cannot be recalled.

**B1 HTTP implementation and isolated tests are complete; operational/browser acceptance is pending. Full notification/all-channel security sign-off is not claimed.** No B2/C/D work, Admin UI, API change, deployment, commit or push was performed.

## Changed files and next verification gate

1. `app/Http/Controllers/studentscontroller.php`: effective Web helper/publication adapter.
2. `app/Services/StudentAssessmentReadService.php`: safe card projection including originals.
3. `app/Services/StudentGradeVisibility.php`: class documentation updated to reflect Web use; decision/cache logic unchanged.
4. `resources/views/students/layouts/app4.blade.php`: effective notification query/foreground value.
5. `tests/Feature/GradebookSafetyTest.php`: B1 trait and Phase A schema in SQLite fixture only.
6. `tests/Concerns/StudentGradeVisibilityWebChecks.php`: new coverage above.
7. This report. All earlier Phase A files/reports and unrelated user changes preserved.

Before any approved operational activation: verify all three foundation tables, migration registration/types/FKs and backup/rollback plan; never blanket-migrate. B2 verification should use authenticated Admin/Teacher/Student browsers, approved fixture restrictions and current/historical/return-visit contexts, fresh and cached configuration, direct print/review URLs, and real network payload inspection. Keep API identity, outbound/background push payloads and report/certificate release policy as explicit separate approval gates. Do not infer they are secured from the Web flag or from a hidden navigation item.
