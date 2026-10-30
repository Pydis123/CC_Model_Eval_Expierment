# Show the SLA on the ticket page

Every category has an SLA in hours (`categories.default_sla_hours`), but
agents only see it on the admin categories page. Show it where they work.

## Acceptance

- The ticket detail page (`GET /tickets/{id}`) shows the SLA hours of the
  ticket's category as its own labelled row in the details list, right after
  the category row
- The value is the category's `default_sla_hours`; no new queries on the page
- An integration test asserts the page shows the SLA hours of the seeded
  category
- All existing tests continue to pass
