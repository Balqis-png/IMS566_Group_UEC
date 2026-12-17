# UEC (UiTM Event Calendar) – Database Testing & phpMyAdmin Documentation

**Owner:** Member 5 (Seeders, Initial Data, Relationships, Data Integrity & Testing)
**Branch:** `feature/member-5-data`
**Depends on:** Member 4 schema (`database/migrations/` & `app/Models/`)

---

## 1. Database Overview

- **RDBMS / Engine / Charset:** MySQL (`InnoDB`, `utf8mb4` / `utf8mb4_unicode_ci`)
- **Development Database Name:** `uec` *(Note: Member 4's original specification mentions `uec_database`; active local `.env` / phpMyAdmin setup uses `uec`.)*
- **Isolated Testing Database Name:** `uec_test`
- **Total Tables:** **32 tables** (24 UEC domain tables + 8 Laravel system tables: `cache`, `cache_locks`, `failed_jobs`, `job_batches`, `jobs`, `migrations`, `password_reset_tokens`, `sessions`).

---

## 2. Table Structures, Primary Keys & Foreign Keys (24 UEC Tables)

| # | Module | Table | Primary Key | Key Foreign Keys & Unique Constraints |
|---|---|---|---|---|
| 1 | Auth & RBAC | `users` | `id` | `UNIQUE(email)`, `UNIQUE(uitm_id)` |
| 2 | Auth & RBAC | `roles` | `id` | `UNIQUE(name)`, `UNIQUE(slug)` |
| 3 | Auth & RBAC | `user_roles` | `id` | FK `user_id` -> `users.id` (CASCADE), `role_id` -> `roles.id` (CASCADE), `assigned_by` -> `users.id` (SET NULL); `UNIQUE(user_id, role_id)` |
| 4 | Auth & RBAC | `permissions` | `id` | `UNIQUE(name)`, `UNIQUE(slug)` |
| 5 | Auth & RBAC | `role_permissions` | `id` | FK `role_id` -> `roles.id` (CASCADE), `permission_id` -> `permissions.id` (CASCADE); `UNIQUE(role_id, permission_id)` |
| 6 | Branch | `states` | `id` | `UNIQUE(name)`, `UNIQUE(code)`; stores 13 exact `hex_color` values |
| 7 | Branch | `iprmsa_branches` | `id` | FK `state_id` -> `states.id` (RESTRICT, **UNIQUE** 1:1); `UNIQUE(code)` |
| 8 | Branch | `campuses` | `id` | FK `state_id` -> `states.id` (RESTRICT); `UNIQUE(code)` |
| 9 | Branch | `branch_members` | `id` | FK `branch_id` -> `iprmsa_branches.id` (CASCADE), `user_id` -> `users.id` (CASCADE); `UNIQUE(branch_id, user_id)` |
| 10 | Branch | `branch_email_addresses` | `id` | FK `branch_id` -> `iprmsa_branches.id` (CASCADE); `UNIQUE(email)` |
| 11 | Event | `event_categories` | `id` | `UNIQUE(name)`, `UNIQUE(slug)` |
| 12 | Event | `events` | `id` | FK `branch_id` -> `iprmsa_branches.id` (RESTRICT), `campus_id` -> `campuses.id` (SET NULL), `category_id` -> `event_categories.id` (RESTRICT), `created_by` -> `users.id` (RESTRICT), `approved_by` -> `users.id` (SET NULL); `UNIQUE(slug)`; soft deletes |
| 13 | Event | `event_images` | `id` | FK `event_id` -> `events.id` (CASCADE) |
| 14 | Event | `event_approvals` | `id` | FK `event_id` -> `events.id` (CASCADE), `reviewed_by` -> `users.id` (RESTRICT) |
| 15 | Registration | `registrations` | `id` | FK `event_id` -> `events.id` (CASCADE), `user_id` -> `users.id` (SET NULL, nullable); `UNIQUE(event_id, user_id)`, `UNIQUE(event_id, participant_email)` |
| 16 | Registration | `tickets` | `id` | FK `registration_id` -> `registrations.id` (CASCADE, **UNIQUE** 1:1); `UNIQUE(ticket_code)`, `UNIQUE(qr_payload)` |
| 17 | Registration | `attendance` | `id` | FK `ticket_id` -> `tickets.id` (CASCADE, **UNIQUE** 1:1), `checked_in_by` -> `users.id` (SET NULL) |
| 18 | Registration | `feedback` | `id` | FK `event_id` -> `events.id` (CASCADE), `registration_id` -> `registrations.id` (CASCADE, **UNIQUE** 1:1) |
| 19 | Integration | `google_calendar_connections` | `id` | FK `user_id` -> `users.id` (CASCADE, **UNIQUE** 1:1) |
| 20 | Integration | `calendar_event_syncs` | `id` | FK `user_id` -> `users.id` (CASCADE), `event_id` -> `events.id` (CASCADE); `UNIQUE(user_id, event_id)` |
| 21 | Integration | `notifications` | `id` | FK `user_id` -> `users.id` (CASCADE) |
| 22 | Integration | `announcements` | `id` | FK `branch_id` -> `iprmsa_branches.id` (CASCADE, nullable), `created_by` -> `users.id` (RESTRICT) |
| 23 | Integration | `bookmarks` | `id` | FK `user_id` -> `users.id` (CASCADE), `event_id` -> `events.id` (CASCADE); `UNIQUE(user_id, event_id)` |
| 24 | Integration | `audit_logs` | `id` | FK `user_id` -> `users.id` (SET NULL, nullable); `INDEX(auditable_type, auditable_id)` |

---

## 3. Seeded Records Summary

- **`states`**: 13 UiTM state records with exact brand hex colors (`PLS` `#FACC15`, `KDH` `#16834B`, `PNG` `#60BFF0`, `PRK` `#E5C9A0`, `SGR` `#EF3038`, `NSN` `#EA761B`, `MLK` `#2855D9`, `JHR` `#14264C`, `PHG` `#202124`, `TRG` `#F5F5F0`, `KTN` `#981B42`, `SBH` `#159FA8`, `SWK` `#B58A16`).
- **`iprmsa_branches` & `branch_email_addresses`**: 13 state branches (1:1 with `states`) and 13 primary `.test` placeholder emails.
- **`campuses`**: 29 UiTM campuses distributed across the 13 states.
- **`roles`**: `system_admin`, `iprmsa_ketua_staff`, `iprmsa_branch_staff`, `uitm_student`, `uitm_staff`.
- **`permissions` & `role_permissions`**: 32 module permissions mapped cleanly across the 5 roles.
- **`event_categories`**: 10 categories (`Academic`, `Career`, `Workshop`, `Seminar`, `Sports`, `Cultural`, `Competition`, `Community Service`, `Entertainment`, `Leadership`).
- **Development-only sample data (`local`/`development`/`testing` only):** Fictional `@uec.test` accounts, branch memberships, 3 events (`published`/`approved` + `draft`/`pending`), event images/approvals, UiTM student & public (`user_id = NULL`) registrations, tickets, attendance, feedback, dummy Google Calendar connection/sync, bookmark, notification, announcements, and audit log entry.

---

## 4. Viewing Records & Relationships in phpMyAdmin

1. Open `http://localhost/phpmyadmin` and select the `uec` database in the left sidebar.
2. Click any table (e.g., `states`, `iprmsa_branches`, `events`, `registrations`) to open the **Browse** tab and inspect seeded rows.
3. Click the **Structure** tab and select **Relation view** to confirm foreign key references and `ON DELETE` rules (`RESTRICT` / `CASCADE` / `SET NULL`).
4. Click **More -> Designer** to view the visual relationship diagram (load saved layout `UEC_ERD_Layout` if saved by Member 4).
5. Run quick read-only verification SQL in the **SQL** tab:
   ```sql
   SELECT s.code, s.name, s.hex_color, b.code AS branch_code
   FROM states s
   LEFT JOIN iprmsa_branches b ON b.state_id = s.id
   ORDER BY s.id;

   ```

---

## 5. Database Backup Instructions

### Method A: phpMyAdmin Export (GUI)
1. Select the `uec` database in phpMyAdmin.
2. Click the **Export** tab.
3. Choose **Quick – display only the minimal options** (or **Custom** to select specific tables / verify `Add DROP TABLE`).
4. Format: **SQL**.
5. Click **Export** and save the file as `uec_backup_YYYYMMDD.sql` outside the Git repo (do not commit database dumps containing real data).

### Method B: Command Line (`mysqldump`)
```bash
mysqldump -u root -p --default-character-set=utf8mb4 --routines --triggers uec > uec_backup_20261218.sql
```

*(Note: Never import a backup over the shared database without team approval.)*

---

## 6. Database Test Plan & Execution Log

**Last Verified:** 2026-12-18 (`--env=testing`, isolated MySQL DB `uec_test`)
**Total Result:** **25 passed, 0 failed (66 assertions)**

| Test Suite | Scenario / Integrity Check | Status |
|---|---|---|
| `DatabaseRelationshipTest` | Users↔Roles, Users↔BranchMembers, States↔Campuses, States↔Branches (1:1), Branches↔Events & state hex color, Events↔Categories, Events↔Approvals, Events↔Registrations, Registrations↔Tickets↔Attendance, Users↔GoogleCalendarConnections, Users↔Bookmarks | PASS (11 passed, 28 assertions, 3.75s) |
| `DatabaseIntegrityAndScenarioTest` | Idempotent seeding & 13 exact state colours | PASS |
| `DatabaseIntegrityAndScenarioTest` | Scenarios 1–4: Create branch, link state, assign staff, create event | PASS |
| `DatabaseIntegrityAndScenarioTest` | Scenarios 5–8: Student reg, public guest reg (`user_id = NULL`), ticket, attendance, capacity count check | PASS |
| `DatabaseIntegrityAndScenarioTest` | Scenario 9: Duplicate registration blocked (`user_id` & `participant_email`) | PASS |
| `DatabaseIntegrityAndScenarioTest` | Scenario 10: Invalid FK references blocked (`state_id`, `branch_id`) | PASS |
| `DatabaseIntegrityAndScenarioTest` | Unique email, 1:1 branch/state, ticket uniqueness, attendance duplication, `RESTRICT` deletes, `CASCADE` deletes | PASS (14 passed, 38 assertions, 3.44s) |

---

## 7. Schema Observations Communicated to Member 4 / Team

1. **Campus-to-Branch State Matching:** No DB constraint ensures `events.campus_id` belongs to the same `state_id` as `events.branch_id` — enforce in Member 3 backend validation.
2. **Capacity Concurrency:** `events.capacity` is stored, but overbooking prevention requires DB transaction + `lockForUpdate()` in registration controller/service.
3. **Feedback / Date Range Constraints:** Add application validation for `feedback.rating` (1–5), `feedback.event_id === registration.event_id`, and `end_datetime > start_datetime`.
4. **Role Slug Alignment:** Confirm `system_admin`, `iprmsa_ketua_staff`, `iprmsa_branch_staff`, `uitm_student`, and `uitm_staff` with Member 2 before RBAC policies are finalized.
5. **Email Normalization:** Member 3 should `trim()` and lowercase `participant_email` before saving to strengthen `UNIQUE(event_id, participant_email)`.
6. **Pivot Timestamps:** Verify `role_permissions` timestamps in Member 4's migration (seeded via `insertOrIgnore` for compatibility).
7. **Missing `HasFactory` Trait on New Models:** Only `User` currently includes `HasFactory`, so factories and tests invoke `ModelFactory::new()` directly instead of `Model::factory()` to avoid editing Member 4's models. Consider adding `HasFactory` to the remaining models if other team members want to use `Model::factory()`.