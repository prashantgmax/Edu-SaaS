# RBAC — Roles, Permissions, Scope and Audit

Phase 4. Custom implementation on the SRS tables `roles`, `permissions`, `role_permissions` plus `users.role_id` (decision T-01). Source of truth for the catalog: `config/rbac.php`.

## 1. Roles (SRS §3 — exactly five)

| Role | Slug | Signs in at | What it covers |
|---|---|---|---|
| Super Admin | `super_admin` | `/admin/login` (+ MFA) | Complete software, users, settings, membership and election control |
| Election Officer | `election_officer` | `/admin/login` (+ MFA) | Configuration and operation of **assigned elections only** |
| Verification Officer | `verification_officer` | `/admin/login` (+ MFA) | Member and nomination document verification — **assigned tasks only** |
| Member | `member` | `/login` | Own profile, membership, eligible elections and voting (ownership, not permissions) |
| Candidate | `candidate` | `/login` (it is a member) | Nomination and candidate information — derived from Member (C-07) |

There is **no** National / State / District / Block admin level. Super Admin manages the software centrally. Admin and member accounts are separate (C-22).

## 2. How a request is authorized

1. **Area** — `account:admin` middleware: signed in on the `admin` guard, account active, role is an admin role. Re-checked on every request; a deactivated or demoted account is signed out on its next request.
2. **Permission** — `Gate::before` resolves any catalog slug (e.g. `admins.manage`) from the user's role. Only **active administrators** hold permissions; member/candidate roles never do, even if a grant were stored. Unknown abilities are never granted. There is **no blanket Super Admin bypass** — Super Admin passes because the role holds every permission.
3. **Scope** — policies (`ElectionPolicy`, `MemberPolicy`, `NominationPolicy`) require the permission **and** the assignment:
   - Super Admin → every record.
   - Election Officer → elections with an active `admin_assignments` row (`assignment_type = election_officer`), and nominations of those elections.
   - Verification Officer → the membership applications / nominations assigned to them (`member_verification`, `nomination_review`).
   - Member → own records only (ownership check, no permission).

Policies are guard-independent, so the same decision applies to web routes and to any future API route (tested with a Sanctum-authenticated probe). Administrator accounts cannot obtain API tokens (Phase 3).

## 3. Role × permission matrix

These are the **proposed default grants** (`config/rbac.php` → `default_grants`). Super Admin can change the officer grants on *Roles & permissions*. ✓ = granted by default, · = not granted.

