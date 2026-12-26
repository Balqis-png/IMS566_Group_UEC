# UEC Integration Handover

**Project:** UEC — UiTM Event Calendar

**Prepared:** 26 December 2026

**Local integration branch:** `feature/member-3-events`

**Current accepted base:** `588b44ada6bf31b191055ffeb6d983fd57cb801a`

This handover records the integrated Laravel application and the verified local presentation state. The member sections identify integration areas and coordination responsibilities; they do not assign authorship or claim lecturer approval.

## 1. System overview

UEC is a Laravel web application with Blade views, Bootstrap-based responsive layouts, Vite-managed CSS and JavaScript, MySQL persistence, role-based management, public event discovery, participant registration, QR tickets and attendance, an interactive calendar, reporting with PDF exports, and an installable PWA.

### Verified local versions

| Component | Verified version or requirement |
|---|---|
| PHP CLI | 8.3.33; `composer.json` requires `^8.3` |
| Laravel | 13.46.0; project constraint `^13.17` |
| Composer | 2.10.3 |
| MySQL | 8.4.3 |
| Node.js | 26.13.1 |
| npm | 11.20.0 |
| Carbon | 3.17.0 |
| Socialite | 5.33.0 |
| Dompdf wrapper | 3.1.2 |
| PHPUnit | 12.5.48 |
| Laravel Boost | 2.11.2, development dependency |
| Vite | `^8.0.0` in `package.json` |

The PHP CLI runtime was verified. The PHP SAPI used by a separately running web server was not independently established here and may differ.

### Roles and access boundaries

Application authorization uses assigned role slugs in `roles` and `user_roles`, together with account activity and branch membership:

- `system_admin`: global oversight and administration. Admin is not a routine event approver or participant.
- `iprmsa_branch_staff`: active ordinary branch Staff, with one active non-lead branch membership; creates and manages eligible events for that branch and submits them for review.
- `iprmsa_ketua_staff`: active branch head with a lead membership; reviews submissions for that branch. The reviewer must be distinct from the submitter.
- `uitm_student` and `uitm_staff`: participant roles for eligible, active UiTM accounts.
- Public guests may discover and register for eligible Public events.

Discovery is server-filtered. Guests and management accounts receive Public events; verified, active UiTM participants with an authorized participant role and the matching UiTM email domain may also discover UiTM Only events. Branch Only events stay within authorized management flows and are not participant discovery, registration, or QR ticket events. Hidden UI controls do not replace backend authorization.

Event lifecycle and approval workflow are separate. A submitted event has a current `submitted` history action; a pending field value alone is not a submission. A valid branch-head approval publishes the event with its existing visibility. Rejection and revision requests are recorded in `event_approvals`; the submitter can revise and resubmit under the existing workflow.

## 2. Member integration handover

### Member 1 — Frontend and UI integration

The public interface is integrated with server-rendered data and named Laravel routes rather than prototype sample arrays or simulated roles. Shared layout, responsive navigation, account controls, login modal, theme behavior, public home, event discovery, event details, and the interactive calendar use the existing Blade, Bootstrap, CSS, and JavaScript stack.

Relevant files include:

- `resources/views/layouts/public.blade.php`, `resources/views/welcome.blade.php`, `resources/views/public/events/`, and `resources/views/calendar/index.blade.php`
- `resources/css/uec.css` and `resources/js/uec.js`
- `app/Http/Controllers/PublicEventController.php`, `app/Services/EventDiscoveryService.php`, and `app/Services/EventCalendarService.php`
- `public/manifest.webmanifest`, `public/service-worker.js`, `public/offline.html`, and `public/icons/`

The home page and event listing use database records and the centralized discovery policy. The calendar obtains bounded, authorized event ranges from Laravel and presents MYT event times. It supports calendar-template links, ICS export, and optional connected Google Calendar synchronization. The PWA caches an allowlist of static resources and a generic offline page; it does not intentionally cache authenticated event or account responses.

### Member 2 — Authentication, dashboards, and branch accounts

Authentication is integrated through `app/Http/Controllers/Auth/GoogleAuthController.php` and `StaffLoginController.php`. Google sign-in requires Google-reported email verification and an allowed `student.uitm.edu.my` or `staff.uitm.edu.my` domain. Role middleware checks assigned roles and active-account status. Branch routes add branch-scope checks. Student/Staff, branch Staff, Ketua, and admin dashboards use their respective authorized queries.

Branch event submission and review use separate accounts and branch membership. Ordinary Staff has a non-lead membership and can submit; a Ketua has a lead membership and can review the same branch’s valid current submission. The admin role is not used for routine approval.

The eight **fictional local development** accounts provisioned for presentation use are:

| Branch | Ordinary Staff | Ketua |
|---|---|---|
| Pulau Pinang | `dev.staff.png@uec.test` | `dev.ketua.png@uec.test` |
| Melaka | `dev.staff.mlk@uec.test` | `dev.ketua.mlk@uec.test` |
| Johor | `dev.staff2.jhr@uec.test` | `dev.ketua.jhr@uec.test` |
| Sabah | `dev.staff.sbh@uec.test` | `dev.ketua.sbh@uec.test` |

