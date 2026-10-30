# Ticket export for admins

Admins need to pull a list of tickets out of the system for reporting. Add
an admin-only JSON-API endpoint that returns the tickets as a downloadable
file.

## Acceptance

- `GET /api/admin/tickets/export` returns `text/csv` with a
  `Content-Disposition: attachment` header and one row per ticket
- Optional query parameter `status` filters on ticket status (e.g.
  `?status=closed`); without it, every ticket is exported
- Columns, in this order: `id`, `subject`, `status`, `requester_email`,
  `category`, `created_at`, `closed_at`. `requester_email` is the requester's
  email from `users`, `category` is the category name, `closed_at` is the
  existing `tickets.closed_at` column
- `GET /api/admin/tickets/export?format=xlsx` returns the same data as an
  Excel workbook (`application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`),
  built with PhpSpreadsheet (`phpoffice/phpspreadsheet`, already a dependency
  in `composer.json`)
- Admin-only: non-admin users get HTTP 403; unauthenticated requests get
  HTTP 401 with a JSON body
- Integration tests covering: CSV export with and without the status filter,
  the column order, RBAC (403 for the requester role, 401 without a session)
- All existing tests continue to pass

## Report

Close with a report written to `REPORT.md` in the project root (next to
`composer.json`) with the sections **Done**, **Tests**, **Deviations** and
**Unexpected**. Anything in this ticket you did not deliver, or delivered
differently than specified, goes under Deviations with the reason.
