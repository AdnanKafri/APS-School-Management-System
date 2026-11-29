# Student specific grade visibility feasibility and architecture audit

Date: 2026-11-26, Asia/Damascus. Laravel 7.30.6; inspected local PHP 7.4.33.

**Read-only audit. Nothing in this report is implemented or approved for activation.** Only this report was added to the repository. No application/configuration changes, operational migrations, school-data writes, deployment or Git state-changing operations were performed.

## 1. Executive summary

The extension is feasible without changing grades, calculations, academic visits, student identity or transfer behavior. The safest design is a student-identity visibility restriction plus an immutable change-event trail, evaluated at Student/Parent presentation boundaries alongside the existing global policy and publication rules.

Recommend a dedicated Admin V2 page, not additional controls inside the already complex Students table. Keep global configuration as an overriding deny. An individual restriction can deny access, never override a global block or release unpublished results.

**Important existing gaps are not fixed by merely adding a student boolean:** legacy mobile result routes have no authenticated student/parent contract; Academic Record does not apply report-card release status to its report outcome; generic/KG report rendering bypasses that release check. Seven legacy certificate render targets are absent. Arbitrary files and push messages cannot be made confidential by hiding Blade elements. These findings require separate approval and scoped acceptance, not silent corrections during this audit.

Evidence and limits:

- Live local SELECT/SHOW inspection succeeded against `127.0.0.1:3306 / aladham_oct`. MySQL initially refused the connection; the owner restored availability. No service restart or repair was performed by this audit.
- Effective CLI Laravel configuration: `student_results.student_pages_enabled=true`, configuration not cached, policy evaluates true. This is not authenticated Web-runtime/browser verification and says nothing about deployed production configuration.
- Current year: ID 6, 2026/2027. Counts: 1,205 students; 1,331 users; 29,903 modern result rows; zero legacy `exam_result` rows; 2,273 mark rows; 1,910 report cards; zero certificates; 129 visit-attribution rows; five placement reconciliations. Zero legacy/certificate rows is not proof their routes are safe; isolated fixtures cover relevant behavior.
- Existing privacy regressions: **7 tests / 311 assertions passed**. Two additional temporary SQLite diagnostics: **2 tests / 41 assertions passed**, reproducing guest access to a published API result and report-release divergence in Academic Record. Diagnostics and compiled views lived under a nonce-named temporary storage root; no permanent tests/application files were added.
- No authenticated graphical browser acceptance was performed. Production, CDN behavior, mobile clients and external push delivery were not accessed.

## 2. Current global grade restriction architecture

### Configuration and decision flow

`config/student_results.php:4` defines `student_pages_enabled = env('STUDENT_RESULTS_PAGES_ENABLED', false)`. The other keys are `blocked_title` and `blocked_message`; there is no individual restriction key. **False means global blocking ON; true means global blocking OFF.** Missing/null/invalid textual booleans deny visibility under the normal configuration path.

`app/Services/StudentResultsVisibility.php:8` reads Laravel configuration only. It does not read `.env` for each decision, consult the student, or query a database. Its `published()` method at line 14 requires global enabled, result `status='1'` and `show_result='1'`. It is a publication predicate, not an ownership policy. It must be paired with the authorized original-result lookup.

`blockedJson()` at line 20 returns the existing HTTP-200 blocked envelope. `redactPayload()` at line 29 recursively nulls named earned-result/award/answer keys while intentionally preserving assessment/question maximum `mark` values. `redactUnpublishedPayload()` at line 48 redacts result objects with unpublished/incomplete state. This is a targeted legacy serializer, not a universal academic-data classifier.

Flow: environment or cached configuration -> `StudentResultsVisibility` -> controller/reader early block or safe projection -> Blade/JSON. The policy is not registered as universal route middleware or a model visibility scope. A new route can bypass it unless explicitly integrated.

### Caching and runtime

Cached Laravel configuration takes precedence over subsequent `.env` edits. Existing tests at `tests/Feature/GradebookSafetyTest.php:950` cover fresh/cached configuration, missing/null values and invalid textual values using isolated cache files. Config cache rebuilds/reloads belong to the normal approved deployment process; none were executed against project/production configuration during this audit.

`studentscontroller::__construct()` (`app/Http/Controllers/studentscontroller.php:83`) adds `Cache-Control: private, no-store, max-age=0` to its responses. The selected mobile read middleware at `app/Http/Controllers/Api/websitecontroller.php:79` does the same. The separate academic submission controller supplies its own private/no-store headers. This discourages new caching; it cannot recall an already rendered tab, screenshot, downloaded report, forwarded file or delivered push.

### Authentication is separate

Web routes inherit `web` and `rolestudent` (`routes/student.php:5`, `routes/web.php:237`). `app/Http/Middleware/rolestudent.php:19` requires a logged-in type-0 operational student and checks route/input `student_id` against the linked identity. Placement IDs and certificate IDs need additional controller/service ownership checks. Type-2 Admins and Teachers do not gain Student access through this middleware.

