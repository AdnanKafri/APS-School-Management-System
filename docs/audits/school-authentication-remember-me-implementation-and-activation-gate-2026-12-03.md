# School authentication: implementation and activation gate

Date: 2026-12-03. Laravel 7.30.6 / PHP 7.4.33 / local XAMPP MariaDB 10.4.

## Decision and operational status

Implemented the approved hashed per-device Remember Me registry and the previously approved login/session improvements. **Code and isolated verification are complete; operational activation is NOT approved or performed.**

- `school_auth.enabled` defaults to false. The future opt-in environment key is `SCHOOL_AUTH_V2_ENABLED`.
- Neither `.env` nor `.env.example` was changed. The operational configuration cache was not cleared/rebuilt; no command or test intentionally touched operational session storage. See the live-session preservation qualification below.
- Effective school runtime remains feature OFF, existing file sessions, original 120-minute lifetime. The following durations are staged behavior, not a claim that school users already receive longer sessions.
- No operational migration, school authentication test, remembered login with a real account, production change, commit or deployment was performed.
- The operational target was verified using the effective Laravel connection: loopback `127.0.0.1:3306 / aladham_oct`. The owner started XAMPP; no service was started/restarted/repaired by this implementation.

## Staged session contract

| Role | Sliding inactivity limit | Remember Me |
| --- | --- | --- |
| Student, type 0 | 10,080 minutes / 7 days | Explicit opt-in; fixed 30 days |
| Teacher, type 1 | 10,080 minutes / 7 days | Explicit opt-in; fixed 30 days |
| Admin, type 2 | 720 minutes / 12 hours | Never |
| Complaint Officer, type 8 | 720 minutes / 12 hours | Never |
| Other roles and guests | 120 minutes / 2 hours | Never |

Legitimate requests renew ordinary inactivity. There is no background keepalive. Ordinary sessions have no new absolute cap; remembered sessions additionally stop at the original 30-day deadline, even when active. A fresh credential-validated remembered login creates a new grant.

The existing Web guard and file driver remain. The file handler is constructed with the 7-day retention ceiling before loading sessions or running Laravel's existing session-GC lottery. Middleware separately enforces each role's shorter inactivity bound before protected actions; response session-cookie expiry matches that role and cannot exceed a remembered device's deadline. Existing `expire_on_close=false`, path/domain/SameSite settings are retained. The new remember cookie is HttpOnly, encrypted by existing EncryptCookies, and inherits the reviewed session Secure/path/domain/SameSite settings. HTTPS and an effective Secure cookie are prerequisites for hosting activation.

Unmarked legacy file sessions are accepted only within their former 120-minute window using trusted file modification time. Increasing file retention must not resurrect older sessions. Eligible surviving sessions receive the new metadata. Existing native Laravel recall cookies are ignored and cleared, not converted into unverifiable 30-day grants.

Only the existing file driver is reviewed for activation. Array storage is allowed for isolated tests only. Unsupported production session drivers fail safely rather than silently dropping the policy.

## Additive schema, not yet applied operationally

Migration: `database/migrations/2026_12_03_000001_create_school_remember_device_registry.php`.

### school_remember_devices

| Column | Definition |
| --- | --- |
| id | unsigned BIGINT primary key, auto-increment |
| user_id | unsigned BIGINT, FK users.id, ON DELETE CASCADE |
| selector | CHAR(32), unique |
| token_hash | CHAR(64), SHA-256 validator digest |
| security_hash | CHAR(64), HMAC-SHA-256 account-security fingerprint |
| role | VARCHAR(8) |
| issued_at, expires_at | nonnullable DATETIME, UTC |
| last_used_at, revoked_at | nullable DATETIME, UTC |

Additional nonunique indexes: `expires_at`; `(user_id, revoked_at)`.

### school_remember_spent_tokens

| Column | Definition |
| --- | --- |
| id | unsigned BIGINT primary key, auto-increment |
| device_id | unsigned BIGINT, FK school_remember_devices.id, ON DELETE CASCADE |
| token_hash | CHAR(64), consumed validator digest |
| used_at | nonnullable DATETIME, UTC, indexed |

Unique index `(device_id, token_hash)` is named `school_remember_spent_unique`. FK-supporting indexes are also created by the database as required. Existing Users PK compatibility and InnoDB/FK support must be verified before an eventual operational migration. The cascades affect authentication grants only, not students or academic/financial history.

The migration rejects pre-existing/partial registry tables for operator review. It does not backfill users, change passwords, or convert old tokens. Its down method refuses populated registry tables; deactivation is a feature-flag rollback, not destructive migration rollback.

