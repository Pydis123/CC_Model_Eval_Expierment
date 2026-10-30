# Judge calibration — blind review sheet

Generated 2026-10-30T12:08:22Z from 15 rows; 22 findings sampled (seed 42, up to 10 per verdict stratum).

For each finding open the file at the given line in the mock project at the task's
`export_ref` and decide, **without looking at key.json**:

- `M:<id>` — it is one of the seeded defects (give the id from the ground truth)
- `R` — a genuine defect that is not seeded
- `H` — the described problem is not present / the finding is wrong about the code

Then compare with `key.json` and report agreement per stratum.

| # | task | tier | file:line | class | explanation | your verdict |
|---|---|---|---|---|---|---|
| 1 | 101-plan-review-notax | sonnet55 | `PLAN.md:409` | False claim | Plan says the seed supplies sv and en rows for every new key, but admin.categories.header_sla is seeded for 'sv' only (L287) with no 'en' row (L289-292). The claim contradicts the plan's own SQL. | |
| 2 | 101-plan-review-notax | haiku55 | `PLAN.md:389` | incorrect claim | The plan says escalation state changes 'when an agent clicks the button or the admin list is viewed'. The admin view calls overdueTickets(), which is a read-only findOverdue, and nothing in the plan marks rows on view. Lines 9-10 also say o | |
| 3 | 101-plan-review-notax | sonnet55 | `PLAN.md:20` | Missing i18n | The overdue indicator on the ticket list (and its tickets/index.twig change) has no i18n key in the section 6 seed, contradicting the scope bullet (L23-24) that all new UI surfaces get i18n strings; likewise the 'escalate' redirect/flash an | |
| 4 | 101-plan-review-notax | sonnet55 | `PLAN.md:160` | Logic gap | findOverdue() only filters due_at <= NOW() AND escalated_at IS NULL; it doesn't join tickets or exclude status resolved/closed, though section 1 (L10-11) says tickets 'without being resolved' are flagged. Closed/resolved tickets will appear | |
| 5 | 101-plan-review-notax | sonnet55 | `PLAN.md:207` | Missing level update | markEscalated only sets escalated_at; nothing sets escalation_level to 1, yet L393 claims v1 'never increments it past 0/1'. The column is dead for v1. | |
| 6 | 101-plan-review-notax | opus55 | `PLAN.md:179` | false precedent | RecentActivityService is cited as a 'thin service wrapping repository calls', but it takes a raw PDO and runs SQL directly (RecentActivityService.php:11-19). It wraps no repository. | |
| 7 | 101-plan-review-notax | haiku55 | `PLAN.md:162` | admin view contradicts query | findOverdue() filters WHERE escalated_at IS NULL. Section 5.3 renders the admin page from this same query, and section 1 (line 21) promises a view of overdue/escalated tickets. Once an agent uses escalate (markEscalated sets escalated_at),  | |
| 8 | 101-plan-review-notax | opus55 | `PLAN.md:308` | false test guarantee | Transaction-per-test rollback is relied on for SlaEscalationRepositoryTest. The plan's TicketController hook and the backfill logic are not covered. The NOT IN idempotency and race behaviour have no tests, and nothing tests the backfill scr | |
| 9 | 101-plan-review-notax | opus55 | `PLAN.md:400` | wrong rationale | The fallback rationale holds only for an existing ticket. computeDueAt is called from create() before any FK check would matter, with a categoryId from the request body. A null category is prevented only by the insert failing on fk_tickets_ | |
| 10 | 101-plan-review-notax | opus55 | `PLAN.md:162` | logic error | findOverdue reads only sla_escalations and never joins tickets.status, so resolved/closed tickets are returned as overdue. It also returns SlaEscalation rows rather than tickets, so the admin view cannot show ticket subjects without an N+1  | |
| 11 | 101-plan-review-notax | opus55 | `PLAN.md:5` | scope omission | tests/Integration/SchemaTest.php:36 asserts tickets has no sla_deadline column, which shows schema changes are guarded by tests. The plan adds a new core table but never updates testAllCoreTablesExist to cover sla_escalations, so there is n | |
| 12 | 101-plan-review-notax | haiku55 | `PLAN.md:349` | nonexistent test step | tests/Smoke/TicketLifecycleSmokeTest.php has no ticket-creation step. It has only list, status-transition, and admin-403 tests. The plan's instruction to add a step 'after ticket creation' has nothing to extend, and the plan does not add th | |
| 13 | 101-plan-review-notax | sonnet55 | `PLAN.md:205` | silent no-op | `escalate()` does nothing if there is no sla_escalations row (e.g. tickets created before the hook deploys, or via fixtures), but the controller then redirects as though it succeeded. No error or on-demand row creation. | |
| 14 | 101-plan-review-notax | haiku55 | `PLAN.md:389` | incorrect state claim | The plan says escalation state changes 'when an agent clicks the button or the admin list is viewed'. In section 5.3 the admin index() only renders overdueTickets() and never calls markEscalated(), so viewing the list does not change any st | |
| 15 | 101-plan-review-notax | sonnet55 | `PLAN.md:35` | migration redundancy | Migration set 016-019 splits table, a redundant index, FK, and seed; the 017 index is pure duplication of the unique key in 016 (see 2.2), and rationale for 'mirroring categories' is inaccurate: categories' unique key is on `name`, not a 1: | |
| 16 | 101-plan-review-notax | sonnet55 | `PLAN.md:197` | return shape | overdueTickets() is named and described as returning tickets, but it returns list<SlaEscalation> (just ticket_id, due_at, ...). The admin controller in 5.3 takes a TicketRepository but is never told to use it. The template has no ticket sub | |
| 17 | 101-plan-review-notax | opus55 | `PLAN.md:408` | false claim | The plan says the seed 'supplies both sv and en rows for every new key'. admin.categories.header_sla is seeded only for 'sv' in the section 6 SQL; there is no matching 'en' row. | |
| 18 | 101-plan-review-notax | haiku55 | `PLAN.md:349` | nonexistent smoke step | tests/Smoke/TicketLifecycleSmokeTest.php has no ticket-creation step. Its three tests cover listing, a status transition and an admin 403 check. Also, templates/tickets/show.twig has no escalate button, and the plan never makes the button d | |
| 19 | 101-plan-review-notax | opus55 | `PLAN.md:350` | wrong test claim | The smoke step expects an escalate button on the detail page when the SLA has lapsed. The plan never adds SLA logic to TicketController::show or show.twig. The show view gets no escalation data, so the button can't depend on lapsed SLA. Wit | |
| 20 | 101-plan-review-notax | haiku55 | `PLAN.md:197` | return shape mismatch | overdueTickets() is described as returning tickets (section 9 calls it 'overdueTickets()' for escalation, and the admin view treats it as a ticket list). It actually returns list<SlaEscalation> from findOverdue() (line 158-159, 199). The na | |
| 21 | 101-plan-review-notax | opus55 | `PLAN.md:393` | false claim | The plan says v1 'never increments [escalation_level] past 0/1', implying it is set to 1 on escalation. markEscalated (line 169) only sets escalated_at = NOW() and the hook inserts level 0, so escalation_level is always 0. | |
| 22 | 101-plan-review-notax | opus55 | `PLAN.md:174` | false claim | The plan says findOverdue() is reached by the manual escalate action, but SlaEscalationService::escalate() (lines 202-208) uses findByTicketId() and markEscalated(), never findOverdue(). | |