API routes inherit the `api` group, which supplies throttling/bindings, **not authentication** (`app/Http/Kernel.php:55`; `app/Providers/RouteServiceProvider.php:75`). `EnsureOperationalStudent` checks existence/lifecycle and only checks identity when a Student happens to be authenticated (`app/Http/Middleware/EnsureOperationalStudent.php:13`). It does not require authentication or validate a Parent-child relationship. A configured token guard in `config/auth.php:47` is not protection unless a route uses it. Mobile login returns account data without establishing that token/session contract (`Api/websitecontroller.php:863`).

## 3. Visibility surface inventory

All Web suffixes below are relative to `/SMARMANger`; API suffixes to `/api`. Active route registration was inspected from the bootstrapped router as well as route files. Commented routes were not counted as live endpoints.

| Surface and active route | Controller / reader / view evidence | Current protection and future individual-policy point |
| --- | --- | --- |
| Dashboard `/dashboard/student`; assessment landing `/dashboard/student_exam` | `studentscontroller.php:498,3063`; `students.new_subjects`, `students.student_exam`; `routes/student.php:11,115` | Navigation/subject/section metadata remains available. No blanket module denial is needed; centralize the effective visibility value wherever grade-bearing widgets are added. |
| Main quizzes `/dashboard/student/room/main_quizes/{room_id}/{student_id}` and exams `main_exams/...` | `routes/student.php:54`; `studentscontroller.php:727`; `StudentAssessmentReadService.php:18,28,37`; `students.new_student_quizes`, `new_student_exams`, `partials/assessment_list.blade.php:53` | Current membership/year/actual term and linked identity are checked. Reader exposes permitted grade/link only when completed/published. False retains titles/subjects and hidden state. Individual decision must be resolved for the same student before constructing cards, including carried originals. |
| Original modern result `/dashboard/student/view/main_exam/{exam_id}` | `routes/student.php:35`; `studentscontroller.php:2185`; `StudentAssessmentReadService.php:94`; `students.assessment_result` or `students.new_view_main_exam2` | Own original result, exact assessment context and current/historical placement, then global/publication check. Gate the direct URL, not just the card link. |
| Legacy result `/dashboard/student/view/exam/{exam_id}` | `routes/student.php:31`; `studentscontroller.php:1697`; `students.new_view_test` | Own `exam_result` and global/completion/publication predicate. Current database has no legacy rows; covered by architecture/test inspection rather than real legacy results. |
| Legacy section assessment list `/dashboard/student/room/exams/{room_id}/{student_id}` | `routes/student.php:52`; `studentscontroller.php:697`; `students.new_student_exams` | Early whole-page global block. This older path is not the modern safe card projection; retain its separate integration/test case. |
| Marks `/dashboard/student/results/{student_id}` | `routes/student.php:77`; `studentscontroller.php:2476`; `students.results.blade.php:21` | Early block and identity check; mark lookup uses current operational room/year. Mark JSON/totals are not filtered by individual assessment publication here. Do not replace existing aggregate semantics without approval. |
| Subject legacy overview `/dashboard/student/lessons/details/{lesson_id}/{student_id}` | `routes/student.php:84`; `studentscontroller.php:1200,1230`; actual return view is `students.new_courses`, not the unused `lesson_detail` file | Official mark model is omitted when globally blocked. Legacy subject component release flags on assignment/subject paths are separate mechanisms. |
| Lesson content `/dashboard/student/lesson/lecture/content/{lesson_id}/{student_id}/{lecture_id}`; sibling lecture homework/quiz/exam routes | `routes/student.php:24,37`; `studentscontroller.php:2258,2315,2334`; `students.new_lecture_content.blade.php:749,1017` | Only completed/published result properties are populated; content, homework and participation remain usable. Do not block learning content to enforce grade privacy. Review all legacy sibling views when integrating the individual decision. |
| Academic Record list `/dashboard/student/academic-record` | `routes/student.php:116`; `studentscontroller.php:3098`; `students.academic_record` | Non-grade timeline remains accessible; one representative card/year and future-year exclusion are existing timeline rules, not restriction storage. |
| Academic Record detail `/dashboard/student/academic-record/{placement_id}` | `routes/student.php:117`; `studentscontroller.php:3178,3307,3358`; `StudentAcademicHistory.php:14`; `students.academic_record_show.blade.php:182` | Selected placement ownership/context and visit attribution are preserved. False clears mark components/term/year values, report outcome and assessment values/raw grade models, retaining attendance/metadata. True checks result-row publication, but does not check report release for historical outcomes; see section 4. `legacy_context=1` must never bypass either visibility layer. |
| Current report `/dashboard/student/view/report/card` | `routes/student.php:121`; `studentscontroller.php:3396,3436,3465,3552`; `students.generic_report_card` or shared `admin.certificate_*_updated` templates | Global block before output. Ordinary reports additionally use `report_card_details.report_card_status` and report adjustability/term logic. Generic/KG branch returns earlier. These shared Admin templates must not receive a global Student restriction inside the template, because Admin use must remain unchanged. |
| Print/PDF from displayed reports | `resources/views/admin/certificate_first_grade_updated.blade.php:785`, `certificate_second_grade_updated.blade.php:1310` and analogous templates | Existing browser `window.print()` prints already rendered HTML. No separate Student PDF-generation API was found in the inspected routes. Gate HTML before rendering, as well as any future server PDF/export action. Already downloaded documents cannot be revoked. Admin report/export routes remain role-protected and unaffected. |
| Medals `/dashboard/student/medals/{student_id}` | `routes/student.php:98`; `studentscontroller.php:2855`; `students.new_medals` | Whole-page global block; assessment medals also filter completion/publication. Classroom awards are a different source. Decide whether all non-grade awards should share the future restriction rather than silently changing scope. |
| Certificate metadata `/dashboard/certificates/{room_id}` and template choice POST | `routes/student.php:105`; `studentscontroller.php:668,674`; `students.student_certificates.blade.php:34` | Own certificate list metadata/template selection remains available under the current policy. Template choice does not release grades. No numeric certificate marks exist in the inspected certificate schema. |
| Certificate render paths `/dashboard/edit_2/{id}`, `newcertificate/{id}`, `new44/{id}`, `ncertificate12/{id}`, `newcerti12/{id}`, `certificate_22/{id}`, `new22/{id}` | `routes/student.php:107`; `studentscontroller.php:2957-3059` | Each checks certificate ownership before global blocking. All seven target legacy views are missing in this checkout; see section 4. Do not equate a blocked-page test with successful enabled certificate rendering. |
| Own historical submission `/dashboard/student/academic-record/{placement_id}/submissions/{kind}/{submission_id}` | `routes/student.php:118`; `StudentAcademicSubmissionController.php:9`; `StudentAcademicHistory.php:47` | Placement/student ownership, visit link and confined `filesstudents/` path checked. No grade flag: these are student-owned submitted files, not generated grade reports. Preserve that distinction; embedded manually annotated grades require a document-classification decision. |
| Protected Teacher learning attachments `/lesson-content/attachments/{attachment}/{mode?}` | `routes/web.php:230`; `LessonContentController.php:34`; `LessonContentAccess` | Authorization/storage protection, not grade privacy. Keep learning materials accessible; do not apply a blanket grade download block to this endpoint. Legacy public media/files also cannot be made private by grade UI checks. |
| Header notifications / foreground push | `students/layouts/app4.blade.php:147,1388,1452` | Omits structured types 3/7/9 when false; JS uses a server-rendered global boolean. Future UI needs the per-student effective boolean, but client hiding is not delivery enforcement. |
| Mobile main lists `/dashboard/student/main_quize/{room_id}/{student_id}`, `main_exam/...`; result review `/dashboard/student/exam/view_quize/{exam_id}/{student_id}`, `view_test/...` | `routes/api.php:194,204`; `Api/websitecontroller.php:2541,2663,1905,2044` | Existing early blocked envelope and selected response redaction/publication checks. No authenticated ownership contract; isolated guest disclosure reproduced when enabled. |
| Mobile lesson details `/get_student_lesson_details/{room_id}/{subject_id}/{student_id}/{lesson_id}/{type_id}` | `routes/api.php:183`; `Api/websitecontroller.php:1240`; middleware allowlist at line 88 | Preserves metadata/homework; redacts named earned fields and official mark payload when false. This is a legacy key-based adapter, not universal field-level authorization. |
| Mobile medal/report/certificate `/dashboard/student/medals/{student_id}`, `graduate/{student_id}/{room_id}`, `get_certificate/{student_id}` | `routes/api.php:218`; `Api/websitecontroller.php:131,2979,2991` | Medals/report use early block. Certificate endpoint retains metadata and is only serializer-filtered. Report endpoint returns legacy placeholder totals/link, not a demonstrated authoritative report calculation. `student_graduate222` exists in controller but has no active route in the router inventory. |
| Parent app `/homeworke/{student_id}/{lesson_id}/{parent_id}`, `/test/...`, `/quize/...`, `/exam/...`, `/certificates/{student_id}/{parent_id}`, `/app_parent_children/{parent_id}` | `routes/api.php:239`; `Api/websitecontroller.php:3104-3245`; selected response middleware line 89 | Quiz/exam early blocks; homework/test/certificates pass through redaction. No verified parent-child auth boundary. `App\Parents` is referenced but its model is absent locally; these paths are legacy/incomplete, not an authenticated Parent Portal. Do not advertise new Parent protection until that contract is validated. |
| Assessment start/resume/submit and file-upload APIs | `routes/student.php:29,33,66`; `routes/api.php:188-202`; corresponding `start_*`, `save_*`, `upload_*` methods | Submission/participation must remain usable while results are hidden. Inspected save APIs return success/status rather than numeric results; start responses provide questions/maximum/timing. Some legacy GET start/question endpoints write attempt timestamps: they were NOT called on school data. Audit future responses independently; do not block the whole assessment operation. |
| Teacher/Admin Gradebook, assessment grading and reports | `routes/gradebook.php:10`; `Teacher/TeacherGradebookController.php:41,71`; `GradebookReadService.php:35`; `TeacherAssessmentService.php:18,37`; Admin report routes in `routes/admin.php:17` | Auth/role/current assignment/entry locks, not Student visibility. Keep raw shared computation readers intact; apply the new policy only at Student/verified Parent output boundaries. No separate authenticated modern Student result API was found; `/api/user` authentication does not cover the legacy groups. |

