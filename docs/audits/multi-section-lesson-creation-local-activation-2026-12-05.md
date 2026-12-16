# Multi-section lesson creation: local activation

## Result

Phase 1 was activated on the approved local XAMPP target, `127.0.0.1:3306 / aladham_oct`. No production work, Phase 2, deployment, commit, or push. No real lessons, content, notifications, or accounts were used for write tests.

The [implementation audit](multi-section-lesson-creation-phase1-2026-12-05.md) remains the record of staged implementation. Its application and test sources were checked against this activation's source hashes before migration and after activation. No feature source was changed.

## Verified backup and preflight

Protected backup: `C:\Users\Lenovo\.codex\backups\lesson-batch-local-20261205-172905-c7b876c6`.

- Complete `aladham_oct.sql`: 70,818,801 bytes; SHA-256 `2cad286977377e8a9606391eb5d0b04b8b76fcf8e74428e2403fa1a8b74843d4`. Also includes the original environment/app key, cached configuration, and session-file copies. The backup is outside the working directory with a Windows ACL restricted to the current user and SYSTEM. Treat it as sensitive.
- Restored to separate `aladham_batch_restore_a7006167bcd24a10`. Using the same Laravel connector settings on both sides, all 177 original table schemas, 347,499 rows and their full fingerprints, and eight triggers matched. There were no routines or events. The original source rechecked unchanged after the restore.
- Actual MariaDB 10.4.32 on XAMPP, InnoDB, repeatable-read isolation, signed `lectures.id`, Dynamic row format, 1,040-byte maximum compound index payload, and sufficient disk headroom. No prior tables/index/registration or active conflicting target queries/transactions at the DDL gate.
- PHP 7.4.33 on the original port-8000 listener, using this workspace's `server.php`. A separate sessionless PHP 7.4 HTTP probe loaded the same application and cached configuration and verified it was connected to the expected local target. The feature was OFF in both CLI and HTTP before migration. An isolated candidate cache build demonstrated that the flag would be the only effective configuration change.

## Migration and configuration

Only the following operational migration was applied, while the feature was disabled:

```powershell
C:\php74\php.exe artisan migrate --database=mysql --path=database/migrations/2026_12_05_000001_create_lesson_creation_batches.php
```

One registration, ID 61 / batch 32:

| Addition | Verified definition |
| --- | --- |
| `lesson_creation_batches` | Unsigned BIGINT PK, signed context IDs, CHAR(36) operation UUID, CHAR(64) payload hash, creation timestamp; unique Teacher/operation. |
| `lesson_creation_members` | Composite PK batch/room; restrictive batch FK; unique nullable signed lecture FK with `ON DELETE SET NULL`. |
| `lectures_creation_context` | Nonunique, full-column index on year, term, teacher, subject, room, appearance date. |

Both tables are empty. No column or existing record was rewritten. Only the new registration row and its next auto-increment value were excluded from original-table equality checks, along with the exact added index.

After verification and the disposable legacy/bulk test run, only `MULTI_SECTION_LESSONS_ENABLED=true` was added to local `.env`. `C:\php74\php.exe artisan config:cache` succeeded. The environment/app key, template, and all unrelated effective configuration compare equal. Authentication remains enabled with the same role-specific limits and session configuration. Grade visibility remains ON, database revision 6, without emergency denial. Individual restrictions and their audit records are unchanged.

## HTTP and browser evidence

- Sessionless loopback PHP 7.4 HTTP bootstrap, using this workspace's actual rebuilt cache: flag ON, schema-ready, `aladham_oct`, same auth and grade settings, and rooms 130, 131, 154, 155 and 158 from the actual timetable resolver for Teacher 166 / subject 406. The temporary router ran outside the project on a separate random loopback port, made only read-only queries, sent no cookies, and was stopped.
- Existing server on **port 8000**: both Phase 1 CSS and JS returned HTTP 200, matched workspace source, and set no session cookie. The original listener was not restarted. This checks asset delivery, not authenticated Blade rendering or direct flag observation on the protected port-8000 page.
- **Authenticated live Teacher modal acceptance pending.** No authorized Teacher browser tab was available. No live session was impersonated or refreshed; no real form was submitted. The unchanged Phase 1 implementation already passed eight isolated Chromium checks at 320, 390, 768 and 1366 px, including RTL, selections/count, and review/cancel from the confirmation panel.

## Regression and final integrity

- After migration with the feature off: **13 disposable MariaDB tests, 194 assertions, no failures or skips**. The temporary runner used the verified pre-migration restore as its schema-only source, so it could apply the exact migration without cloning the newly added index. All writes targeted a separate guarded fixture database. Verified legacy create, flag-off rejection of multi-section payloads, eligibility, independent copies, retry/confirmation, rollback, notifications, Student isolation and no replication of existing content.
- Broader isolated regressions: **333 tests, 9,887 assertions, zero failures, six expected skips**. Covered lesson views, timetable authority, login/session behavior, Gradebook, and Student/Admin/Supervisor grade visibility and authorization.
- Operational comparison: **177 tables / 347,499 rows before; 179 tables / 347,500 rows after**. Full fingerprints for original rows, schema after removing only the approved index/registration delta, and stored objects matched. All **60** session files matched name fingerprint, content, size and mtime. The two provenance tables contain zero rows.

## Owner acceptance and rollback

1. In an existing authorized Teacher session, open `http://127.0.0.1:8000/SMARMANger/dashboard/teacher/lessons/lectures/406/166/130`. Open **إضافة درس** and confirm **الشعبة الحالية فقط** is selected and the checklist is hidden.
2. Select **شعب محددة**. Check and uncheck sections and verify the count. Select **جميع الشعب المؤهلة** and verify five destinations. Check desktop and a 390 px viewport, including keyboard navigation, the scrollable choices, and buttons.
3. Close the modal **without saving** on `aladham_oct`. Similar-lesson preview, explicit confirmation, cancel/review, concurrent retry protection, and actual creation were tested with disposable data; repeat them only in a fixture environment unless explicitly performing a real school operation.
4. If deactivation is needed, set only `MULTI_SECTION_LESSONS_ENABLED=false`, run `C:\php74\php.exe artisan config:cache`, and verify the original single-section form. Retain the index, both provenance tables, receipts, and any lessons. Do not reverse the migration or restore an older full database over operational work.
