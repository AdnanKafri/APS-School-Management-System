# Student Portal P2 and scoped UI cleanup

2026-11-27. **Local code/UI implementation complete; academic indexes NOT activated.** Read the Nov 26 investigation and Nov 27 P1 activation report first. No global-switch implementation, operational writes/DDL, environment edits, cache clearing, service restart, deployment, commit or push.

## 1. Implemented versus deferred

**Implemented:**

- Historical detail eagerly loads each result system's original `exam.lesson` relationships in batches. It retains the exact historical selection, actual term resolution, visit/legacy attribution, ordering, zero/null handling, ownership and publication/redaction checks. Modern definition reads fall **45 -> 1**, subject reads **46 -> 2** in the operational sample.
- A listing-owned `AssessmentContextReadSnapshot` batches room/actual-term/subject metadata for **all explicitly verified peers**, including other sections. The existing equivalence validator still performs every context/maximum/type check; the continuity resolver still makes every original-result, membership, placement, timestamp, conflict and return-visit decision.
- Only `StudentAssessmentReadService::listing()` supplies this optional snapshot. Existing two-argument continuity calls and ordinary equivalence validation retain fresh database reads, including Teacher/Admin writers and API consumers. No static, singleton, cross-user or cross-request positive cache; the snapshot contains no authorization decisions.
- Pending cards share the existing `AcademicVisitReadContext` instead of repeating individual visit-state lookups. Completed cards do not preload pending participation. No participation inferred, stored result moved, or old record changed.

**Deferred:** full continuity-group/result batching, membership/placement-query consolidation and historical predicate redesign. These affect safety-sensitive decisions and require a separate proof, not removal of guards. The list is **not claimed N+1-free**: definition-specific continuity queries still grow with assessments. Large unindexed marks/results scans remain. No server/buffer-pool tuning, notification change, broad shell cleanup or global-switch work.

## 2. Student UI before/after

- `students.layouts.app4` wraps the entire **الموارد والخدمات** heading/seven links in reversible Blade-only `@if (false)`, without rendering an empty section container.
- Rendered-DOM testing found legacy copies of books/medical/transport in the same sidebar. Reported before adjusting them; those copies receive the same presentation-only guard. Other existing legacy navigation is unchanged, not broadly refactored.
- Exactly two quick cards remain in the actual `students.new_subjects` view used by `/dashboard/student/lessons/{student_id}` (and the Dashboard alias): **الامتحانات والتقييمات / الامتحانات والمذاكرات المتاحة** and **السجل الأكاديمي / سنواتك ونتائجك السابقة**. Original destinations retained. Results/files card markup remains behind reversible Blade guards; routes/features remain.
- A scoped study-grid modifier gives two desktop columns; the existing later narrow-screen rule gives one column. Text children have `min-width:0` and safe wrapping. No other card/grid layout changed. Assessment/history glyphs exist in the installed MDI stylesheet; decorative icons are aria-hidden and links retain text labels.
- Other shared navigation discovered: the existing **header messages action** remains intentionally unchanged. Books/medical/transport copies were inside the same requested sidebar, not a newly expanded feature scope. No Teacher/Admin navigation changes.

## 3. Operational HTTP-kernel evidence

Confirmed local `127.0.0.1:3306 / aladham_oct`, Student **748 / user 909**, room 132, actual term 20, owned historical placement 383. Actual routes/middleware/controllers/shared Blade, process-only authenticated guard, PDO read-only transactions and isolated session/cache/views/logs. Config/global flag **false** throughout. No school login/read-state writes. These are **HTTP-kernel measurements, not graphical browser navigation/TTFB/LCP**.

| Page | P1 reference queries | Fresh before s / queries | After samples s / queries |
| --- | ---: | ---: | ---: |
| Dashboard | 26 | 0.537 / 26 | 1.205, 0.141 / 26 |
| Subjects | 26 | 0.091 / 26 | 0.115, 0.099 / 26 |
| Lessons | 29 | 0.249 / 29 | 0.281, 0.102 / 29 |
| Quizzes | 193 | 1.587 / 193 | 1.281, 1.001 / **107** |
| Results (correctly blocked) | 20 | 0.087 / 20 | 0.075, 0.145 / 20 |
| Academic Record | 21 | 0.070 / 21 | 0.107, 0.069 / 21 |
| Historical detail | 143 | 4.170 / 143 | 4.673, 4.699 / **55** |

All responses **200 / private no-store**. Two notification queries per request unchanged; no individual-state queries under global false. P1 warmed reference was about 0.10 s Dashboard, 1.51 s Quizzes and 5.14 s history. New quiz query count is down **44.6%**, history **61.5%**. Do not claim a historical wall-time improvement against the fresh baseline: it did not improve in these samples. The remaining marks reads account for about **3.36 seconds**, modern-result reads about **0.63 seconds** in the second historical sample. Fewer relationship round trips do not remove those scans.