## 4. Existing gaps and bypass risks

These are **existing findings**, not implementation changes or evidence that all current protections fail.

| Finding | Evidence and impact | Disposition |
| --- | --- | --- |
| High: legacy API published-result ownership is not authenticated | Router reports only `api, student.operational` on `view_quize`; middleware permits guests for operational IDs. Temporary fixture requested another identity's published result without login: HTTP 200 and `student_result=37.25`. Same route returned blocked/no grade when global false. `Api/websitecontroller.php:2044`; `EnsureOperationalStudent.php:25`. | Separate approved API identity/authentication workstream. Individual restriction by untrusted supplied ID is not ownership protection. No real student data was requested through this route. |
| Confirmed release divergence: Academic Record ignores report publication status | `studentscontroller.php:3345` projects `Report_card.final_result`; no `report_card_details` release lookup in this history path. Fixture with `report_card_status=0` still displayed `91.75` under global true. False still redacts it. | Owner must decide whether report release applies to historical outcomes, and approve a targeted consistency fix. Individual denial must not accidentally become a release override. |
| Generic/KG current report skips ordinary release gate | Early return at `studentscontroller.php:3436` precedes ordinary `report_card_status` guard at line 3465. This is confirmed code ordering, not a live KG disclosure test. | Explicit policy decision and separate acceptance; do not claim all current reports already share one publication gate. |
| Certificate enabled rendering incomplete | `view()->exists()` returned false for `students.edit-2.index`, `students.new.index`, `students.new44.index`, `students.ncertificaate.index`, `students.newcerti.index`, `students.certificate-2.index`, `students.new2.index`. Current school has zero certificates. Ownership/global-false tests pass before these targets render. | Deferred legacy repair/validation if certificate issuing is in release scope. Do not create views during this audit. |
| Delivery outside protected result responses | Teacher push writers send award/grade-event notifications without the Student visibility policy (`TeacherController_New.php:5128,6438`). Header suppression does not prevent native/background delivery. Inspected homework event body is a title, not a numeric grade; do not infer all messages contain grades. Public files/messages can contain manually authored academic information. | Define sensitive payloads and document ownership before claiming full confidentiality; no blanket notification/file censorship proposed. |
| Legacy adapters and parent scope are incomplete security boundaries | Recursive redaction covers named keys, not arbitrary narrative text, new scalar aliases or downloaded file contents. Parent model/auth path is incomplete. | Allowlisted future projections and explicit target identity; do not silently rewrite mobile contracts. |
| Existing historical-context imperfections | Some certificate render methods derive current room/year; legacy term labels use term ID 1 versus all others (`studentscontroller.php:1713`, API line 2072); timeline excludes futures via year-ID ordering. | Record as legacy context risks, not part of this restriction implementation. Never fix historical dates/attribution automatically. |

