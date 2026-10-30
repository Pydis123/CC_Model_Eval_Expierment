# Reopen a ticket

Agents sometimes close or resolve a ticket too early and need to put it
back into work. Add a reopen action.

## Acceptance

- `POST /tickets/{id}/reopen` moves a `resolved` or `closed` ticket back to
  `open` and redirects to the ticket page (HTTP 302)
- A ticket in any other status is not changed and the request gets HTTP 422
- An unknown ticket id gets HTTP 404
- Only agents and admins may reopen a ticket; a requester gets HTTP 403, and
  an unauthenticated request gets HTTP 401
- The ticket detail page shows a "Reopen" button when the ticket is
  `resolved` or `closed` and the viewer is an agent or admin
- Integration tests covering: a successful reopen from `closed`, HTTP 422
  from `open`, HTTP 403 for the requester role, HTTP 404 for an unknown id
- All existing tests continue to pass