| Group | Permission | Meaning | SA | EO | VO |
|---|---|---|:-:|:-:|:-:|
| members | `members.view` | View members | ✓ | · | ✓ |
| members | `members.search` | Search members | ✓ | · | ✓ |
| members | `members.verify` | Verify applications and documents | ✓ | · | ✓ |
| members | `members.approve` | Approve membership | ✓ | · | ✓ |
| members | `members.reject` | Reject membership | ✓ | · | ✓ |
| members | `members.suspend` | Suspend members | ✓ | · | · |
| members | `members.reactivate` | Reactivate members | ✓ | · | · |
| members | `members.edit` | Correct member profiles | ✓ | · | · |
| members | `members.import` | Import members (Excel) | ✓ | · | · |
| members | `members.export` | Export members | ✓ | · | · |
| cards | `cards.generate` | Generate ID cards | ✓ | · | · |
| cards | `cards.revoke` | Revoke ID cards | ✓ | · | · |
| plans | `plans.manage` | Manage membership plans and fees | ✓ | · | · |
| payments | `payments.view` | View payments | ✓ | · | · |
| payments | `payments.reconcile` | Reconcile payments | ✓ | · | · |
| payments | `payments.refund_record` | Record refunds | ✓ | · | · |
| locations | `locations.manage` | Manage the Location Master | ✓ | · | · |
| masters | `masters.manage` | Manage dropdown masters | ✓ | · | · |
| elections | `elections.view` | View elections | ✓ | ✓ | · |
| elections | `elections.create` | Create elections | ✓ | · | · |
| elections | `elections.update` | Configure elections | ✓ | ✓ | · |
| elections | `elections.publish` | Publish elections | ✓ | · | · |
| elections | `elections.assign_officers` | Assign election officers | ✓ | · | · |
| positions | `positions.manage` | Manage positions and seats | ✓ | ✓ | · |
| election_rules | `election_rules.manage` | Manage election rules | ✓ | ✓ | · |
| nominations | `nominations.view` | View nominations | ✓ | ✓ | ✓ |
| nominations | `nominations.review` | Review nominations | ✓ | ✓ | ✓ |
| nominations | `nominations.approve` | Approve nominations | ✓ | ✓ | · |
| nominations | `nominations.reject` | Reject nominations | ✓ | ✓ | · |
| candidates | `candidates.publish` | Publish the candidate list | ✓ | ✓ | · |
| voters | `voters.generate` | Generate voter lists | ✓ | ✓ | · |
| voters | `voters.approve` | Approve voter lists | ✓ | ✓ | · |
| voters | `voters.publish` | Publish voter lists | ✓ | ✓ | · |
| voters | `voters.freeze` | Freeze voter lists | ✓ | ✓ | · |
| voters | `voters.amend` | Amend frozen voter lists | ✓ | · | · |
| voters | `voters.export` | Export voter lists | ✓ | ✓ | · |
| voting | `voting.monitor` | Monitor voting | ✓ | ✓ | · |
| results | `results.count` | Run the vote count | ✓ | ✓ | · |
| results | `results.verify` | Verify results | ✓ | ✓ | · |
| results | `results.approve` | Approve results | ✓ | · | · |
| results | `results.publish` | Publish results | ✓ | · | · |
| results | `results.resolve_tie` | Resolve ties | ✓ | · | · |
| approvals | `approvals.check` | Approve maker-checker requests | ✓ | ✓ | · |
| notifications | `notifications.templates` | Manage notification templates | ✓ | · | · |
| notifications | `notifications.channels` | Manage notification channels | ✓ | · | · |
| notifications | `notifications.send` | Send notifications | ✓ | · | · |
| website | `website.manage` | Manage website content | ✓ | · | · |
| support | `support.view` | View support tickets | ✓ | · | · |
| support | `support.reply` | Reply to support tickets | ✓ | · | · |
| reports | `reports.view` | View reports | ✓ | ✓ | · |
| reports | `reports.export` | Export reports | ✓ | · | · |
| audit | `audit.view` | View audit logs | ✓ | · | · |
| settings | `settings.manage` | Manage settings | ✓ | · | · |
| admins | `admins.manage` | Manage administrator accounts | ✓ | · | · |
| roles | `roles.manage` | Manage roles and permissions | ✓ | · | · |

55 permissions in 23 groups — exactly the roadmap Phase 4 list (`Unit/Rbac/PermissionCatalogTest`). Member and Candidate hold none.

**Why these defaults** (all PROPOSED, awaiting owner confirmation):
- Nominations follow C-06: review for both officer roles (assignment-scoped), approve / reject for the Election Officer of that election.
- Membership approval follows C-21: the assigned Verification Officer may approve / reject; Super Admin can remove that grant and require a second approval (maker-checker, Phase 12).
- Officers never get account, role, settings, audit-view, election creation / publishing or officer-assignment permissions by default; result approval / publication / tie resolution and frozen-list amendment stay with Super Admin until BD-27 (maker-checker scope) is decided.

**How defaults are applied (never re-applied):**
- On a fresh database the seeder grants defaults when it *creates* a role. Re-seeding never re-adds a grant an administrator removed. Only Super Admin is topped up to every permission (new catalog entries).
- Existing installations seeded in Phase 2 (officer roles empty) get the defaults once through migration `2026_11_29_220100_apply_proposed_default_role_grants`, and only for roles that still have **no** permissions. Its `down()` is a deliberate no-op.

## 4. Escalation and lock-out guards

| Rule | Where |
|---|---|
| Super Admin's grants cannot be edited (always every permission) | `RoleService::isEditable` |
| Member / Candidate roles cannot be given permissions | `RoleService::isEditable`, `Gate::before` (admins only) |
| Nobody can edit the role they hold | `RoleService::updatePermissions` |
| Nobody can **grant** a permission they do not hold themselves (removing is allowed) | `RoleService::updatePermissions` |
| Only catalog slugs are accepted | `RolePermissionsRequest`, `RoleService` |
| Only admin roles can be given on the administrator screens | `AdminUserRequest`, `AdminUserService::adminRole` |
| Nobody can change their own role or deactivate themselves | `AdminUserService` |
| At least one **active** Super Admin always remains (row-locked count) | `AdminUserService::assertAnotherActiveSuperAdmin` |
| Deactivation ends every session, remember-me cookie and API token at once | `SessionInvalidator`, `account:admin` |
| Officers can be assigned only if active and holding the matching role; no duplicates | `AssignmentService` |
| An assignment can only be revoked through its own election | `ElectionOfficerController::destroy` |