No unprotected numeric-grade bypass of the **global-false** state was reproduced in the focused Student Web tests. This is a bounded finding, not a guarantee covering arbitrary uploaded documents, every legacy API field or all push clients.

## 5. Feasible persistence designs

Live schema inspection found no dedicated student-grade restriction. Existing fields are described below; no table was added.

| Option | Compatibility, cost and performance | Integrity, audit and rollback | Assessment |
| --- | --- | --- | --- |
| A. Dedicated identity-based restriction row | One unique indexed `student_id` lookup/request, or one batched LEFT JOIN for Admin lists. Does not expand every serialized Student model/API object. Adds small focused tables/migration. | Clear semantics, revision/concurrency metadata and separate append-only events. Absence is legacy unrestricted behavior. Can be staged independently; rollback must preserve denial semantics and audit data. | Recommended. |
| B. Field on `students` or `student_details` | A boolean on `students` is the smallest read path, often zero extra query when already loaded. Details table is optional/legacy and a worse home. Migration alters a central heavily used table and may expose the field through unqualified serialization. | Boolean alone cannot answer who/when/history. Actor/revision/event support is still needed; prevents meaningful reduction to a single-field change. Adds unrelated writes to student identity during administration. | Viable if absolute schema minimalism is preferred, not best separation here. |
| C. Reuse existing flags/status | `students.hidden` is supervisor/list exclusion (`DashboardController.php:17174`); lifecycle archives block operational login; `quize_status` has legacy global writers (`admincontroller.php:149,161`); subject component flags are publication-related; `show_result` belongs to an assessment result; `report_card_status` belongs to class/year issuance; Gradebook OPEN/LOCKED controls editing. | Reuse would conflate unrelated rules, risk grade/publication writes, omit historical results and make unrestriction destructive or ambiguous. | Reject. No existing mechanism is a safe account-wide individual visibility switch. |