Quiz room reads **40 -> 11**, actual-term reads **32 -> 3**, lesson reads **31 -> 2**; one extra peer-definition batch supports the snapshot. Original definitions/results are still queried under their original rules. Fresh-process bootstrap excluded; cold compilation, tiny 16 MiB local buffer pool and I/O/cache effects remain. Samples are diagnostic, not load-test percentiles or hosted predictions.

Read-only operational agreement additionally compares frozen pre-P2 readers with new readers: all five quiz card payloads agree exactly; the exam list is identically empty; both normal/legacy historical projections and all original model attributes agree, with **45 assessments** each. Model eager-load caches intentionally differ, so attribute/projection agreement is measured rather than treating incidental relation-cache serialization as an API contract. Operational grades remain blocked; enabled/restricted/unpublished/earned-zero scenarios are exercised only in disposable fixtures.

Exact profiled paths use `/SMARMANger`:

```text
/dashboard/student
/dashboard/student/lessons/748
/dashboard/student/lesson/lectures/15/132/748
/dashboard/student/room/main_quizes/132/748
/dashboard/student/results/748
/dashboard/student/academic-record
/dashboard/student/academic-record/383
```

## 4. Academic index investigation - disposable only

Actual school schema has only PRIMARY on **students_marks (2,273 rows)** and **exam_result2 (29,903 rows)**. The visit attribution table already has original-record uniqueness/context indexes. No school schema was changed.

The opt-in benchmark creates a **new guarded `aladham_academic_p2_*` database**, actual legacy column types/defaults and synthetic data at those row counts plus 129 visit links. It tests six variants: PRIMARY-only; marks student/year/room; result student-only; result student/exam; result student/room; combined. Queries include historical EXISTS/NOT EXISTS attribution and ordered history, plus current assessment selection. Three identities include missing students; fixtures include zero/null/published/unpublished results and original context. All full selected rows and defined ordering match; unordered listing SQL is compared as a complete row multiset, not assigned a new order guarantee. All stored row fingerprints stay unchanged.

Final synthetic example (three samples, median):

| Query | PRIMARY only ms | Combined candidate ms | Chosen candidate access path |
| --- | ---: | ---: | --- |
| Marks: student/year/room + visit predicate | 93.37 | 1.20 | `(student_id,year_id,room_id)`, estimated 1 vs 1,137 examined candidates |
| Results: student + assessment IDs | 137.22 | 4.33 | `(user_id,exam_id)`, estimated 154 vs 29,716 |
| Historical results: student/room + visit predicate | 141.26 | 8.42 | `(user_id,room_id)`, estimated 281 vs 29,716; no filesort |

The lighter `(user_id)` result candidate also improved both queries (9.06 / 7.87 ms); `(user_id,exam_id)` alone needed a filesort for historical order. Dual composites better match both shapes but add storage/write cost. Information-schema allocations after candidate DDL churn were 163,840 marks-index bytes and 7,946,240 result-index bytes; these are observed estimates, **not guaranteed clean-build net size, peak DDL headroom or production overhead**. No school write-overhead/load experiment performed.

**No new academic index migration was created or applied.** Candidate definitions are a proposal, not activation approval. Recommend a separately reviewed additive index slice: compare the lighter result index against dual composites with representative workload/storage and exact guarded migration/up/down/lock-failure coverage, then backup/preflight/owner approval before any operational DDL. Do not extrapolate synthetic milliseconds into a promised school-page timing. P1 indexes remain untouched.

## 5. Regression and privacy preservation

| Check | Result |
| --- | --- |
| Focused P2 SQLite agreement, invalid metadata, pending participation, transfers/returns, history, real shell/navigation | **6 tests / 153 assertions passed** |
| Broad isolated Gradebook/Student/Teacher/Admin/Supervisor, history/transfers/visits, lifecycle/login, follow-ups, lessons/media, privacy and notification regressions | **344 tests / 10,843 assertions**, no failures/errors; three expected skips (two MariaDB-specific covered separately, opt-in large-media test). This run included the first five P2 tests; the additional return-participation test passed in the final focused and MariaDB runs. |
| Disposable MariaDB actual HTTP/routes/views, foundation migration, all B1/B2/P1/P2 checks | **24 tests / 1,291 assertions passed**, DB `aladham_grade_visibility_test_922309b9f0e120ee` |
| Disposable academic index candidates | **168 assertions passed**, final DB `aladham_academic_p2_dfdcb45ec39da202`; synthetic grades/rows unchanged |
| Node frontend save/continuity/restrictions/transfer and scoped grid/icon checks | **5 files passed** |
| Syntax, Blade, encoding and patch hygiene | **10 PHP files linted**, actual shared/homepage/history views compiled/rendered in isolated fixture/profiling storage; all 16 changed/new files UTF-8 without BOM; `git diff --check` passed. No operational cache clear. |

