# School authentication: local activation

Date: 2026-12-03, Asia/Damascus. Owner explicitly approved local migration and activation.

## Result

**ACTIVATED LOCALLY.** Existing port 8000 serves the enabled feature. No hosting/production changes, real-user authentication tests, credential changes, restriction changes, commits, pushes or deployment.

The earlier implementation/activation-gate report remains a historical record of the staged implementation. This report records the subsequently authorized activation.

## Backup and preflight

- Effective Laravel target and actual server verified: `127.0.0.1:3306 / aladham_oct`, XAMPP MariaDB `10.4.32-MariaDB`, local XAMPP data directory/process. No remote URL/socket or alternate connection was used.
- Original state: authentication feature OFF, cached configuration, file sessions, 120-minute lifetime. Global grade control: database mode, ON, revision 6, emergency override not denying. Individual restriction tables and audits included in full preservation fingerprints.
- All 175 tables InnoDB, approximately 92,323,840 allocated data/index bytes; over 17 GB disk headroom at preflight. Users PK is unsigned BIGINT, compatible with the new FK. No registry tables/registration conflicts or active transactions/target queries before DDL.
- Existing port 8000 belongs to `C:\php74\php.exe` using this project's `server.php`. It was not restarted, replaced or duplicated. PHP is 7.4.33; CLI OPcache disabled.

Complete protected backup directory:

```text
C:\Users\Lenovo\.codex\backups\auth-local-activation-20261203-121828-e88f80d2
```

Key files:

- `aladham_oct.sql`: 70,816,170 bytes; SHA-256 `1b268562e277f24ad18255ddd9b2414ff7e05065a62c860d9d45bc36125f9fef`.
- `backup-verified.json`: restore identity and verification receipt.
- `environment.before`: exact original `.env`, including original app key.
- `configuration-cache.before.php`: exact original configuration cache.
- `sessions/`: copies of all 15 pre-existing session files.
- `school-before.json`, restored verification and post-activation receipts: private schema/data/object fingerprints.

The directory is outside the public/project tree with restricted Windows ACLs for the local owner and SYSTEM. Treat it as sensitive; do not upload its database/config/session contents publicly. The temporary client option file containing database credentials was removed.

Dump used single-transaction/quick mode with triggers, routines, events, hex binary handling and UTF-8. Restored into separate disposable database `aladham_auth_restore_a426b4d7c9be877e`. **All 175 table schemas, 347,497 original rows, full row fingerprints, triggers, routines and events match the source.** Operational source rechecked unchanged after dump/restore.

Verification-tool qualification: the first raw-PDO comparison returned string numerics rather than Laravel's integer numerics, creating false fingerprint differences although schemas/counts matched and SQL restore had no errors. Both sides were then read using identical Laravel MySQL connector settings; all fingerprints matched without changing any source/restored values. Migration did not proceed until that verification passed.

## Approved migration

Only this command was executed:

```powershell
C:\php74\php.exe artisan migrate --database=mysql --path=database/migrations/2026_12_03_000001_create_school_remember_device_registry.php
```

Result: successful, exactly one registration, batch 31.

- `school_remember_devices`: exact approved columns, selector unique index, expiry index, user/revocation composite index and cascading FK to `users.id`.
- `school_remember_spent_tokens`: exact approved columns, unique device/hash index, used-at index and cascading FK to the device table.
- Both tables InnoDB, correct nullable timestamps, PK/FK unsigned BIGINT types and exact nonunique/unique index definitions checked from MariaDB metadata.
- Both operational tables remain **empty** at final verification. No real Student/Teacher account was used to issue grants.
- No other migration was executed. No student, account, enrollment, grade, invoice, notification, restriction or audit record was changed.

## Configuration and effective runtime

Only `SCHOOL_AUTH_V2_ENABLED=true` was added to the local `.env`; all other environment values, app key and `.env.example` remain unchanged. Ran `C:\php74\php.exe artisan config:cache` successfully. No runtime service restart was necessary.