They are local fictional accounts, not official IPRMSA identities. Their initial passwords are held outside the repository in the access-restricted local credential file; do not copy that file into source control or this handover. The legacy Johor Staff/lead mapping mismatch remains unchanged; the new development pair is separate.

Review `database/seeders/BranchAccountsSeeder.php` before any future use against an existing database. It upserts users, replaces role rows, and upserts branch membership, so running it can overwrite existing account mappings. It also contains hardcoded initial password values. Do not run it blindly against the shared or presentation database. This is a seeder behavior warning, not a claim that Member 2 failed to implement accounts.

### Member 4 — Database architecture and ERD/data dictionary

The nine project migrations define the relational model. Core relationships are:

- Users have roles through `user_roles`; branch assignments are `branch_members` records with `position`, `is_lead`, and `joined_at`.
- `iprmsa_branches` belong to states; campuses and event categories are reference entities.
- Events belong to a branch, optional campus, category, and creator. They may reference an approver, have soft deletion, and have related images and approval-history rows.
- Registrations belong to events and may belong to a user. A registration has at most one ticket; attendance belongs to a ticket.
- Bookmarks and feedback relate participants to events. `calendar_event_syncs` relate users and events; `google_calendar_connections` hold a user’s external connection state.

Relevant schema and integrity details include:

- `events.visibility`: `public`, `uitm_only`, `branch_only`.
- `events.status`: `draft`, `published`, `ongoing`, `completed`, `cancelled`.
- `events.approval_status`: `pending`, `approved`, `rejected`, `revision_requested`.
- `event_approvals.action`: `submitted`, `approved`, `rejected`, `revision_requested`, with reviewer and optional remarks.
- `registrations.participant_type`: `uitm_student`, `uitm_staff`, `public`; registration status is `confirmed`, `waitlisted`, or `cancelled`.
- Tickets have `valid`, `used`, or `revoked` status. Attendance records `qr_scan` or `manual` check-in.
- Unique constraints protect user email and role slugs, user-role pairs, branch/user membership pairs, event slug, event/user and event/email registrations, ticket registration/code/QR payload, attendance ticket, and bookmark user/event pairs.
- Event indexes include branch/status/approval, datetime range, and visibility. Reporting uses database aggregates and the existing indexed event and registration relationships.

Event datetimes are stored as UTC. Datetime-local inputs and user-facing event labels use `Asia/Kuala_Lumpur` (MYT); calendar integrations also send the Malaysia timezone. The database owner should reflect these foreign keys, enum values, unique constraints, soft deletion, indexes, and one-to-many/many-to-many relationships in the final ERD and data dictionary. Avoid treating `user_type` as a substitute for assigned-role authorization.

Registration operations preserve the registration row when cancelled and can reactivate an eligible cancelled registration without creating a duplicate. Ticket revocation and attendance protections remain in force. The approved check-in window opens 60 minutes before event start and closes at event end, inclusive, and is enforced for QR and manual check-in.

### Member 5 — Dataset, testing, and export coordination

The locally verified presentation dataset has **nine non-deleted events**: seven earlier event IDs (1, 2, 3, 4, 5, 6, and 8) remain present, and two approved presentation events were added:

- Event 9: `[DEV] UiTM Career & Networking Expo 2027`, Pulau Pinang / Permatang Pauh, Career, Public.
- Event 10: `[DEV] Campus Cultural & Arts Festival 2027`, Melaka / Alor Gajah, Cultural, Public.

Both use the normal Staff submission and distinct same-branch Ketua approval workflow and have private poster files. The Johor E-Sports Championship and Sabah Green Campus Volunteer Programme are reserved for live presentation demonstration or backup and have not been created. Eight fictional development accounts are available as listed above. Existing participant, event, ticket, attendance, calendar, and approval data are to be retained.

Member 4/5 should coordinate the final MySQL export and any separate archive of private poster files. SQL exports do not contain the private files in `storage/app/private/event-posters/`. Source code in GitHub does not automatically include local MySQL data, private posters, or the external credential file. Treat the final SQL export as sensitive: it can contain personal records and connection data; restrict access and transfer it only through the group-approved protected channel. Do not commit it to the source repository. No final assignment database export or poster archive has been generated by this handover.

## 3. Setup and integration instructions

### Fresh local installation

1. Install the verified PHP 8.3-compatible Composer dependencies with `composer install` and the frontend lockfile dependencies with `npm ci`.
2. Copy `.env.example` to `.env` only if a local environment file does not already exist. Set a local `APP_ENV`, `APP_URL`, MySQL connection, session/cache/queue settings, and local filesystem configuration. Keep `APP_DEBUG=false` outside local development. Never share `.env`.
3. Run `php artisan key:generate` for this new local install. Do not replace an existing shared application key as part of database integration.
4. Create a separate empty local database and configure the connection. On an empty database only, apply migrations with `php artisan migrate`. Populate reference data using the reviewed state, branch, campus, role, permission, and category seeders in their dependency order. Review local development sample-data behavior first. Do not run `BranchAccountsSeeder` against an existing database.
5. Build assets with `npm run build`. For local development, use the team’s agreed Vite/Laravel dev workflow; a basic server can be started with `php artisan serve --host=127.0.0.1 --port=8000`.

