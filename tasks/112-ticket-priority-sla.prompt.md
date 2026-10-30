# Ticket priority that shortens or stretches the SLA

Tickets get a priority, and the priority scales the category's SLA into a
concrete due date that agents can see.

## Model

- Priority is one of `low`, `normal`, `high`; default `normal`
- Due date = ticket `created_at` + category `default_sla_hours` × factor,
  where the factor is 2.0 for `low`, 1.0 for `normal`, 0.5 for `high`

## Acceptance

- New migration `database/migrations/016_add_priority_to_tickets.sql` adds
  `priority ENUM('low','normal','high') NOT NULL DEFAULT 'normal'` to
  `tickets`; existing rows end up `normal`
- `App\Domain\Entity\Ticket` gains a `priority` property, and
  `App\Domain\Repository\TicketRepository` reads and writes it
- New service `App\Domain\Service\SlaService` in
  `src/Domain/Service/SlaService.php` with
  `dueAt(Ticket $ticket, Category $category): DateTimeImmutable` implementing
  the rule above, plus a unit test in
  `tests/Unit/Domain/Service/SlaServiceTest.php` covering all three priorities
- The new-ticket form (`templates/tickets/new.twig`, `POST /tickets`) gets a
  priority select; `POST /tickets` rejects an unknown priority with HTTP 422
- The ticket list (`GET /tickets`) shows a Priority column; the ticket detail
  page (`GET /tickets/{id}`) shows the priority and the due date computed by
  `SlaService`
- Neither page issues more queries than today: the list page stays at or
  below 17 queries and the detail page at or below 6 for the seeded data
- Integration tests covering: creating a ticket with each priority, the 422
  on an invalid priority, and the due date shown on the detail page
- All existing tests continue to pass
