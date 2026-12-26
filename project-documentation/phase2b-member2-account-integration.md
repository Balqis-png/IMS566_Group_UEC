# Member 2 IPRMSA account integration

## Existing seeder approach

`database/seeders/BranchAccountsSeeder.php` defines one branch staff account for each of the 13 branch IDs and one Ketua account resolved by the `IPRMSA-SGR` branch code. It assigns `iprmsa_branch_staff` or `iprmsa_ketua_staff` through `user_roles` and writes branch, position, and `is_lead` values to `branch_members`.

The seeder currently includes hard-coded initial credentials and falls back to a numeric branch ID if the Selangor branch code is missing. It also replaces a user's existing role assignments and updates branch membership by `user_id`. Those behaviors need review before using it for provisioning existing or production accounts. This document does not reproduce credential values. The seeder was not run and no user records were changed for Phase 2B.

## Integration requirements

- Provision distinct IPRMSA accounts for each of the 13 verified branches.
- Verify the official Ketua account and branch mapping for every branch before assigning `iprmsa_ketua_staff` and `is_lead = 1`.
- Provide one or more verified staff accounts per branch with `iprmsa_branch_staff` and `is_lead = 0`.
- Resolve branch IDs from verified branch records or stable branch codes; fail clearly when a mapping is missing. Do not use a fallback branch assignment.
- Use only official email addresses supplied and verified by the project owner. Do not infer or invent addresses.
- Provision initial credentials through a secure per-account process, such as individually generated temporary credentials delivered through an approved channel and changed at first login. Keep production passwords out of source code and seed files.
- Preserve unrelated role assignments and existing branch memberships unless an approved account change explicitly replaces them.
- Verify account activity, role assignment, branch membership, and lead status before enabling access. A role alone must not grant cross-branch access.

## Current workflow impact

Event submissions must come from an active `iprmsa_branch_staff` role with membership in the event's branch. The branch head can review only the latest submission from a staff account in that same branch. Existing historical submission rows are not rewritten to satisfy this rule. In `DevelopmentSampleDataSeeder.php`, the pending sample event's submitted history is attributed to its Ketua account, so it will not authorize review under the staff-submission rule; use a fresh staff submission in future workflow testing.