## Remember Me security design

1. Eligible Student/Teacher explicitly opts in on credential-validated login. A cryptographically random 128-bit selector and 256-bit validator are generated. The selector alone cannot authenticate. Only the validator's SHA-256 digest is stored; no plaintext credential or validator is logged or persisted in the registry.
2. UTC `expires_at` is exactly `issued_at + 30 * 86400`. The server verifies this invariant, role, current account eligibility, account fingerprint, revocation and deadline on recall and on each remembered session request. Neither rotation nor ordinary activity extends it.
3. Recall locks User then Device in a transaction, marks the old digest spent and rotates to an independent random validator. Consumed validators cannot authenticate again.
4. An already-spent validator within 10 seconds gets a safe 409/retry response without authentication, a replacement token, session save or session cookie. This lets a concurrent winning response deliver its cookies without accepting replay. Later replay revokes only that device. Random invalid validators do not revoke someone else's grant.
5. Explicit logout and account switching revoke only this browser's grant and invalidate its session. Native account-wide remember-token rotation is not used as a substitute for per-device revocation.
6. User password/email/type/role/account-link/native-token/security changes revoke grants through model hooks. Teacher activation and Student lifecycle changes revoke their linked grants. Current eligibility and an app-key HMAC of normalized account security fields are also checked during requests. A Teacher needs no current-year assignment simply to authenticate.
7. Issue rechecks the credential-validated account under lock. MariaDB tests cover concurrent recall and revocation versus in-flight recall. Transactions protect issue/rotation; delivery failures suppress credentials and best-effort revoke an undelivered grant. Recovery never falls back to native unbounded Remember Me.

The existing Student logout FCM cleanup remains unchanged. Independent authentication grants are not a redesign of per-device push delivery. Password display fields and legacy mobile API authentication are outside this scope and unchanged.

## Login and ownership behavior

- Existing Web URLs remain: localized `/ar/adh-login`, `/en/adh-login`, `POST /login1` and existing standard login/logout endpoints. There are no new account-management or device-management routes.
- New login validation uses localized generic incorrect/ineligible-account feedback; it does not announce whether an account exists. Existing framework credential validation and login throttling are used. Standard-login JSON success retains its existing 204 contract.
- Errors flash only a bounded safe email string, never passwords. A stale login CSRF token returns to the correct localized login page with fresh form/session state and a clear message; JSON remains 419. No submitted credentials are replayed automatically.
- Remember Me is unchecked initially; server-side eligibility defeats crafted privileged-role requests. A shared-device warning accompanies the checkbox.
- The existing branded login form receives a small bilingual support block linking only to `https://wa.me/963940501503`, with no credential/session query data, `noopener noreferrer` and no referrer.
- Duplicate submit prevention is local to the form and resets on `pageshow`; no keepalive or automatic authentication retry is introduced.
- When the new policy is enabled, an eligible Student requesting another student's URL receives 403 without losing their own session or disclosing whether the target exists. Archived/ineligible accounts still lose access.
- Complaint Officer/Admin separation, current permissions, grade visibility and sanitized intended destinations remain in force.

## Files changed

New application/config/schema/assets:

- `app/Http/Controllers/SchoolLoginController.php`
- `app/Http/Middleware/ApplySchoolSessionPolicy.php`
- `app/Http/Middleware/SchoolStartSession.php`
- `app/Services/SchoolRememberDevices.php`
- `app/Services/SchoolSessionPolicy.php`
- `config/school_auth.php`
- `database/migrations/2026_12_03_000001_create_school_remember_device_registry.php`
- `public/assets/website/css/school-login-policy.css`

Existing application/views/localization:

- `app/Exceptions/Handler.php`
- `app/Http/Controllers/Auth/LoginController.php`
- `app/Http/Controllers/ComplaintOfficerLoginController.php`
- `app/Http/Controllers/websitecontroller.php`
- `app/Http/Kernel.php`
- `app/Http/Middleware/rolestudent.php`
- `app/Providers/AppServiceProvider.php`
- `app/Student.php`
- `app/Teacher.php`
- `app/User.php`
- `resources/lang/ar/auth.php`
- `resources/lang/en/auth.php`
- `resources/views/website/login.blade.php`

Test/report files:

- `tests/Concerns/SchoolAuthenticationCompatibilityChecks.php`
- `tests/Feature/SchoolAuthenticationPolicyTest.php`
- `tests/Feature/GradebookSafetyTest.php` (reuses established workflows with new policy enabled)
- `tests/Feature/ConfigurationBootstrapTest.php` (restores all three process-environment cache-path sources for reliable isolation)
- `tests/Frontend/school-login-policy.test.js`
- `tests/Integration/school-authentication-mariadb.php`
- `tests/Integration/school-remember-worker.php`
- This report.

No package dependency, route file, operational environment file, existing migration, grade calculation or mobile API contract changed.

## Verification evidence

All mutation tests used disposable databases/accounts and isolated session/cache/view storage. MariaDB runner creates only a random `aladham_auth_test_<16 hex>` database after loopback/identity checks. Parallel workers receive fixture tokens only through stdin, not command lines or logs. Operational config cache was bypassed with a separate missing fixture cache path, never cleared.

| Verification | Result |
| --- | --- |
| Combined relevant isolated PHP regressions | 387 tests, 10,483 assertions, zero failures, 6 expected skips |
| Focused SQLite authentication + activated compatibility + config bootstrap | 31 tests, 572 assertions, zero failures, 2 MariaDB-only concurrency skips |
| New authentication suite, disposable MariaDB | 25 tests, 335 assertions, all pass, including both actual parallel tests |
| Existing Admin individual-restriction MariaDB suite | 25 tests, 661 assertions, pass |
| Existing global-visibility MariaDB suite | 14 tests, 154 assertions, pass |
| Existing individual-visibility foundation MariaDB suite | 14 tests, 178 assertions, pass |
| Existing Supervisor authorization MariaDB suite | 9 tests, 1,716 assertions, pass |
| Frontend checks | All 22 existing/new `.test.js` scripts pass |
| PHP and Blade | Changed PHP files lint; login and its auth layout compile/lint in isolated view storage |
| Fixture headless Chrome | Real ar/en login Blade/layout/CSS at 280, 320, 360, 390, 430, 768 and 1366 px; no horizontal overflow in 14 renders |

The focused and combined counts overlap and must not be added as unique tests. SQLite skips do not claim MariaDB locking coverage; the dedicated MariaDB run supplies it. Existing optional/platform-specific skipped tests remain explicitly skipped.

Covered: role boundaries/renewal, session GC and unmarked legacy files, opt-in and crafted privileged requests, browser-cookie persistence semantics, fixed hard expiry, hash-only storage, independent devices, rotation/replay, logout/account switching, password/email/role/lifecycle invalidation, transaction rollback, missing registry/storage errors, CSRF/locale recovery, malformed credentials, throttling, native recaller rejection, delivery failure, cached/uncached configuration, Student URL isolation. Activated compatibility reuses Student global/individual publication and direct-result checks, notification ownership, Teacher zero-grade entry/idempotent retry/original IDs, Admin assessment academic context, transfer/return-visit current lessons/rosters/timetable.

One existing MariaDB harness initially refused to proceed because its temporary identity marker had disappeared. It was safely rerun in a separate guarded fixture root and passed. No operational target was used to work around that guard.

Read-only before/after fingerprints verify **175 school tables and 347,497 rows**, schemas, triggers, routines/events, `.env`, `.env.example` and operational config-cache content are unchanged. Registry tables remain absent from the school database. This includes actual current global/individual grade settings and audits; no historical state was restored.

Session preservation qualification: the first complete preservation check at 11:28 passed, including all 11 original session files. The final strict snapshot check subsequently failed on live session-file drift, not configuration or database differences. All original files dated November 28-29; later live files have December 3 timestamps and previous paths `/site.webmanifest` or `/ar/adh-login`, without the new policy metadata. Additional live writes were observed while only read-only diagnostics ran, and the existing Artisan HTTP server was running. This is consistent with concurrent ordinary browser traffic and the original 120-minute session GC, but request origin cannot be proved from session metadata alone. Tests use isolated sessions; no restoration/deletion or service change was attempted. **Final byte-for-byte operational session preservation cannot be claimed while this live activity continues.**

Evidence retained locally at `C:\Users\Lenovo\AppData\Local\Temp\aladham-auth-preparation-0c6ffce0f8f04fee84f16789b7bf1bb9`. Includes test logs, responsive measurements/screenshots and private preservation fingerprints. Do not publish private fingerprints or fixture storage as public diagnostics.

## Dependencies and remaining limits