Agreement fixtures preserve complete card payloads (including action/participation state and original IDs), all historical projected rows and original attributes, both actual terms, zero/null values, duplicate/mismatched context, explicit equivalence/conflict, absent/present visit tables, A -> B -> A, prior-visit/unlinked ambiguous participation, publication and global/individual privacy states. Invalid metadata still rejects identically. Existing Teacher/Admin/Supervisor authorization, grading/publication, transfers/rollback, Student ownership, participation/homework, API privacy and historical submission tests remain in the broader suites. No claim of exhaustive mobile-client or browser acceptance.

Rendered real-shell fixture and operational DOM confirm exactly two destination links/cards and no requested resource sidebar links. Hidden route registrations remain. Existing underlying features are not disabled; no route/controller removal or permission changes. Student messages header stays. Existing notifications' SQL/payload privacy checks pass with P1 indexes and all flag combinations.

## 6. Exact changes and database safety

Existing files changed in this P2 pass (preserving their earlier working-tree edits):

1. `app/Http/Controllers/studentscontroller.php` - only four lines for historical eager loading/comment.
2. `app/Services/StudentAssessmentReadService.php` - listing-owned peer metadata/participation batches.
3. `app/Services/AssessmentContinuityService.php` - optional read snapshot forwarded to existing validator; default path unchanged.
4. `app/Services/AssessmentEquivalenceService.php` - same validation with optional snapshot lookups; default fresh reads retained.
5. `resources/views/students/layouts/app4.blade.php` - requested navigation visibility guards only, including legacy copies.
6. `resources/views/students/new_subjects.blade.php` - two visible cards/reversible guards and decorative icon accessibility.
7. `public/student/assets/css/student-portal-v2.css` - scoped two-column modifier/text wrapping only.
8. `tests/Feature/GradebookSafetyTest.php` - adds P2 trait only.

New files:

9. `app/Services/AssessmentContextReadSnapshot.php`.
10. `tests/Concerns/StudentPortalP2Checks.php`.
11. `tests/Fixtures/student-assessment-reader-before-p2.php` - frozen pre-P2 listing reader for agreement, not runtime/autoloaded application code.
12. `tests/Fixtures/student-history-reader-before-p2.php` - frozen pre-P2 historical action/private publication helper for agreement.
13. `tests/Fixtures/student-academic-index-schema.sql` - actual schema shape only, no school data.
14. `tests/Integration/student-academic-read-index-mariadb.php` - opt-in synthetic candidate benchmark.
15. `tests/Frontend/student-portal-p2.test.js`.
16. `docs/audits/student-portal-performance-p2-and-ui-cleanup-2026-11-27.md`.

Full before/after school snapshots match **all 172 tables, every row/count/fingerprint, complete schemas, four triggers, empty routines/events and migration registry**. No exception even for migrations: **P2 applied none**. All 262,922 notifications/read states, P1 indexes, individual restrictions/events/receipts, accounts/placements/visits, grades, submissions and financial records unchanged. All mutation tests confined to guarded new disposable databases/SQLite memory and temporary storage; uploads were not touched. `.env`/`.env.example` and unrelated working-tree changes preserved. No API contract/Gradebook JSON/status changes.

Source preservation checked **621** current scoped files and the broader **1,827-file P1 baseline**. Only the eight intended existing P2 files differ from the current baseline; the earlier approved P1 migration hash is unchanged. The eight additions above complete the 16-file P2 inventory. Existing unrelated Admin/Supervisor/visibility work was not reverted, staged or overwritten. `final-source-validation.json` records the checks.

Detailed private evidence:

```text
C:\Users\Lenovo\AppData\Local\Temp\aladham-student-p2-57f0410681874f168e1e996bf2a45537
```

Contains source baseline, before/after HTTP query profiles and DOM summaries, operational reader-agreement hashes, exact database-preservation proof and test logs. Final synthetic benchmark: `%TEMP%\aladham-gradebook-2a-1496db56ea9ce27bfbc8ea85e360063b\academic-index-benchmark.json`. No school grades/names/notification bodies in report/profile output; agreement output uses hashes.

## 7. Remaining acceptance and next phase

Browser inventory has no available browser/session. **No authenticated graphical screenshot, mobile layout acceptance or browser performance is claimed.** Manual check: `/dashboard/student/lessons/748` at 320/360/390/768/desktop; two balanced cards, readable long text, correct destinations, desktop/collapsed/mobile sidebar without resource heading/links/gaps, header messages unchanged, keyboard focus and drawer behavior intact. Direct hidden feature pages retain their existing permissions; use their exact authorized URLs, not newly invented shortcuts. Existing UI/global-restriction acceptance remains separate.

Recommend the academic-index approval slice next, because measured history scans still dominate; defer broader continuity/membership restructuring until its own agreement tests/design review. Do not start the database-backed global grade switch without separate approval. **P2 scoped local implementation complete; historical wall-time and graphical acceptance limitations explicitly remain.**
