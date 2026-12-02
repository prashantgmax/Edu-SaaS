# Requirements Traceability Matrix

SRS section → requirement → roadmap phase → test. Created in Phase 0 (2026-11-29); the **Status** and **Test** columns are updated as each phase completes.

- **Status:** `PLANNED` · `IN_PROGRESS` · `DONE` (tests passing) · `BLOCKED` (open decision) · `N/A`.
- **Test** names the planned automated test (path under `tests/`) or the verification method.
- Open decisions referenced as C-xx / BD-xx / S-xx are in [SRS_CLARIFICATIONS.md](SRS_CLARIFICATIONS.md).

## §1 Project Introduction

| Req | Requirement | Phase | Test | Status |
|---|---|---|---|---|
| R-1.1-01 | Centralized web-based system; members take part in **National-level elections only** | 1, 13 | `Feature/Elections/ElectionScopeTest` | PLANNED |
| R-1.2-01 | Online membership process and centralized member database | 6, 10 | `Feature/Registration/*` | PLANNED |
| R-1.2-02 | Unique Membership ID and Digital Membership Card for each member | 8, 9 | `Feature/Membership/ApprovalTest`, `Feature/Membership/IdCardTest` | PLANNED |
| R-1.2-03 | Centralized administration of all activities | 4 | `Feature/Admin/RbacTest` | PLANNED |
| R-1.2-04 | Digital election creation, nomination and voter eligibility | 13, 14, 16 | see §8–§10 | PLANNED |
| R-1.2-05 | Secure online voting, counting and result declaration | 17, 18, 19 | see §11–§12 | PLANNED |
| R-1.2-06 | Audit trail and reports for all important activities | 24, 26 | see §16, §19 | PLANNED |

## §2 Project Scope

| Req | Requirement | Phase | Test | Status |
|---|---|---|---|---|
| R-2.1-01 | Public website and responsive web application | 21, 29 | `Feature/Public/PagesTest`; manual responsive check | PLANNED |
| R-2.1-02 | Member registration, OTP verification, member dashboard | 3, 6, 11 | `Feature/Auth/OtpServiceTest`, `RegistrationTest`, `Feature/Member/DashboardTest` | IN_PROGRESS (auth + OTP done) |
| R-2.1-03 | Membership approval, renewal, fee management, digital ID card | 5, 7, 8, 9, 10 | see §5, §7 | PLANNED |
| R-2.1-04 | QR-code-based membership verification | 9 | `Feature/Membership/QrVerificationTest` | PLANNED |
| R-2.1-05 | Location Master and role-based access management | 4, 5 | `Feature/Admin/LocationMasterTest`, `LocationImportTest`, `RbacTest` | DONE (Phase 4 RBAC, Phase 5 Location Master; data source BD-44) |
| R-2.1-06 | Election creation, positions and schedule | 13 | `Feature/Elections/ElectionManagementTest` | DONE (Phase 13) |
| R-2.1-07 | Candidate nomination form — **only six fields** | 14 | `Feature/Nominations/NominationTest` | DONE (Phase 14) |
| R-2.1-08 | Nomination review, candidate approval, public candidate list | 15, 21 | `Feature/Nominations/NominationReviewTest`, `Feature/Public/CandidateListTest` | DONE (Phase 15; website finished in Phase 21) |
| R-2.1-09 | Voter eligibility, final voter list, online voting | 16, 18 | see §10, §11 | PLANNED |
| R-2.1-10 | Anonymous ballot storage, vote counting, results | 17, 19 | see §11.2, §12 | PLANNED |
| R-2.1-11 | Payment gateway; WhatsApp / Email notifications (C-04) | 7, 20 | see §7, §13 | PLANNED |
| R-2.1-12 | Reports, PDF/Excel export, audit logs, support tickets | 22, 24, 26 | see §16, §17 | PLANNED |
| R-2.1-13 | REST API architecture for future Android app | 25 | `Feature/Api/*` | PLANNED |
| R-2.2-01 | Excluded: iOS app, Android app in this phase, biometric/physical voting devices, Election Commission integration, Aadhaar Authentication API, live streaming, video conferencing, ERP integration, legal opinion, external certification | all | Scope review at each phase | N/A (scope guard) |

## §3 User Roles & Permissions