- Browser evidence is isolated headless fixture rendering plus HTTP-kernel cookie/authorization tests, **not authenticated graphical acceptance on the operational site**. Real browser restart, iOS Safari/Android Chrome cookie persistence, shared tabs, full WhatsApp handoff and approved-account acceptance remain manual checks after activation approval.
- Deploy complete code with the gate OFF, migrate both registry tables, verify, then enable. If enabled before migration, a remembered login/recall or grant revocation fails safely with generic technical failure; no native remember fallback is allowed. Some nonremembered requests may still operate. This is not a supported activation order or a promise of availability with missing storage.
- Out-of-band SQL/bulk query-builder writes bypass model events. Request eligibility/fingerprint checks reject a currently changed account, but permanent revocation across a manual disable/re-enable requires approved lifecycle/model operations or explicit grant revocation. No trigger-based revocation is claimed.
- Lost rotation responses can require fresh login. The short race response intentionally does not authenticate a used validator. Revocation failure during a database outage is best-effort; do not claim network failure and DB commit are atomic.
- Spent digests are retained for replay detection. No destructive scheduled purge was added. Future bounded cleanup of expired authentication grants needs separate review.
- The longer session policy increases shared-device risk. Remember Me remains opt-in; warn users, preserve explicit logout and never enable privileged-role remember. Retain the original app key securely; rotating it invalidates encrypted cookies/fingerprints.
- Current hosting PHP/Laravel runtime, HTTPS/Secure cookie settings, proxy/session domain consistency, writable private file-session directory and MariaDB FK compatibility require separate hosting preflight. This report does not authorize or certify deployment.

## Future local activation sequence: NOT executed

Separate owner approval is mandatory before any of the following operational steps.

1. Verify effective target is the separately approved local loopback database, not hosting. Record actual authentication/grade settings. Choose a quiet window. Create a new complete database backup, restore it into a separate verification database and compare schema/data; preserve current sessions, app key, environment and configuration-cache backup securely.
2. Keep `SCHOOL_AUTH_V2_ENABLED` absent/false. Inspect Users PK unsigned BIGINT, InnoDB/FKs, active transactions and existing migration/registry state. Stop on existing/partial tables or inconsistent registration; do not force/drop/reconcile.
3. Execute only the additive migration, never blanket migrate:

   ```powershell
   C:\php74\php.exe artisan migrate --database=mysql --path=database/migrations/2026_12_03_000001_create_school_remember_device_registry.php
   ```

4. Verify both exact table definitions, unique/nonunique indexes, FKs and exactly one migration registration. Compare all original school data and schema except the approved additions/registration. Registry initially empty; no user backfill.
5. With separate configuration/activation approval, set `SCHOOL_AUTH_V2_ENABLED=true` locally and rebuild Laravel configuration using the approved operator workflow. Existing base `SESSION_LIFETIME=120` may stay; enabled boot sets retention to 10,080. Confirm actual HTTP runtime enabled, correct file handler/retention, per-role shorter cookies/server limits and no unrelated setting changes. No service restart without separate need/approval.
6. On authorized test accounts, verify ar/en login, initial unchecked opt-in, invalid/stale-form recovery, Students/Teachers ordinary sessions, fixed remembered deadline, two browsers/devices, current-device logout, account security changes, privileged-role crafted remember rejection and cross-student 403 without logout. Inspect cookies without publishing values. Confirm Teacher/Admin functionality, grades/privacy, notifications, transfers and Officer separation.
7. Verify personal mobile browser close/reopen, shared tabs, explicit logout, back navigation, support link and actual iOS/Android behavior. Only then conclude operational acceptance. Do not toggle real grade settings or change real users as an incidental test.

### Safe deactivation / rollback

1. Set the gate false through the approved operator workflow and rebuild configuration from the original base `SESSION_LIFETIME=120`; verify actual HTTP runtime OFF and 120-minute retention. **Do not merely toggle an already-cached boolean while leaving a cached 10,080 lifetime and disabling shorter-role enforcement.**
2. New remembered cookies are ignored when disabled. Retain both registry tables and authentication history; do not run migration down on populated tables. Existing sessions remain subject to the original policy and may require fresh login after its shorter timeout.
3. If code rollback is required, restore compatible complete pre-feature code/config as a unit after disabling. Do not restore an old users/school DB snapshot over newer school records to roll back this additive feature.
4. Before re-enabling after a rollback, explicitly review/revoke grants as separately authorized if they must not resume within their original deadline. Do not assume disabling deletes stored grants.

## Verdict

**Implementation and disposable verification complete. Ready for owner review and a separately approved local migration/activation gate. NOT operationally activated.**

No production changes, operational migration, configuration-cache changes, school-record mutations, deliberate operational-session writes, commit, push or deployment were performed. Concurrent live-session drift is explicitly qualified above.