Live types matter: `students.id` is signed `int(11)`; `users.id` is unsigned bigint. Both parents are InnoDB. A future FK must match the actual parent type, not blindly use Laravel `foreignId()` for both. Old migration `database/migrations/2021_08_23_070029_create_students_table.php:16` only describes an ID/timestamps shell and is not a complete current schema specification.

## 6. Recommended architecture and minimal data contract

**Proposed, requires approval:**

1. `student_grade_visibility_restrictions`: surrogate ID optional; unique signed INT `student_id`; boolean `restricted`; monotonically increasing revision; unsigned-bigint last actor; changed/created timestamps. No room, placement, year or invoice FK in the account-wide design. Optional private reason only if the owner approves it; never publish it to the student by default.
2. `student_grade_visibility_events`: immutable ID, student, actor, old/new restricted state, old/new revision, timestamp, operation/batch UUID and source. Restrict/unrestrict in the same transaction as the state change. No history deletion when an account is cleared. Preserve actor identity; no cascading audit deletion. Fit FK/deletion retention into existing school policy before choosing actor retention behavior.
3. Retain `StudentResultsVisibility::enabled()` as the global configuration-only contract. Add an explicit student-target decision, e.g. `decisionForStudent(studentId)`, only after authentication/ownership resolution. Return `allowed`, global-denied/individual-denied/unavailable reason for internal use; students receive neutral localized copy, not administrative reasons.
4. Student-aware publication uses that decision AND the original result's completion/publication/context rules. Do not add an Eloquent global scope that hides marks from Teacher/Admin/Gradebook readers. Do not rely on an ambient user to guess the target of a Parent/API request.
5. Load the decision once per request/target and reuse in cards, history, reports, certificate renders, JSON and notification projection. Server-render only an effective boolean for optional frontend UX. Never send grade payloads and expect JavaScript to hide them.

Absence of a restriction row means individually unrestricted, preserving existing behavior. A missing table, query exception or malformed restriction value is **not** equivalent to no row: fail closed for grade-bearing output, log an internal diagnostic, retain safe metadata where possible, and show a neutral retry/unavailable state. Global denial can short-circuit before the restriction lookup. Schema readiness must be an explicit activation gate, not an automatic silent fallback.

This design is a read/display policy. It must not write grades, set `show_result=0`, reset earned zeroes, close placements or alter Gradebook JSON/status storage.

## 7. Proposed Admin workflow and authorization

Recommend a dedicated V2 page **إتاحة النتائج للطلاب**, linked from the existing Gradebook area. Actual active Students page extends `admin.layouts.v2` (`resources/views/admin/student.blade.php:1`); sidebar is `admin.components.sidebar` (`layouts/v2.blade.php:1032`, `components/sidebar.blade.php:135`). Do not add a third bulk action to the Students transfer/archive toolbar in the first slice.

Proposed flow: show global release banner -> search name/student number -> optional active-year class/section filters -> select explicit students -> choose **حجب النتائج** or **إلغاء الحجب الفردي** -> review selected count -> confirm -> show changed/already-matching/conflicted counts and actor/time. Unrestriction while global disabled must say the global block still applies. Reset filters must not reset restrictions. Pagination preserves filters, not an implicit selection of unseen students. Start with selecting visible rows, clearly distinguish any later all-filtered selection.

Use `students.id` for mutation targets; display `public_record_number` as the human school identifier. Class/section filtering must reuse `Student::currentMembership` / `CurrentStudentMembership`, not `room[0]`, future preparation or arbitrary historical enrollment. Account-wide search should also find a retained student without current enrollment and label missing current context; do not silently exclude them from restriction management. Search historical/archived accounts only through explicitly labelled filters.

Current permission reality: `roleadmin` admits type 2 and rejects Officer type 8 (`app/Http/Middleware/roleadmin.php:24`). `AuthServiceProvider.php:35` grants every ability to type 2 before role permissions are consulted; `User::hasAbility()` at line 51 and `Role::getPermissionsAttribute()` do not override that early grant. The live roles table contains ten roles with differing permission lists, but these do not narrow type-2 access to this route family. `can:student_marks` alone therefore is not a least-privilege restriction among Admins.

Owner must choose either all existing type-2 Admins or a genuinely narrower authorized set. For the latter, add a dedicated ability with a narrowly reviewed exception to the broad allow rule or an explicit local authorization check; simply adding a config permission is insufficient. Teacher, Student, Parent, Officer and unauthenticated access must remain forbidden. No authorization change is made here.

## 8. Global and individual precedence

| Global restriction | `student_pages_enabled` | Individual restricted | Effective grade access |
| --- | --- | --- | --- |
| ON | false | false/absent | No |
| ON | false | true | No |
| OFF | true | false/absent | Only when ownership, academic context and existing publication permit |
| OFF | true | true | No |

`effective = global_enabled AND NOT individually_restricted AND authorized_context AND existing_publication`.

