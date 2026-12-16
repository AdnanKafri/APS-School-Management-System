# Multi-section lesson creation: Phase 1 and activation gate

## Status

Phase 1 is staged, not activated. No migration or write test ran on `127.0.0.1:3306 / aladham_oct`. There is no content, homework, media, or assessment replication in this phase.

The existing Create Lesson modal and POST route are unchanged when the feature is off, except that requests carrying Phase 1 fields are rejected. When enabled with verified schema, the default is still the current section. Teachers can opt into a checklist or all eligible sections. Each destination receives an ordinary `lectures` row, with the original title and date as received after existing request middleware, normal defaults, and no synchronization of subsequent edits or soft-deletes. No existing Student, mobile API, or grade-visibility readers changed.

## Schema and consistency

- `lesson_creation_batches`: unsigned BIGINT PK, signed Teacher/year/term/class/subject/source-room IDs compatible with existing school fields, UUID operation ID, SHA-256 payload hash, and creation timestamp. Unique Teacher/operation ID.
- `lesson_creation_members`: one immutable original destination per batch and room, restricted FK to the batch, unique nullable signed lecture ID with FK `ON DELETE SET NULL`. Teacher soft-delete retains the link. If an existing authorized hard-delete workflow removes a lecture, the receipt retains its original room but will not present a missing lesson as a valid future target.
- `lectures_creation_context`: nonunique index on `(year_id, term_id, teacher_id, lesson_id, room_id, lecture_time)` for the date-range lookup and locking. No data backfill, title uniqueness, or schema change to existing columns.

Active eligibility comes from the same timetable resolver as the Teacher Portal, using the exact subject ID. The service derives class and teacher server-side, validates the source separately even when not selected, and fails closed on ambiguous current year/term, invalid or inactive teacher, wrong grade/term/subject, old assignments, forged destinations or changed all-eligible set. Rooms in this installation have no separate active flag.

Canonical payload includes the user, teacher, academic context, source, mode, title, submitted date, and sorted destination IDs. Same authorized request returns the committed success without creating new lessons or notifications. Reusing the operation ID with different data is rejected. A genuinely new operation can intentionally create the same title/date.

Similarity compares visible/non-deleted lessons for the same teacher, subject, year, term, and selected room on the same calendar date. Matching trims/collapses Unicode whitespace and applies UTF-8 lowercase; it does not change the stored title. Teacher sees section names, existing titles, and date, and may explicitly confirm or return to review without writing. An authenticated encrypted confirmation is valid for ten minutes and binds the operation, canonical payload and exact matched-row snapshot. Selection, context or match drift requires revalidation and, where matches remain, a fresh confirmation. The token is sent only by the explicit confirmation button.

The transaction acquires the current year lock used by normal Admin timetable writes, the current-term lock, current user/teacher, room and timetable locks, and a locking similarity read. MariaDB here uses InnoDB repeatable read; the indexed date range allows its usual next-key protection against inserts into the range. Review locking/isolation before running on a different deployment. Administrative or direct SQL writers that do not follow the established locking contract are not a supported concurrency interface. A concurrent duplicate Phase 1 request is serialized and also protected by the unique receipt constraint.

Lesson rows, provenance and in-app notification rows commit together. Notices reference the new lesson and only current students in its destination, and are not created for future lessons. Replays do not queue push again. The existing notice push job runs after outermost commit, not for previews or rolled-back batches. Failed dispatch cannot undo a saved lesson; external FCM exactly-once delivery is not claimed. Phase 1 adds no new scheduled publication/push jobs.

## Isolated verification