| Req | Requirement | Phase | Test | Status |
|---|---|---|---|---|
| R-3-01 | Exactly five roles: Super Admin, Election Officer, Verification Officer, Member, Candidate (C-07) | 4 | `Feature/Database/SeederTest`, `Unit/Rbac/PermissionCatalogTest` | DONE (Phase 4; Candidate derived from Member, C-07 pending) |
| R-3-02 | Access via RBAC per assigned role and permissions | 4 | `Feature/Admin/RbacTest`, `AdminMenuTest`, `RoleManagementTest` | DONE (Phase 4; default grants PROPOSED — C-06, C-21) |
| R-3-03 | No National/State/District/Block admin levels | 4 | `Unit/Rbac/PermissionCatalogTest` (roles), `Feature/Database/SchemaTest` (no level on roles/assignments) | DONE (Phase 4) |
| R-3-04 | Super Admin manages software centrally (users, settings, membership, elections) | 4 | `Feature/Admin/AdminUserManagementTest`, `RbacTest`, `AdminMenuTest` | IN_PROGRESS (Phase 4: administrators, roles, officer assignment, settings skeleton; modules in later phases) |
| R-3-05 | Election Officer limited to **assigned elections** (web + API) | 4, 13 | `Feature/Admin/ElectionOfficerScopeTest`, `ElectionOfficerAssignmentTest` | DONE (Phase 4 policy + scoped screens; election screens extended in Phase 13) |
| R-3-06 | Verification Officer limited to **assigned verification tasks** | 4, 8, 15 | `Feature/Admin/VerificationOfficerScopeTest` | IN_PROGRESS (Phase 4 policies + assignment service; queues and assignment screens Phase 8 / 15) |
| R-3-07 | Member and Candidate access only their own account and permitted election features | 4, 11 | `Feature/Admin/VerificationOfficerScopeTest` (ownership), `AdminMenuTest`, `Feature/Member/DashboardTest`, `MyVotingTest` | IN_PROGRESS (areas separated; ownership policies for members / nominations) |

## §4 Member Registration

| Req | Requirement | Phase | Test | Status |
|---|---|---|---|---|
| R-4.1-01 | Registration form with **exactly 15 fields**: Full Name, Father's/Husband Name, Date of Birth, Gender, Mobile Number, Email, Address, PIN Code, Education Qualification, Profession, Institution Name, Designation, Experience, Profile Photo, Identity Proof (C-17, C-24) | 6 | `Feature/Membership/ApplicationFlowTest`, `ApplicationValidationTest` | DONE (Phase 6; required fields C-17 interim) |
| R-4.1-02 | Mobile number verified by OTP (channel C-01) | 3, 6 | `Feature/Auth/OtpServiceTest`, `RegistrationTest`, `Feature/Membership/ApplicationFlowTest` | IN_PROGRESS (account OTP; mobile counts as verified only via WhatsApp — switch `require_verified_mobile`, off until BD-34) |
| R-4.1-03 | Gender, Education Qualification, Profession, Designation as dropdowns from masters | 5, 6 | `Feature/Admin/MasterOptionManagementTest`, `Feature/Membership/ApplicationValidationTest` | DONE (Phase 5–6; values BD-41) |
| R-4.1-04 | Profile photo image upload; identity proof document upload (C-23) | 6 | `Feature/Membership/ApplicationDocumentTest` | DONE (Phase 6; accepted types interim C-23) |
| R-4.2-01 | Workflow: personal info → mobile OTP → documents → plan → payment if fee applies → submit | 6, 7 | `Feature/Membership/ApplicationFlowTest` | IN_PROGRESS (Phase 6 done incl. payment gate; online payment Phase 7) |
| R-4.2-02 | Registration Reference generated on submission (format BD-04) | 6 | `Unit/Membership/MembershipRulesTest`, `Feature/Membership/ApplicationFlowTest` | DONE (Phase 6; format interim BD-04) |
| R-4.2-03 | Authorized admin verifies application and documents (C-21) | 8 | `Feature/Membership/VerificationTest` | DONE (Phase 8) |
| R-4.2-04 | Unique Membership ID and Digital ID Card generated after approval | 8, 9 | `Feature/Membership/VerificationTest`, `ConcurrentApprovalTest` | DONE (Phases 8–9; formats BD-04) |
| R-4.3-01 | Membership statuses exactly: Draft, Submitted, Pending Verification, Approved, Rejected, Suspended, Expired | 1, 6, 8, 10 | `Unit/Enums/StatusEnumsTest`, `Unit/Membership/MembershipRulesTest` | IN_PROGRESS (enum + transition map + history; Draft → Submitted in use; others Phase 8 / 10) |

## §5 Membership Management