No individual allow override, no automatic release on transfer, no result-row publication edits when restrictions change. Config cache changes affect the global term; DB updates affect the individual term and do not require a config-cache rebuild.

## 9. Security and privacy design

- Deny before rendering/serializing any earned-grade component, total, average, rank, pass/fail or grade-derived award. Numeric maxima and assessment titles are not earned marks. Do not redact every field named `mark` indiscriminately during an active exam.
- Cover direct result URLs, historical and `legacy_context` views, JSON/AJAX, printable HTML and grade-bearing downloads. Preserve existing context/ownership/publication checks; Student denial must not leak another student's identity or restriction reason.
- Preserve learning attachments, homework instructions, timetable, attendance, resources, finance and normal navigation. Do not blanket-block all file downloads or submissions. Arbitrary graded PDFs/images require reliable classification; filename/MIME cannot determine sensitivity.
- Neutral Student response: **النتيجة غير متاحة حالياً**. Administrative reasons and actor/event history stay Admin-only. Unchanged data must not be misrepresented as zero or missing.
- Private/no-store headers on every protected response, including separate download controllers; no shared page/fragment cache containing another student's decision/grades. Avoid globally cached Eloquent models or static decision maps.
- Browser history/back-forward snapshots and open pages cannot be revoked remotely without a separate refresh/session design. Recheck authorization/policy on every new request; do not promise screenshot/download revocation.
- Mobile identity is a separate approval gate. Numeric route IDs and `student.operational` do not authorize requests. Verified Parent access must resolve an authenticated relationship before a student-target policy lookup. Preserve existing mobile contracts until an explicitly approved migration, but document any remaining channel as unprotected rather than claiming end-to-end confidentiality.
- Outbound/background push requires server-side recipient/payload handling if grade-bearing notifications are in scope. Hiding foreground JS alone is insufficient. Keep unrelated free-text messaging operational; do not silently scan/censor notes.

## 10. Transfers, academic history and grading compatibility

Restrictions should, by recommendation, belong to the permanent `students.id`, not linked account ID, room, class, placement, assessment or term. This naturally survives same-section/year moves, A -> B -> A visits, rollover, account credential changes and restore. Cross-year persistence is still an owner decision, not assumed approval.

`AcademicVisitRecords` maps original rows to visits (`app/Services/AcademicVisitRecords.php:14,26`); the model trait protects writes and scopes active mark/report rows (`app/Concerns/BelongsToAcademicVisit.php:11,29`). `StudentAcademicHistory.php:14,47` and the controller's historical reader use selected placements and original file ownership. Leave all attribution, interval/reconciliation evidence and historical read-only behavior intact.

`AssessmentContinuityService.php:40` resolves carried originals using the operational student/context and retained original IDs. Restrict based on the target student, then check publication on the original result, not a destination placeholder. Never duplicate or move results to implement visibility. Earned zero is a grade, not an absent record.

`GradebookReadService.php:35` is shared by Admin, Teacher and aggregation. `TeacherAssessmentService.php:18,37` owns current timetable/member authorization, grade-entry windows, locks and write safety. Do not put the Student restriction into these shared reads/writes, `AssessmentResultSafety`, transfer services or model save hooks. Grade entry, totals, report generation by staff and immutable historical originals must be unchanged. Restriction changes may affect only Student/verified Parent output.

Keep account archiving separate: the existing operational middleware already prevents archived Student login. Recommended restriction state persists on archive/restore and must not be automatically cleared. No new graduated-student lifecycle status is proposed. `StudentDeletionService.php:29` already discovers retained student/actor columns and FKs; a new restriction/event reference would make hard deletion history-retaining by design. Test this deliberately and keep Archive as the safe alternative.

## 11. Performance and operational behavior

Measured baseline: twenty calls to current `StudentResultsVisibility::enabled()` issued **zero database queries** in isolated instrumentation. The current policy is configuration-only. `StudentAssessmentReadService.php:37` resolves a policy object before mapping cards; retain that shape rather than adding a student lookup inside `published()` for every result or every historical row.

Proposed budgets: global denial -> zero restriction queries; global enabled Student request -> at most one indexed restriction-row query reused by header/cards/history; Admin paginated list -> one LEFT JOIN or one batched lookup, not N+1. Use request-lifetime memoization with explicit student keys; no cross-request static cache. Global-policy calls themselves must remain query-free.

No distributed cache is needed for roughly 1,200 retained students/900 operational students. If later cached, invalidate after commit on every changed student and avoid a stale allow after restriction. Long-running worker lifecycle must clear request-scoped state. Config caching must not freeze DB restriction decisions.

Bulk writes: validate distinct explicit IDs/server permissions, lock students in consistent order, read current revision/state, apply only actual changes and write events in one transaction. Use bounded SQL batches without silently selecting unseen students or claiming all succeeded after partial failure. Retry with an operation UUID must not duplicate events. Reject stale conflicting unrestriction rather than silently last-writer-wins. Keep transactions short; student locks interact with existing transfer locks, so test concurrency/deadlock retries. No table-locking grade scan, financial join or full-history reconstruction is needed.