Fresh effective configuration comparison allows only the intended authentication configuration and session retention changes; all unrelated effective configuration is unchanged.

| Role | Server-enforced sliding inactivity | Remember Me |
| --- | --- | --- |
| Students / Teachers | 10,080 minutes / 7 days | Unchecked opt-in; fixed 30 days |
| Admins / Complaint Officers | 720 minutes / 12 hours | Never, including crafted requests |
| Other roles / guests | 120 minutes / 2 hours | Never |

Effective shared file retention is 10,080 minutes, not a 7-day privileged-role entitlement. Middleware separately enforces each role's limit. Base `SESSION_LIFETIME=120` remains intact for safe deactivation. Remembered sessions have an additional original-issue 30-day server cap, not a sliding renewal of that cap.

HTTP-runtime activation is demonstrated by the actual conditional login DOM/CSS, live POST behavior, configuration-cache verification and new middleware behavior in isolated real HTTP tests. No public diagnostic route/PHP file was added.

## Actual login-page browser verification

Opened the actual existing application with isolated headless Chrome guest profile:

- `http://127.0.0.1:8000/ar/adh-login`
- `http://127.0.0.1:8000/en/adh-login`

Fourteen live viewport checks: both languages at 280, 320, 360, 390, 430, 768 and 1366 px.

Verified one unchecked Remember Me checkbox, localized shared-device warning, safe canonical WhatsApp link `https://wa.me/963940501503`, RTL/LTR direction, original branding and no horizontal overflow/clipped controls. Feature CSS returned 200. No JavaScript exceptions, failed requests or HTTP errors in this run. Screenshots captured; Arabic 390 and English desktop screenshots also visually inspected.

For both languages, actual browser POSTs verified missing-credential feedback and deliberately stale login CSRF recovery: localized public login destination, email-only preservation, password blank, fresh form and unchecked opt-in. No real credentials were used and no credential submission was replayed. Browser network evidence confirms `/login1` POSTs.

Session cookie is encrypted/HttpOnly/SameSite=Lax. Secure=false is expected on this explicitly local HTTP endpoint; HTTPS/Secure-cookie hosting activation remains a separate requirement. The readable XSRF cookie is a CSRF mechanism, not a plaintext authentication credential. No cookie/token values were copied to reports.

Evidence directory:

```text
C:\Users\Lenovo\AppData\Local\Temp\aladham-auth-activation-e88f80d236df4e6abd42248b3fcab9e7
```

Includes `live-browser-verification.json`, `live-login-ar-390.png`, `live-login-en-1366.png`, other screenshots and test logs.

## Isolated functional and regression verification

| Run | Final result |
| --- | --- |
| Core authentication/Gradebook/visibility/Admin/Supervisor/navigation/timetable/config suites | 358 tests, 10,878 assertions, zero failures, 6 expected skips |
| Follow-up, complaint workflow and 403 regression suites | 105 tests, 1,577 assertions, all pass |
| Authentication on disposable MariaDB | 25 tests, 335 assertions, all pass; actual parallel recall/revocation included |
| Frontend | All 22 `.test.js` scripts pass |
| Syntax / encoding | Changed PHP lint passes; login and shared auth Blade compile/lint in isolated storage; UTF-8 without BOM; `git diff --check` passes |

The two SQLite groups total 463 tests / 12,455 assertions with six expected skips. The MariaDB authentication run overlaps their authentication cases and is not an additional set of unique test cases. The two new concurrency skips in SQLite are covered by real MariaDB tests; other existing platform-specific skipped checks are not claimed as executed.

The first post-activation MariaDB run exposed a test-harness environment assumption: its config-cache test inherited the now-enabled operational `.env` flag. The disposable runner now explicitly seeds its baseline `SCHOOL_AUTH_V2_ENABLED=false`; individual fixtures still enable the policy deliberately. The full 25-test rerun passed. This is the only test-code adjustment made during activation; application authentication logic was not altered.

Additional **actual HTTP** checks used a separate temporary loopback server on port 8017, disposable database/accounts and isolated storage/app key/cookies. No school credentials or school table writes:

- Successful Student, Teacher, Admin and Officer login and logout.
- Fresh-request authentication persistence and correct 7-day/12-hour response session-cookie expiry.
- Crafted Admin/Officer Remember Me denied; Student/Teacher remembered expiry exactly 30 days.
- Cookie-only recall, validator rotation, concurrent duplicate 409 without a replacement authentication cookie.
- Logout revokes only the current device; another remembered device still authenticates.
- Student foreign-ID URL returns 403 while the valid own session survives.
- Invalid credentials return localized JSON 422.

The isolated HTTP harness uses real application routes/controllers/middleware and stops at redirects rather than following full portal dashboards against its minimal schema. Its startup/request-binding and minimal-layout fixtures were corrected outside application code before the successful run. Temporary server was stopped; existing port 8000 was unaffected.

Automated tests additionally cover all role boundaries/renewal, GC, legacy transitions, fixed expiry including active sessions, security changes, account archival, rollback, replay, independent devices, storage failures and existing Student grade/publication/notification protections, Teacher zero-grade entry, Admin creation context and transfer/return-visit current membership.

## Final preservation and log review

- Original 175 school tables and 347,497 original rows match baseline after excluding only the single approved migration-registration row. All original table schemas and stored database objects match; only the migration table's expected one-step auto-increment advancement is exempted.
- Actual target now has the two additional empty authentication tables and the one approved migration row.
- Global grade visibility still ON, revision 6, database mode, no emergency denial. All individual restrictions, operations and events are unchanged.
- All 15 pre-existing session files remain present and byte-for-byte unchanged. Final count was 31, including expected new guest verification sessions. No session purge/restoration was performed.
- `.env.example`, app key and unrelated effective configuration remain unchanged. Local `.env` and generated configuration cache contain only the intended activation differences.
- Recent operational log review found no new School session/sign-in failure headers. It did show pre-existing recurring PHP 8 ArrayAccess compatibility/emergency-logger errors, present before migration/activation. XAMPP's separate PHP binary is 8.2.12 whereas the running Web application and all commands here use `C:\php74\php.exe`. The exact background emitter was not established; no unrelated process/logging fix was attempted. This is separate from the passing PHP 7.4 HTTP authentication checks.

## Exact safe rollback

Do not roll back/drop the populated authentication tables or restore an old complete school database over newer records.

1. In local `.env`, set `SCHOOL_AUTH_V2_ENABLED=false`. Preserve every other current environment value. Confirm the base `SESSION_LIFETIME=120` is unchanged.
2. Execute:

   ```powershell
   C:\php74\php.exe artisan config:cache
   ```

3. Verify effective `school_auth.enabled === false`, `session.lifetime == 120`, file driver and unchanged grade visibility/restrictions. Open both login pages: the new opt-in/support block is gated off, existing login remains. Confirm actual HTTP runtime, not only CLI.
4. Retain the two registry tables, records, current sessions and migration registration. New remembered cookies are ignored while the feature is OFF. Sessions beyond the restored 120-minute idle window may legitimately require fresh login. Do not retain cached 10,080-minute lifetime while disabling shorter-role enforcement.
5. If configuration recovery is necessary, protected `environment.before` and `configuration-cache.before.php` provide the exact pre-activation state. Review subsequent legitimate environment changes before restoring these files; do not overwrite unrelated newer changes. App key must remain unchanged.
6. Before later reactivation, explicitly review whether existing device grants should resume within their original deadline or be revoked through an approved security operation. Deactivation alone does not erase grants.

## Remaining acceptance / verdict

**Local activation and automated/HTTP verification PASS.** Ready for owner use on the existing local installation.

Actual personal-device Safari/Android browser restart, shared-tab UX and authenticated graphical end-to-end portal acceptance remain manual checks. No real Student/Teacher account was used for remembered-authentication testing. These are not claimed from the headless guest pages or disposable HTTP tests. Production/hosting readiness and the unrelated PHP 8 background-log issue remain separate work.