- Disposable MariaDB: 13 tests, 194 assertions, no skips. The runner reads only the original `lectures` DDL from the known local source, creates a randomly named guarded fixture DB, installs the exact migration, and seeds no school data. Tests include parallel duplicate requests, a trigger rejecting the second insert, FK behavior, and single migration registration.
- Isolated SQLite: 13 tests, 185 assertions, one expected skip (MariaDB concurrency).
- Broader isolated regressions: 333 tests, 9,887 assertions, no failures, six expected skips. Covers timetable authority, lesson views, login/session behavior, Gradebook, and Student/Admin/Supervisor grade visibility and authorization.
- Real registered Web routes covered Teacher assignment combinations, flag-off compatibility, current/selected/all, stale and forged confirmations, existing rows and repeats, section-specific notifications, independent editing/deletion, listing/search, and Student current-section visibility.
- Headless Chrome: eight fixture checks, current and warning modal at 320/390/768/1366 px, using the real rendered Create Lesson modal and local Bootstrap/workspace assets. No operational login or Web request, no overflow or JS exceptions.
- PHP lint, 22 existing frontend checks, and whitespace checks passed. Browser verification used fixtures, not a real Teacher account.

Re-run the disposable MariaDB acceptance from the project directory:

```powershell
C:\php74\php.exe tests/Integration/lesson-batch-mariadb.php --create-disposable-database
```

Read-only before/after fingerprints matched all 177 original tables, 347,499 rows, schema, stored database objects, and all 60 pre-existing session files. Grade visibility remains ON at revision 6. The operational environment and configuration cache hashes matched; neither new table was present in the school database. No operational activation is implied by disposable verification.

## Future local activation (not executed)

1. Obtain explicit owner approval, confirm the effective CLI/HTTP target is the intended **local** MariaDB, and keep `MULTI_SECTION_LESSONS_ENABLED` absent or false. Verify backups of local environment/key and cache; create a current full DB backup and prove its separate restore.
2. Verify InnoDB, signed `lectures.id`, supported key length for the compound index, local isolation level, free space/quiet window, no active DDL conflicts, and that neither new table, the index, nor any partial migration registration already exists. Stop for inspection if any check fails. MariaDB DDL auto-commits; a failed migration can leave partial schema. Do not retry blindly, run blanket migrations, or force locks.
3. Execute exactly:

   ```powershell
   C:\php74\php.exe artisan migrate --database=mysql --path=database/migrations/2026_12_05_000001_create_lesson_creation_batches.php
   ```

4. Verify exact index definitions, both new empty tables, both FKs and the single registration; compare pre-existing schemas/data excluding the approved index/registration. Verify the ordinary single-section page still works with the flag off.
5. Only after separately authorized activation, add `MULTI_SECTION_LESSONS_ENABLED=true` to the local environment and run `C:\php74\php.exe artisan config:cache`. Verify effective Web config and real authorized Teacher modal. Smoke-check current-only and selected/all using authorized fixture contexts, the similarity review, independent copies, Student section visibility, and no duplicate notifications. Do not create real lessons incidentally.
6. To roll back, set the flag false and rebuild configuration; verify the legacy form and route behavior. Keep the two tables, index, receipts, and already-created lessons. Migration down is appropriate only with separate approval when both new tables are empty; it deliberately refuses to drop populated provenance. Do not restore an old DB over ongoing school work or delete lessons to disable the feature.

Phase 2, including use of recorded batches to publish lesson content, remains out of scope.

## Files changed

- `app/Http/Controllers/TeacherController_New.php`
- `app/Services/MultiSectionLessonCreation.php`
- `config/multi_section_lessons.php`
- `database/migrations/2026_12_05_000001_create_lesson_creation_batches.php`
- `resources/views/teachers2/teacher_lessons.blade.php`
- `resources/views/teachers2/partials/lesson_batch.blade.php`
- `resources/lang/ar/lesson_batch.php`
- `public/teachers_2/assets/css/lesson-batch.css`
- `public/teachers_2/assets/js/lesson-batch.js`
- `tests/Feature/MultiSectionLessonCreationTest.php`
- `tests/Integration/lesson-batch-bootstrap.php`
- `tests/Integration/lesson-batch-mariadb.php`
- `tests/Integration/lesson-batch-worker.php`
- This report.