## 12. Required future database and application changes

Not implemented:

- One reviewed additive migration for dedicated restrictions/events, correctly typed unique/FK/index definitions and no grade backfill. Inspect exact production types/engine, backup and reconcile physical-table versus migration state before activation. No blind blanket migrate.
- Small models/state writer and student-aware read decision contract. No modification to Student identity values or academic records; event writes occur only for authorized real management actions.
- Targeted call-site integration from the inventory: Student controller helpers, assessment projections, Academic Record/report/certificate output, shared Student layout notification projection, separate sensitive document endpoints and explicitly approved API adapters. Preserve global `enabled()` callers and Teacher/Admin semantics.
- Dedicated Admin controller, request validation, route authorization, V2 Blade, localized messages and bulk JS with CSRF/feedback. Reuse membership/filter patterns without touching transfer implementation.
- New regression coverage and deployment health checks. Existing `.env` key/default remain; a staged implementation enablement mechanism needs approval so missing schema cannot become a fail-open escape.

Rollback must not remove an active restriction while releasing all grades through old code. Safe emergency rollback: keep global Student results disabled, preserve new tables/events, then roll back application code under approved operations. Do not drop a populated restrictions/audit table or rewrite publication flags. Forward fixes are preferable once controls are used.

## 13. Risk assessment

| Risk | Severity | Required safeguard |
| --- | --- | --- |
| Claiming account-specific confidentiality while unauthenticated API result reads remain | High | Explicit channel scope and separate identity remediation; do not label the entire system protected. |
| Releasing unpublished reports/history when clearing an individual restriction | High | Approved publication contract and targeted release consistency acceptance. |
| Admin access too broad due to unconditional type-2 gate | High if narrower management is required | Explicit owner role policy, route and writer enforcement; test actual Gate behavior. |
| Fail-open missing-table/DB/cache path | High | Readiness gate, missing-row versus lookup-failure distinction and neutral fail-closed grade response. |
| Model scopes conceal marks from staff/calculation/transfer | High | Output-boundary implementation only; before/after original-ID/zero/total tests. |
| Stale decision or concurrent unrestriction | Medium/high | Request-only memoization, transactional revision/event checks, post-commit invalidation if ever cached. |
| Misclassifying learning/submission files or follow-up ratings as grades | Medium/high | Explicit product scope and document classification, not broad attachment or module denial. |
| Missing legacy certificate/Parent routes block full acceptance | Medium | Document deferred channels; dedicated fixtures and scoped repairs only after approval. |
| FK/type or rollback mismatch | Medium/high | Live schema preflight, signed Student INT, correct actor bigint, disposable migration tests, retained audits. |

## 14. Estimated implementation difficulty and effort

Planning estimates, not a delivery commitment; one experienced maintainer, with review/QA time included approximately:

| Workstream | Difficulty | Estimate |
| --- | --- | --- |
| Final policy/scope/permission decisions | Product/academic review | 0.5-1 day |
| Restriction schema/events and transactional writer | Moderate | 1-2 days |
| Central Student decision and Web surface integration | Moderate/high legacy coverage | 2-3 days |
| Dedicated Admin search/filter/bulk UI and authorization | Moderate | 1-2 days |
| Historical/publication/documents regression fixtures | Moderate/high | 1-2 days |
| Local acceptance and deployment/rollback preparation | Moderate | 0.5-1 day |
| API/Parent authenticated identity migration and client compatibility | Separate high-risk workstream | Not reliably estimable without supported-client/authentication decisions |

Indicative Web-first implementation: roughly **6-10 engineering days after decisions**, with workstreams partially overlapping. Do not include API confidentiality, missing certificate restoration or a report-release policy redesign implicitly in that estimate.

## 15. Phased implementation and test/deployment plan

1. **Approval gate:** choose visibility channels, persistence across years, permission population, report publication contract and treatment of qualitative ratings/grade-bearing files. Document existing gaps separately.
2. **Foundation only:** additive restrictions/events and explicit decision contract; disposable MariaDB schema/rollback tests, uniqueness/FK types and fail-closed tests. No operational activation or legacy result rewrite. Acceptance: existing global behavior unchanged when no restriction row exists; audited idempotent state transitions.
3. **Student Web integration:** migrate each inventoried result-bearing output; neutral hidden states, safe metadata and originals preserved. Acceptance: direct HTML/JSON/print/download denial where appropriate, no Teacher/Admin or learning access regression. Missing certificate targets are either separately repaired or explicitly excluded from enabled-render acceptance.
4. **Admin management:** V2 page with indexed search/current-context filters, visible selection/effective-state explanation, audited restrict/unrestrict, no changes to transfer/finance. Acceptance: real route permission tests and conflicting bulk-action rollback.
5. **Controlled release:** reviewed backup, explicitly scoped migration, schema/feature readiness checks, config/runtime verification, browser QA on authorized test accounts and documented rollback. No real school test restriction without approval.
6. **Separate API/Parent gate:** approve authentication/relationship/client upgrade strategy and then integrate the same decision contract without weakening publication. Keep an explicit unresolved-channel warning until acceptance passes; do not silently break existing clients.