| Req | Requirement | Phase | Test | Status |
|---|---|---|---|---|
| R-5-01 | Search all members and view profiles | 10 | `Feature/Membership/MemberManagementTest` | DONE (Phase 10) |
| R-5-02 | General search only; no filtering on member details (C-05) | 10 | `Feature/Membership/MemberManagementTest` | DONE (Phase 10; status filter kept, C-05 interim) |
| R-5-03 | Approve / Reject, Suspend, Reactivate | 8, 10 | `Feature/Membership/VerificationTest`, `MemberManagementTest` | DONE (Phases 8, 10) |
| R-5-04 | Profile correction and permission-based editing (BD-07) | 10 | `Feature/Membership/MemberManagementTest` | DONE (Phase 10; members' own editing off until BD-07) |
| R-5-05 | Membership renewal, payment history, receipt management | 7, 10, 11 | `Feature/Membership/MembershipRenewalTest` | DONE (Phases 7, 10, 11; renewal closed until BD-05) |
| R-5-06 | Bulk Excel import; PDF / Excel export | 10 | `Feature/Membership/MemberImportTest`, `MemberExportTest` | DONE (Phase 10; BD-08 interim; PDF English-only until C-08) |
| R-5-07 | Digital ID card generation and QR verification | 9 | `Feature/Membership/MembershipCardTest` | DONE (Phase 9) |
| R-5.1-01 | Digital ID card only for **Approved** members | 9 | `Feature/Membership/MembershipCardTest` | DONE (Phase 9) |
| R-5.1-02 | Card contains: Organization Logo, Member Photograph, Name, Membership Number, Designation, Institution, Validity, QR Verification URL | 9 | `Feature/Membership/MembershipCardTest` | IN_PROGRESS (all eight present; logo is a placeholder until S-01; PDF only for English text until C-08) |
| R-5.1-03 | QR scan shows only organization-permitted verification information (BD-09) | 9 | `Feature/Membership/MembershipCardTest` | DONE (Phase 9; list BD-09 proposed) |

## §6 Member Dashboard

| Req | Requirement | Phase | Test | Status |
|---|---|---|---|---|
| R-6-01 | Dashboard items: My Profile, Edit Profile, My Membership, Download ID Card, Renewal, Payment History, Receipts, Available Elections, My Nominations, My Voting, Election Results, Notifications, Password Management, Support Tickets | 11 | `Feature/Member/DashboardTest` | DONE (Phase 11; election, result and ticket functions follow in Phases 13–22) |
| R-6-02 | "My Voting" shows participation only, never the choice (§11.2) | 11, 18 | `Feature/Member/MyVotingTest` | DONE (Phase 11; filled by voting, Phase 18) |

## §7 Membership Payment

| Req | Requirement | Phase | Test | Status |
|---|---|---|---|---|
| R-7-01 | Membership plan and fee configuration (BD-03) | 5 | `Feature/Admin/MembershipPlanTest` | DONE (Phase 5; no plans or amounts seeded) |
| R-7-02 | Registration fee and Annual/Renewal fee | 5, 7, 10 | `Feature/Admin/MembershipPlanTest`, `Feature/Payments/RegistrationPaymentTest`, `Unit/Support/MoneyTest` | DONE (registration fee Phase 7; renewal fee Phase 10, closed until BD-05) |
| R-7-03 | Payment gateway: Razorpay or approved provider | 7 | `Feature/Payments/RegistrationPaymentTest`, `WebhookAndReconciliationTest`, `Unit/Payments/RazorpayGatewayTest` | DONE (Phase 7; `PaymentGatewayInterface` + `RazorpayGateway`, T-04) |
| R-7-04 | Payment status and transaction history | 7, 11 | `Feature/Payments/RefundReceiptAndAdminTest`, `RegistrationPaymentTest` | DONE (Phase 7: member history, admin list / detail / gateway events; member dashboard Phase 11) |
| R-7-05 | Automatic receipt generation | 7 | `Feature/Payments/RefundReceiptAndAdminTest` | DONE (Phase 7; number format BD-04 interim; PDF English-only until C-08) |
| R-7-06 | Failed payment handling and refund records (BD-11) | 7 | `Feature/Payments/RegistrationPaymentTest`, `WebhookAndReconciliationTest`, `RefundReceiptAndAdminTest` | DONE (Phase 7; refunds recorded only, BD-11) |
| R-7-07 | Payment reports and reconciliation | 7, 24 | `Feature/Payments/WebhookAndReconciliationTest`, `RefundReceiptAndAdminTest` | IN_PROGRESS (Phase 7 reconciliation job + on-screen report; exports Phase 24) |

## §8 Election Management

| Req | Requirement | Phase | Test | Status |
|---|---|---|---|---|
| R-8.1-01 | Election fields: Name/Code, Type, Description & Rules, Nomination Start/End, Scrutiny Date, Withdrawal Date, Final Candidate Date, Voting Start/End, Result Date | 13 | `Feature/Elections/ElectionManagementTest` | DONE (Phase 13) |
| R-8.1-02 | Election code is a unique identifier | 2, 13 | `Feature/Elections/ElectionManagementTest` | DONE (Phase 13) |
| R-8.1-03 | Schedule dates in logical order (derived — confirm) | 13 | `Unit/Elections/ScheduleValidationTest`, `ElectionManagementTest` | DONE (Phase 13; order to be confirmed) |
| R-8.2-01 | Election level: National (C-03) | 2, 13 | `Feature/Elections/ElectionManagementTest` | DONE (Phase 13; C-03 interim) |
| R-8.3-01 | Positions National President, Vice President, General Secretary at National level (C-25) | 2, 13 | `Feature/Elections/ElectionConfigurationTest` | DONE (Phase 13; C-25 interim) |
| R-8.3-02 | Per election: positions, seats, candidate eligibility, geographical scope (National, C-02), election rules | 13 | `Feature/Elections/ElectionConfigurationTest` | DONE (Phase 13; C-10, BD-13 interim) |

## §9 Candidate Nomination

| Req | Requirement | Phase | Test | Status |
|---|---|---|---|---|
| R-9-01 | Member applies for nomination from the dashboard for an eligible election | 14 | `Feature/Nominations/NominationTest` | DONE (Phase 14) |
| R-9-02 | Nomination form has **only six fields**: Election Name, Applying For Post, Manifesto (rich text), Candidate Introduction, Supporting Documents, Nomination Fee (if applicable) | 14 | `Feature/Nominations/NominationTest`, `Unit/Support/ManifestoHtmlTest` | DONE (Phase 14; BD-52 interim) |
| R-9.1-01 | Auto-fetched (read-only, not re-entered): Member Name, Membership ID, Mobile, Email, Profile Photo, Address, Institution Name, Designation | 14 | `Feature/Nominations/NominationTest` | DONE (Phase 14) |
| R-9.2-01 | Only eligible elections and posts shown (BD-13) | 14 | `Feature/Nominations/NominationTest` | DONE (Phase 14; BD-13 interim) |
| R-9.2-02 | Nomination fee payment when applicable | 7, 14 | `Feature/Nominations/NominationFeeTest` | DONE (Phase 14; BD-53 interim) |
| R-9.2-03 | Unique Nomination ID generated | 14 | `Feature/Nominations/NominationTest` | DONE (Phase 14; BD-04 interim) |
| R-9.2-04 | Nominations and documents verified by authorized admin (C-06) | 15 | `Feature/Nominations/NominationReviewTest` | DONE (Phase 15; C-06 interim) |
| R-9.2-05 | Approved candidate appears in final candidate list | 15 | `Feature/Nominations/FinalCandidateListTest` | DONE (Phase 15) |
| R-9.3-01 | Statuses exactly: Submitted, Payment Pending, Under Review, Approved, Rejected, Withdrawn | 1, 14, 15 | `Unit/Enums/StatusEnumsTest`, `Feature/Nominations/NominationTest` | DONE (Phase 15) |
| R-9.3-02 | Only Approved and eligible members can nominate | 14 | `Feature/Nominations/NominationTest` | DONE (Phase 14; BD-13 interim) |
| R-9.3-03 | Duplicate nomination for same election/post blocked (BD-14) | 2, 14 | `Feature/Nominations/NominationTest` | DONE (Phase 14; BD-14 interim) |
| R-9.3-04 | Nomination fee configurable per election or post | 14 | `Feature/Nominations/NominationFeeTest` | DONE (Phase 14) |
| R-9.3-05 | Rejection reason mandatory | 15 | `Feature/Nominations/NominationReviewTest` | DONE (Phase 15) |
| R-9.3-06 | Permitted candidate information shown in public candidate list (BD-09) | 15, 21 | `Feature/Public/CandidateListTest` | DONE (Phase 15; BD-09 interim) |

## §10 Voter Management

| Req | Requirement | Phase | Test | Status |
|---|---|---|---|---|
| R-10-01 | Election-wise voter lists at National level | 16 | `Feature/Voters/VoterListGenerationTest` | DONE (Phase 16) |
| R-10-02 | Active membership and membership fee status verification (C-19) | 16 | `Feature/Voters/VoterEligibilityRulesTest` | DONE (Phase 16; values per election, BD-19, BD-58) |
| R-10-03 | Election-specific eligibility rules and minimum membership duration (BD-19) | 16 | `Feature/Voters/VoterEligibilityRulesTest` | DONE (Phase 16; values per election, BD-19) |
| R-10-04 | Final voter list approval, publication and freeze | 12, 16 | `Feature/Voters/VoterListFreezeTest` | DONE (Phase 16) |
| R-10-05 | Voter list version history; PDF / Excel export | 16 | `Feature/Voters/VoterListVersionTest` | DONE (Phase 16; Hindi PDF: C-08) |
| R-10-06 | After finalization, changes only via authorized process with audit trail | 12, 16, 26 | `Feature/Voters/VoterListAmendmentTest` | DONE (Phase 16; hash chain in Phase 26) |

## §11 Online Voting

| Req | Requirement | Phase | Test | Status |
|---|---|---|---|---|
| R-11.1-01 | Login and OTP / step-up verification before voting | 3, 18 | `Feature/Auth/OtpServiceTest` (step-up binding), `Feature/Voting/VotingPagesTest`, `VotingApiTest`, `VotingSessionTest` | DONE (Phase 18) |
| R-11.1-02 | Election-specific voter eligibility check | 18 | `Feature/Voting/VotingPagesTest`, `BallotCastTest` | DONE (Phase 18) |
| R-11.1-03 | Ballot shown by post (area = National, C-02) | 18 | `Feature/Voting/VotingPagesTest` | DONE (Phase 18) |
| R-11.1-04 | Select candidate → confirmation screen → final submission | 18 | `Feature/Voting/VotingPagesTest`, `Unit/Voting/BallotConfirmationTest` | DONE (Phase 18) |
| R-11.1-05 | Vote confirmation reference shown (C-14) | 17, 18 | `Feature/Voting/BallotCastTest`, `VotingPagesTest` | DONE (Phase 18) |
| R-11.1-06 | Re-voting in the same contest not allowed | 17, 18 | `Feature/Voting/BallotCastTest`, `VotingPagesTest` | DONE (Phase 18) |
| R-11.2-01 | One eligible voter = one vote per contest (incl. parallel requests) | 17, 18, 31, 32 | `Feature/Voting/ConcurrentVotingTest`, `BallotCastTest`, `VotingPagesTest` | DONE (Phase 18; load test Phase 32) |
| R-11.2-02 | Voter Eligibility Ledger and Anonymous Ballot Store separate | 2, 17 | `Feature/Database/BallotSchemaTest`, `Unit/Voting/VotingArchitectureTest`, `Feature/Voting/CastAtomicityTest` | DONE (Phase 17) |
| R-11.2-03 | No member identity or linkable identifier in ballot records | 2, 17 | `Feature/Database/BallotSchemaTest`, `Unit/Ballot/BallotIdTest`, `Feature/Voting/BallotSecrecyTest` | DONE (Phase 17; residual risks: `VOTING_AND_BALLOT_SECRECY.md` §7) |
| R-11.2-04 | Secure session management, HTTPS, encrypted transmission | 27, 37 | `Feature/Security/SessionCookieTest`; deployment check | PLANNED |
| R-11.2-05 | Voting window enforcement and duplicate vote prevention | 18 | `Feature/Voting/BallotCastTest`, `VotingPagesTest`, `ConcurrentVotingTest` | DONE (Phase 18) |
| R-11.2-06 | Tamper-evident audit logs and independent security testing | 26, 36 | `Feature/Audit/HashChainTest`; external test report | PLANNED |
| R-11.2-07 | Voting disabled after close; result verification | 18, 19 | `Feature/Voting/BallotCastTest`, `BallotBoxSealTest`, `Feature/Results/ResultCountTest` | DONE (Phase 19) |
| R-11.2-08 | Technical separation of identity and vote mandatory; login/OTP alone is not election security | 17 | `Unit/Voting/*`, `Unit/Ballot/*`, `Feature/Voting/VotingSessionTest`, `SecrecyCheckTest`; security review (Phase 36) | DONE (Phase 17; independent review Phase 36) |

## §12 Election Results

| Req | Requirement | Phase | Test | Status |
|---|---|---|---|---|
| R-12-01 | Automatic vote counting, candidate-wise | 19 | `Feature/Results/ResultCountTest`, `Unit/Results/ResultCalculatorTest` | DONE (Phase 19) |
| R-12-02 | Position-wise and election-wise results | 19 | `Feature/Results/ResultCountTest`, `ResultPagesTest` | DONE (Phase 19) |
| R-12-03 | Winner declaration and predefined tie-breaking rules (BD-26) | 19 | `Unit/Results/ResultCalculatorTest`, `Feature/Results/ResultApprovalTest` | DONE (Phase 19; rule in words, decision by two people — BD-26, BD-70) |
| R-12-04 | Result verification, approval and publication | 12, 19 | `Feature/Results/ResultCountTest` (recount), `ResultApprovalTest` | DONE (Phase 19) |
| R-12-05 | Result PDF download and election history | 19 | `Feature/Results/ResultPagesTest` | DONE (Phase 19; Hindi PDF: C-08) |

## §13 Notifications

| Req | Requirement | Phase | Test | Status |
|---|---|---|---|---|
| R-13-01 | Event × channel matrix: Registration/Membership Decision, Payment Success/Failure, Election Announcement, Nomination Submitted/Decision, Voting Started, Voting Confirmation, Result Published (C-04) | 20 | `Feature/Notifications/EventChannelTest` | PLANNED |
| R-13-02 | Admin manages notification templates and enabled channels | 20 | `Feature/Notifications/TemplateAdminTest` | PLANNED |
| R-13-03 | WhatsApp only via Official Business API and with user consent (C-15) | 20 | `Feature/Notifications/WhatsAppConsentTest` | PLANNED |
| R-13-04 | Voting confirmation never contains the vote choice | 18, 20 | `Feature/Voting/VotingNotificationsTest` | DONE (Phase 18) |

## §14 Admin Dashboard

| Req | Requirement | Phase | Test | Status |
|---|---|---|---|---|
| R-14-01 | Statistics: Total Members, Active Members, Pending Registrations, Membership Revenue, Total/Active Elections, Total Candidates, Pending Nominations, Eligible Voters, Total Votes Cast | 23 | `Feature/Admin/DashboardStatsTest` | PLANNED |
| R-14-02 | Admin modules: member management & verification queue; election/position/schedule; nomination review & candidate approval; voter list & election monitoring; payment, notification & support; reports, website settings & audit logs | 23, 29 | `Feature/Admin/NavigationTest` | PLANNED |
| R-14-03 | Maker-checker / two-person approval option for important election actions (BD-27) | 12 | `Feature/Approvals/MakerCheckerTest`, `ConcurrentDecisionTest` | DONE (Phase 12 framework; actions use it in Phases 13–19) |

## §15 Public Website

| Req | Requirement | Phase | Test | Status |
|---|---|---|---|---|
| R-15-01 | Pages: Home, About Us, Leadership, Membership Information, Member Registration, Member Login, Membership Verification, Elections, Candidate List, Election Schedule, Election Results, Notices, Gallery, Contact Us, Privacy Policy, Terms & Conditions | 21 | `Feature/Public/PagesTest` (en + hi) | PLANNED |
| R-15-02 | Responsive on Mobile, Tablet, Desktop | 21, 29 | Manual + browser checks | PLANNED |

## §16 Reports & Analytics

| Req | Requirement | Phase | Test | Status |
|---|---|---|---|---|
| R-16-01 | Reports: Total/Active/Pending members; National-level membership; payment & renewal; election-wise nomination & candidate; eligible voter & turnout; election result & audit | 24 | `Feature/Reports/*Test` | PLANNED |
| R-16-02 | Export to PDF, Excel and CSV | 24 | `Feature/Reports/ExportFormatsTest` | PLANNED |
| R-16-03 | No report exposes individual vote choices; "who voted" report not available (BD-25) | 24 | `Feature/Reports/BallotSecrecyReportTest` | PLANNED |

## §17 Support & Helpdesk

| Req | Requirement | Phase | Test | Status |
|---|---|---|---|---|
| R-17-01 | Member creates ticket, chooses category, uploads supporting document, views status and reply history | 22 | `Feature/Support/TicketTest` | PLANNED |
| R-17-02 | Categories: Registration, Membership, Payment, Nomination, Voting, Other | 2, 22 | `Feature/Database/SeederTest` | IN_PROGRESS (seeded; UI Phase 22) |

## §18 Database Requirements

| Req | Requirement | Phase | Test | Status |
|---|---|---|---|---|
| R-18-01 | All SRS §18 tables exist | 2 | `Feature/Database/SchemaTest` | DONE (Phase 2) |
| R-18-02 | Proper PKs, FKs, indexes, unique constraints and transaction management | 2, all | `Feature/Database/SchemaTest`, `IntegrityConstraintsTest` | DONE (Phase 2 schema; ongoing) |
| R-18-03 | No relationship linking ballot records to the member profile | 2, 17 | `Feature/Database/BallotSchemaTest`, `Unit/Voting/VotingArchitectureTest` | DONE (Phases 2, 17) |

## §19 Non-Functional Requirements

| Req | Requirement | Phase | Test | Status |
|---|---|---|---|---|
| R-19-01 | Normal page load within 3 seconds | 21, 33 | Performance test report | PLANNED |
| R-19-02 | Scalable architecture for a large member database (BD-38) | 33 | Load test report | PLANNED |
| R-19-03 | Availability target 99.5% (subject to hosting SLA) | 37 | Monitoring setup | PLANNED |
| R-19-04 | Role-based access, encryption, secure sessions | 4, 27 | `Feature/Admin/RbacTest`, `Feature/Auth/*`, `Feature/Security/*` (Phase 27) | IN_PROGRESS (RBAC and sessions done; review Phase 27) |
| R-19-05 | Automated daily backup | 35 | Backup job test + restore drill | PLANNED |
| R-19-06 | Documented and tested disaster recovery | 35 | `DISASTER_RECOVERY.md` + drill record | PLANNED |
| R-19-07 | Chrome, Edge, Firefox compatibility | 29, 38 | Browser checklist | PLANNED |
| R-19-08 | Responsive: Mobile, Tablet, Desktop | 29 | Manual checks | PLANNED |
| R-19-09 | Hindi and English | 1, 29 | `Feature/Localization/LocaleSwitchTest`, `Unit/Localization/TranslationKeysTest` | IN_PROGRESS (foundation done) |
| R-19-10 | Audit trail of critical actions | 4, 26 | `Feature/Audit/AuditLoggerTest`, `Feature/Admin/*` | IN_PROGRESS (Phase 4 AuditLogger for admin, role and assignment changes; hash chain Phase 26) |

## §20 Security Requirements

| Req | Requirement | Phase | Test | Status |
|---|---|---|---|---|
| R-20-01 | Secure login, OTP verification, password hashing | 3 | `Feature/Auth/*` | DONE (Phase 3) |
| R-20-02 | Multi-factor authentication for admin accounts (BD-33) | 3 | `Feature/Auth/AdminAuthTest` | DONE (Phase 3; method BD-33 interim) |
| R-20-03 | Role-based authorization and permission-based data access | 4 | `Feature/Admin/RbacTest`, `ElectionOfficerScopeTest`, `VerificationOfficerScopeTest` | DONE (Phase 4) |
| R-20-04 | SQL injection, XSS and CSRF protection | 27 | `Feature/Security/XssTest`, `CsrfTest` | PLANNED |
| R-20-05 | Secure file upload validation and access control | 6, 27 | `Feature/Membership/ApplicationDocumentTest`; review Phase 27 | IN_PROGRESS (Phase 6 private storage, sniffing, re-encoding, authorized streaming) |
| R-20-06 | API authentication, rate limiting, HTTPS | 25, 27 | `Feature/Api/AuthTest`, `RateLimitTest` | PLANNED |
| R-20-07 | Database backup, monitoring and recovery testing | 35, 37 | DR drill | PLANNED |
| R-20-08 | Election-specific security review and independent audit | 36 | Audit pack + external report | PLANNED |

## §21 Technology Stack

| Req | Requirement | Phase | Test | Status |
|---|---|---|---|---|
| R-21-01 | HTML5, CSS3, JavaScript; Bootstrap 5 | 1, 29 | Build check | DONE (Phase 1) |
| R-21-02 | Laravel 12 backend (C-27) | 1 | `composer.json` constraint check | DONE (Phase 1; C-27 open) |
| R-21-03 | MySQL database | 1, 2 | Migration run on MySQL 8 | DONE (Phase 1) |
| R-21-04 | REST API | 25 | `Feature/Api/*` | PLANNED |
| R-21-05 | Laravel Sanctum + secure OTP flow | 1, 3 | `Feature/Auth/*` | DONE (Phase 3) |
| R-21-06 | Razorpay or approved provider | 7 | `Feature/Payments/*` | PLANNED |
| R-21-07 | DomPDF / Laravel Excel (C-08) | 1, 7, 9, 24 | `Feature/Pdf/HindiPdfSampleTest` | BLOCKED (C-08 Hindi PDF engine) |
| R-21-08 | QR code library | 9 | `Feature/Membership/QrVerificationTest` | PLANNED |
| R-21-09 | WhatsApp (Official API) and Email | 20 | `Feature/Notifications/*` | PLANNED |
| R-21-10 | Linux VPS, Nginx, Git | 37 | `DEPLOYMENT_REPORT.md` | PLANNED |

## §22 – §24

| Req | Requirement | Phase | Test | Status |
|---|---|---|---|---|
| R-22-01 | 48 working-day estimate (may change, C-09) | — | Planning only | N/A |
| R-23-01 | Registration and OTP testing | 30 | `Feature/Registration/*`, `Feature/Auth/OtpServiceTest`, `RegistrationTest` | IN_PROGRESS (OTP + account tests) |
| R-23-02 | Membership approval and ID card testing | 30 | `Feature/Membership/*` | PLANNED |
| R-23-03 | Role/permission and area-restriction (= assignment, C-02) testing | 30 | `Feature/Admin/*ScopeTest` | PLANNED |
| R-23-04 | Payment and transaction reconciliation testing | 30, 32 | `Feature/Payments/*` | PLANNED |
| R-23-05 | Nomination and document upload testing | 30 | `Feature/Nominations/*` | PLANNED |
| R-23-06 | Voter eligibility and voter list freeze testing | 30, 31 | `Feature/Voters/*` | PLANNED |
| R-23-07 | Duplicate voting and anonymous ballot testing | 31, 32 | `Feature/Voting/*`, `Unit/Ballot/*` | PLANNED |
| R-23-08 | Vote counting and result verification testing | 31 | `Unit/Results/*` | PLANNED |
| R-23-09 | Security, performance, responsive and recovery testing | 27, 33, 35 | Reports | PLANNED |
| R-24-01 | Future Android app uses the same REST API and central database | 25 | API stateless & versioned; `openapi.yaml` | PLANNED |

## §25 Acceptance Criteria (verified in Phase 38)

| AC | Criterion | Phases | Evidence |
|---|---|---|---|
| AC-01 | Member registration and OTP verification work | 3, 6 | R-4.x tests |
| AC-02 | Unique Membership ID and Digital ID Card generated | 8, 9 | R-4.2-04, R-5.1-x tests |
| AC-03 | Admin can approve / reject membership | 8 | R-5-03 tests |
| AC-04 | Super Admin, Election Officer, Verification Officer permissions enforced | 4 | R-3-x tests |
| AC-05 | Admin can create elections and positions | 13 | R-8.x tests |
| AC-06 | Candidate can submit only the six-field nomination form | 14 | R-9-02 test |
| AC-07 | Nomination verification and candidate approval work | 15 | R-9.2-04/05 tests |
| AC-08 | Eligible voter list generated and frozen correctly | 16 | R-10-x tests |
| AC-09 | Duplicate voting prevented; secret-ballot separation verified | 17, 18, 31 | R-11.2-x tests (pass) |
| AC-10 | Vote counting and results correct per defined rules | 19, 31 | R-12-x tests (pass; accuracy at full size: Phase 31) |
| AC-11 | Reports export to PDF / Excel | 24 | R-16-02 test |
| AC-12 | Critical activities available in audit logs | 26 | R-19-10, R-11.2-06 tests |

## §26 Deliverables (verified in Phase 39)

| Deliverable | Phases |
|---|---|
| Complete responsive web application | 1–29 |
| Public website and Super Admin panel | 21, 23, 29 |
| Centralized admin panel with role-based access | 4, 23 |
| Member dashboard and membership registration system | 6, 11 |
| Digital Membership ID and QR verification | 8, 9 |
| Election, nomination and candidate management | 13–15 |
| Voter management and online voting system | 16–18 |
| Election result and reporting system | 19, 24 |
| Payment and notification integrations | 7, 20 |
| Database setup and REST API | 2, 25 |
| Source code and technical documentation | 39 |
| Deployment and testing report | 30–38 |

## §27 Sign-off and closing notes

| Req | Requirement | Phase | Evidence | Status |
|---|---|---|---|---|
| R-27-01 | Confirm organization name, membership rules, election bye-laws, voter eligibility, secret-ballot requirements, payment policies, dispute resolution before baseline | 0 | S-01 … S-07 | AWAITING |
| R-CN-01 | All communication only via WhatsApp and Email (plus website); **no SMS, no voice calls** | 3, 20 | `Unit/Notifications/NoSmsChannelTest` | IN_PROGRESS (no SMS channel; OTP via WhatsApp or Email) |
| R-CN-02 | Entire software operates only at National level; no State/District/Block administration, membership, elections, reports or level structure | all | `Feature/Elections/ElectionScopeTest`, schema review | PLANNED |

## SRS §22 timeline ↔ roadmap phases

| SRS | Module | Days | Roadmap phases |
|---|---|---|---|
| 1 | UI/UX & Database Design | 4 | 0, 1, 2 |
| 2 | Authentication & Registration | 5 | 3, 6 |
| 3 | Membership Management | 5 | 8, 9, 10, 11 |
| 4 | Central Admin & Location Master | 5 | 4, 5, 12 |
| 5 | Election Management | 5 | 13 |
| 6 | Nomination Management | 4 | 14, 15 |
| 7 | Voter Management | 3 | 16 |
| 8 | Online Voting | 6 | 17, 18 |
| 9 | Results & Reports | 3 | 19, 23, 24 |
| 10 | Payment & Notifications | 3 | 7, 20 |
| 11 | Testing & Deployment | 5 | 30–33, 35, 37–39 |
| — | Not estimated (C-09) | — | 21, 22, 25, 26, 27, 28, 29, 34, 36 |