## 5. Administration screens (Phase 4)

| Screen | Route | Permission |
|---|---|---|
| Administrators (list, add, edit role, deactivate, reactivate, reset sign-in verification) | `/admin/users` | `admins.manage` |
| Roles & permissions | `/admin/roles` | `roles.manage` |
| Elections (scoped list, detail, assign / revoke Election Officers) | `/admin/elections` | `elections.view` + scope; assigning needs `elections.assign_officers` |
| Election create / edit / publish request — Phase 13 | `/admin/elections/create`, `/{id}/edit`, `/{id}/publish` | `elections.create` / `elections.update` + scope / `elections.publish` + scope (second person: Approvals) |
| Posts and seats / election rules | `/admin/elections/{id}` | `positions.manage` / `election_rules.manage`, each + scope |
| Nomination fees (Draft only) — Phase 14 | `/admin/elections/{id}` | `elections.update` + scope |
| Nominations (queue, page) — Phase 15 | `/admin/nominations` | `nominations.view` + scope; documents, start, check: `nominations.review`; decide: `nominations.approve` / `nominations.reject`; never one's own; assigning officers: Super Admin |
| Results — Phase 19 | `/admin/elections/{id}/results` | any `results.*` or `voting.monitor` + scope; count / verify / decide ties / approve / publish: the permission of that name + scope (ties, approval, publication: second person, Approvals) |
| Voter lists — Phase 16 | `/admin/elections/{id}/voters` | any `voters.*` + scope; generate / approve / publish / freeze / amend / export: the permission of that name + scope (second person: Approvals) |
| Candidates, complete scrutiny, final list | `/admin/elections/{id}/candidates` | `nominations.view` / `nominations.approve` / `candidates.publish`, each + scope (second person: Approvals) |
| Settings (read-only skeleton) | `/admin/settings` | `settings.manage` |
| Members (list, search, profile) — Phase 10 | `/admin/members` | `members.view` + scope; searching `members.search` |
| Suspend / reactivate / correct a member | `/admin/members/{id}` | `members.suspend` / `members.reactivate` / `members.edit` + scope |
| Approvals (queue, decide) — Phase 12 | `/admin/approvals` | list: `approvals.check` or any permission of an approvable action, scoped; decide: `approvals.check` **and** the action's permission + scope, never the maker |
| Member export / import | `/admin/members/exports`, `/import` | `members.export` (scoped) / `members.import` |

Menu items are shown only when the signed-in administrator passes the same check as the route.

New administrator accounts get a random password nobody knows; the person sets their own with **Forgot password** (link on the admin sign-in page) and then signs in with the mandatory one-time code. No password is ever shared or shown.

"Reset sign-in verification" (Reset MFA) — with the interim OTP-based MFA (BD-33) it cancels any open one-time code and clears sign-in lockouts for the account. When a TOTP method is approved it will also remove the enrolled authenticator.

Membership applications are assigned on the verification queue (Phase 8, Super Admin only); nomination review tasks on the nomination page (Phase 15, Super Admin only). Automatic distribution of tasks is a business decision (manual first, as the roadmap says).

## 6. Audit foundation

`App\Services\Audit\AuditLogger::record()` writes `admin_activity_logs` (append-only) with actor, actor role, module, action, subject (morph key + id), old / new values, reason, IP and user agent. Entries tied to an election are mirrored into `election_audit_logs`. Old / new values pass through the logging redaction list, so passwords, OTPs, tokens and ballot selections are never stored. The tamper-evident hash chain is added in Phase 26.

Audited in Phase 4: `admin.created`, `admin.updated`, `admin.role_changed`, `admin.deactivated`, `admin.reactivated`, `admin.mfa_reset`, `role.permissions_changed` (before / after / added / removed), `election_officer.assigned`, `election_officer.revoked`, `member_verification.*`, `nomination_review.*`.

## 7. Tests

`Unit/Rbac/PermissionCatalogTest`, `Feature/Admin/{RbacTest, AdminMenuTest, ElectionOfficerScopeTest, VerificationOfficerScopeTest, AdminUserManagementTest, RoleManagementTest, ElectionOfficerAssignmentTest}`, `Feature/Audit/AuditLoggerTest`, `Feature/Database/{DefaultGrantMigrationTest, SeederTest}`.