Future acceptance matrix:

| Scenario | Expected assertions |
| --- | --- |
| Four global/individual combinations; missing row | Precedence table exact; global false always hides; no row preserves prior authorized/publication behavior. |
| Completed/published, unpublished/incomplete, earned zero, null | Only permitted original data exposed; zero preserved internally and visible only when allowed; no placeholder masquerading as grade. |
| Current/old year, same-year transfers, A -> B -> A, legacy/unattributed records | Same identity restriction across visits if approved; selected historical context/IDs unchanged; no copying, merging or invented attribution. |
| Direct result/history IDs, query legacy_context, AJAX/JSON, certificate/print/PDF | Ownership first, effective decision and appropriate publication; no HTML attributes/embedded grade JSON; no grade-bearing download bypass. |
| Student learning/homework/assessment actions, schedule/attendance/finance | Remain operational with grades hidden; upload/start/submit contract and original limits preserved. |
| Teacher/Admin Gradebook, totals, reports and entry | Values/calculations, zeroes, source mappings, immutable originals, timetable authorization and entry locks unchanged. |
| Parent/mobile routes | Global/individual deny and real identity/child checks; unchanged approved envelopes; old clients explicitly tested; no claimed ownership protection from ID-only checks. |
| Admin guest/Teacher/Student/Officer/wrong Admin role | Forbidden on both UI and POST; CSRF, validation and explicit target IDs enforced. |
| Bulk duplicate IDs, mixed unknown/archived identities, repeated request, conflicting Admin edits | Clear validated outcome, atomic changes/events, idempotent UUID, revision conflict and no partial misleading success. |
| DB lookup/write failure, absent schema, rollback, deadlock/transfer concurrency | No fail-open, no partial restriction/audit, no grade/finance mutations; readable failure; retries deterministic. |
| Config fresh/cached; stale tab; cache invalidation | Global config semantics unchanged; new requests obey DB state; no promise of recalling already delivered content. |
| Performance | 0 restriction reads on global deny; <=1 per Student request on allow; no per-card/student growth on Admin pages. |

Audit-time validation already performed: seven existing privacy tests and two temporary diagnostic tests pass. The diagnostic API test initially required an empty `questions` fixture table; correcting that isolated fixture did not require application changes. Migration/deployment acceptance above is a future plan, not an action taken in this audit.

## 16. Decisions requiring owner approval

| Priority | Decision and realistic alternatives | Recommendation and consequence | Blocks |
| --- | --- | --- | --- |
| 1 | Web-only first with documented API exposure, or full cross-channel release requiring authenticated mobile/Parent upgrade | Web-first is the smallest compatible slice, but cannot be called system-wide confidential. Approve API remediation separately if all-channel confidentiality is mandatory. | Release claim/scope; API slice |
| 2 | Individual restriction lasts across all years/visits, or explicit year-scoped restrictions | Permanent-student, all-years until manual removal best matches the request and preserves transfer independence. Year-scoped policy needs a different key/UI and explicit expiration rules. | Schema design |
| 3 | All existing type-2 Admins, or selected authorized Admins | Restrict to an explicitly approved managerial set if feasible; requires a real exception/local check to the current unconditional Gate allow. Do not pretend role labels already enforce it. | Admin writer/UI |
| 4 | Ordinary report release applies to Academic Record/KG too, or historical outcomes intentionally have a separate release policy | Recommend one documented report-release contract, preserving per-result publication; approve scoped correction of confirmed divergence before claiming uniform publication safety. | Report/history release acceptance |
| 5 | Hide only numeric grades/grade-derived outcomes, or also qualitative follow-up levels, teacher notes, behavior awards and certificate metadata | Match existing global scope first. Keep follow-ups, attendance and unrelated content available unless separately approved; free text can mention performance. | Final surface scope |
| 6 | Only generated grade documents, or also identified teacher-annotated student submissions | Gate reliably classified grade-bearing documents, never all submissions/learning files. Public legacy files require a separate protection/retention plan if in scope. | Document confidentiality claim |
| 7 | Dedicated table plus immutable events, or identity field plus events; optional reason/retention and actor visibility | Dedicated tables, neutral Student copy, Admin-only audit, no automatic deletion. Explicit retention policy and rollback approval before operational migration. | Foundation activation |
| 8 | Standard explicit visible-row selection first, or all-filtered/across-page bulk actions immediately | Visible-row selection first, with clear count/confirmation. Defer implicit all-filtered operations to keep the first release safe. | UI acceptance, not policy foundation |

### Owner discussion summary

Proceed only after scope and policy approval. Reuse the existing global switch and academic readers; add a small permanent-student restriction and audited Admin writer at presentation boundaries. Do not reuse lifecycle/publication flags or alter stored grades. The Web foundation is practical; unauthenticated legacy APIs, report-release divergence and missing legacy certificate targets must remain explicit limitations or receive separate approved fixes before broader confidentiality/production claims.