Do not use `migrate:fresh`, `migrate:refresh`, `db:wipe`, or destructive reset commands on a database containing project data.

### Importing a final shared database

Obtain the approved final SQL export and private poster archive from Members 4/5. Restore the SQL into a new, empty integration database using the team’s agreed restore process, then configure `.env` for that database. Transfer private poster files separately while preserving their `event-posters/{event-id}/...` paths under Laravel’s local private storage root. Verify the restored migration state and media availability with the owners before allowing writes. Do not seed, reset, or overwrite the current `uec_latest` presentation database as an import shortcut.

### OAuth, calendar, and deployment configuration

Google sign-in and optional Google Calendar sync use the existing `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, and `GOOGLE_REDIRECT_URI` configuration. Configure the authorized callback URLs in the Google Cloud project to match the deployment host and existing Laravel routes. Keep tokens and credentials in protected environment configuration, not in source or handover documents. Google Calendar access is optional for core UEC browsing and registration; users must grant the configured scopes to connect/sync.

Use HTTPS in production, especially for OAuth callbacks, camera access, and PWA installation. The calendar page currently loads FullCalendar from its configured external CDN URL, so deployment requires that asset source to remain reachable or a separately approved asset-hosting change. Do not run `storage:link` as a substitute for private poster delivery.

## 4. Verification evidence and known limitations

Previously accepted verification recorded:

- Full PHPUnit suite: **231 tests, 1,465 assertions**. The automated suite uses isolated SQLite; it does not establish MySQL locking or multi-instance concurrency behavior.
- Focused Google Calendar regression tests: **14 tests, 96 assertions**, covering refresh/retry, invalid grants, reconnect/recovery, and duplicate synchronization protections with mocked responses.
- Earlier production Vite builds, formatting, syntax, route, and dependency checks passed. The targeted Carbon update is locked at 3.17.0; Composer platform checks passed and the accepted Composer audit reported no advisories. The optional Fontaine build warning was non-blocking.
- Owner-accepted manual checks include QR and attendance (46/46), calendar (43/43, with the later Google Calendar integration checks also accepted 8/8), and Phase 13 UI/reporting (24/24). These are owner-reported browser results, not a new browser run for this handover.
- Read-only MySQL presentation verification confirmed the two event rows, approval chains, private poster existence, seven prior event IDs, and eight development accounts. Account provisioning compared pre/post data fingerprints; no existing event or participant data was changed by that operation.

The 231-test full-suite result predates the later data-only account provisioning and presentation-event creation. Those operations received the targeted checks described above; the full suite was not rerun for them.

Known limitations and deferred work:

- Google Calendar HTTP calls, including refresh and event insert/update, occur while a database transaction holds connection/sync row locks. This can extend lock duration and affect reliability or scalability. Architecture refactoring is deferred; deterministic Google event IDs remain in use. MySQL concurrency and multi-instance behavior have not been independently established.
- Event 1’s legacy poster is missing and the UI uses its branded fallback. New event posters are stored privately and delivered through an authorized controller. Older legacy public-storage poster records remain a deployment consideration: do not restore the public storage symlink without reviewing their exposure. Private media protection applies to the implemented private event-image route; it does not make arbitrary legacy public files private.
- There is no separate poster-only replacement/review workflow. Event editing is restricted by existing material-edit and participant-activity protections. A controlled amendment and poster replacement workflow remains a future enhancement; do not bypass current approval rules.
- One pre-existing Johor Staff/lead mapping mismatch is preserved for Member 2 coordination. The new fictional presentation pair is separate and correctly mapped.
- Physical mobile-device and iOS PWA installation were not verified. Production PWA use requires HTTPS.
- Google behavior depends on the group-managed Google Cloud OAuth project, consent configuration, scopes, client credentials, and redirect URLs. Preserve the existing OAuth configuration and coordinate deployment access with its owner.

## 5. Final integration guidance

1. Keep one reviewed integrated source version. Review this feature branch and its local commits before any merge; preserve member authorship and history.
2. Before merging, fetch and compare the latest agreed target branch only after group approval. Review newer teammate work and resolve ownership of overlapping Member 1/2 files. The target branch is a group decision; do not assume `main` or overwrite teammate changes.
3. Coordinate the final schema/data export and poster archive with Members 4/5. Test any restore in an isolated target database first. Do not force-push, destructively replace a shared database, or commit local SQL, credentials, `.env`, or private poster data.
4. Review the approved local `composer.lock` and `tests/Feature/Phase9CalendarTest.php` changes together with the handover before the next local checkpoint. At handover preparation, those two tracked changes were present and not committed; assignment-guideline and design-reference folders are also local reference material and should remain outside source commits unless the group explicitly directs otherwise.
5. Confirm role/branch mappings and private media transfer with the responsible members before the lecturer presentation. Keep the eight development accounts clearly identified as fictional testing accounts and share their credentials only through the protected local credential file or another explicitly approved secure channel.

No remote Git operation, merge, or final database export is performed by this handover. Review this document before approving any local commit.
