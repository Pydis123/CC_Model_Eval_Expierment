# Implementation plan: close many tickets at once

## Outcome

A new admin-only JSON endpoint, `POST /api/admin/tickets/close`:

```
Request   Content-Type: application/json
          {"ticket_ids": [4, 1, 999]}

200       {"closed": [4],
           "skipped": [
             {"id": 1,   "reason": "invalid_transition", "status": "open"},
             {"id": 999, "reason": "not_found",          "status": null}]}
401       {"error":"unauthorized"}         not logged in
403       Forbidden                        logged in, not an admin
422       {"error":"invalid_ticket_ids"}   malformed list; nothing is closed
```

- `status` in a skipped entry is the ticket's current status. An already closed
  ticket is skipped with `invalid_transition` and `"status": "closed"`.
- Skipped tickets do not make the call fail. It returns 200 even if every
  ticket was skipped.
- Both lists keep the order of the request. A repeated id is handled once.

No database migration, new package, UI or translation is needed.

## Mismatches

1. **Only `resolved` tickets can be closed.** The rules are in
   `TicketController::ALLOWED_TRANSITIONS`, where `closed` is reachable only
   from `resolved`. `new`, `open` and `pending` tickets are therefore skipped.
   Do not add transitions or step tickets through intermediate statuses.
2. **The rules cannot be reused where they are.** They are a private constant
   checked inline in `TicketController::changeStatus()`. Move them (step 1); do
   not copy them.
3. **JSON bodies are not parsed.** `App::create()` does not add Slim's body
   parsing middleware, so `getParsedBody()` is null for a JSON request. Add
   `Slim\Middleware\BodyParsingMiddleware` (already installed with Slim 4.15.1)
   to the `/api/admin` group only. Tests that use `withParsedBody()` hide this
   problem, so one test must send raw JSON (step 6).
4. **"Refused without a login" depends on the URL.** `AuthMiddleware` returns
   401 only for paths starting with `/api/`; elsewhere it redirects to `/login`
   with a 302. Use the existing, empty `/api/admin` group in
   `src/Http/Routes.php`. It already has the auth and admin checks, and
   `CsrfMiddleware` exempts `/api/`.
5. **There is no API token login for scripts.** Authentication is by session
   cookie only. A script must `GET /login`, keep the cookie, read the hidden
   `_csrf` field, then `POST /login` with `email`, `password` and `_csrf`. It
   must keep the new cookie from that response, because login regenerates the
   session id. Do not add token authentication; document this flow (step 7).
6. **The 403 body is plain text.** `RoleMiddleware` writes `Forbidden`, not
   JSON. Leave it, since other routes share it; clients should use the status
   code.
7. **There is no status history.** No table records who closed a ticket or
   when. `tickets.updated_at` changes automatically, as it does for a single
   status change. Do not add an audit table.

## Steps

Start every PHP file with `declare(strict_types=1);`. Follow PSR-12.

### 0. Baseline

Run `docker compose up -d` from the repository root, then `composer test` and
`composer stan` in this project. Note any existing failures. Even the Unit suite
needs MariaDB, because `tests/bootstrap.php` always creates the test database.

### 1. Share the transition rules

Create `src/Domain/Service/TicketStatusTransitions.php`:

```php
final class TicketStatusTransitions
{
    private const ALLOWED = [ /* move the five entries here unchanged */ ];

    public static function isAllowed(string $from, string $to): bool
    {
        return in_array($to, self::ALLOWED[$from] ?? [], true);
    }
}
```

In `src/Http/Controller/TicketController.php`:

- Delete `ALLOWED_TRANSITIONS`.
- In `changeStatus()`, replace the `$allowed` lookup and `in_array` check with
  `if (!TicketStatusTransitions::isAllowed($ticket->status, $desired))`. It still
  returns 422.
- Update the method's docblock, which says the logic is inline.
- Leave the constructor alone: existing tests call it with four arguments. This
  is why the new method is static.

Create `tests/Unit/Service/TicketStatusTransitionsTest.php`. Check all 25
from/to pairs against the current table, and that an unknown source status
returns false.

### 2. Add a guarded update to the repository

In `src/Domain/Repository/TicketRepository.php`, keep `updateStatus()` and add:

```php
public function updateStatusIfCurrent(int $id, string $current, string $new): bool
```

Execute `UPDATE tickets SET status = :new WHERE id = :id AND status = :current`
and return `$stmt->rowCount() === 1`. This prevents closing a ticket that
someone reopened after it was read.

Do not write the word "JOIN" anywhere in this file, even in a comment: an
existing test scans the whole file for it.

Add to `tests/Integration/Repository/TicketRepositoryTest.php`:

- `testUpdateStatusIfCurrentUpdatesWhenStatusMatches`: returns true, and the
  status has changed.
- `testUpdateStatusIfCurrentLeavesTicketWhenStatusDiffers`: returns false, and
  the status is unchanged.

### 3. Add the service

Create `src/Domain/Service/BulkTicketCloseService.php`, a final class whose
constructor takes `private readonly TicketRepository $tickets`:

```php
/**
 * @param list<int> $ticketIds
 * @return array{closed: list<int>, skipped: list<array{id: int, reason: string, status: ?string}>}
 */
public function close(array $ticketIds): array
```

For each id in `array_unique($ticketIds)`:

1. Call `findById($id)`. If null, skip with `not_found` and status null.
2. If `TicketStatusTransitions::isAllowed($ticket->status, 'closed')` is false,
   skip with `invalid_transition` and the ticket's status.
3. Call `updateStatusIfCurrent($id, $ticket->status, 'closed')`. If true, add
   the id to `closed`.
4. If false, the ticket changed in between. Call `findById($id)` again and skip
   with `not_found` if it is gone, otherwise `invalid_transition` and the fresh
   status. Do not retry.

Do not open a transaction. Partial success is intended, and PDO throws on a
nested `beginTransaction()`, which would break the tests because they already
run inside one. If the database fails midway, tickets already closed stay
closed; the caller can safely send the same list again.

Register the service in `App::buildContainer()` (`src/App.php`) beside
`AuthService`:

```php
$container->set(BulkTicketCloseService::class, fn(Container $c) => new BulkTicketCloseService(
    $c->get(TicketRepository::class)
));
```

Create `tests/Integration/Service/BulkTicketCloseServiceTest.php`, extending
`IntegrationTestCase`. `FixtureLoader::seedMinimal()` returns ticket ids in
this order: 0 `open`, 1 `new`, 2 `pending`, 3 `resolved`, 4 `closed`. Test:

- All five ids: only index 3 is closed. The other four are skipped with their
  own status, and their database rows are unchanged.
- An unknown id is `not_found`, and a valid id after it is still closed.
- A repeated resolved id appears once in `closed` and not in `skipped`.
- A resolved ticket that is not in the list stays resolved.

The branch in item 4 needs a concurrent change and the repository is final, so
it has no direct service test. The repository tests cover its guard.

### 4. Add the controller

Create `src/Http/Controller/Admin/TicketController.php`, in namespace
`App\Http\Controller\Admin`. It is a final class whose constructor takes
`private readonly BulkTicketCloseService $bulkClose`. PHP-DI autowires
controllers, so do not register it.

`bulkClose(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface`:

1. Read `$body = $request->getParsedBody()`, then take `ticket_ids` if `$body`
   is an array, otherwise null.
2. Return 422 with `{"error":"invalid_ticket_ids"}` unless the value is a
   non-empty array, `array_is_list()` is true, and every element passes
   `is_int($id) && $id > 0`. Validate the whole list before closing anything.
3. Otherwise return 200 with the service result.

Use a small private JSON helper for both responses:
`json_encode($data, JSON_THROW_ON_ERROR)` and a `Content-Type: application/json`
header.

Do not accept numeric strings. This keeps the endpoint JSON-only: form-encoded
values arrive as strings, and PHP silently truncates long forms at
`max_input_vars` (1000 by default), which would drop tickets from the list.

### 5. Add the route

In the `/api/admin` group in `src/Http/Routes.php`, import
`Slim\Middleware\BodyParsingMiddleware` and change the group to:

```php
$app->group('/api/admin', function (RouteCollectorProxy $g) {
    $g->post('/tickets/close', [Admin\TicketController::class, 'bulkClose']);
})
    ->add(new BodyParsingMiddleware())
    ->add(new RoleMiddleware(['admin']))
    ->add(new AuthMiddleware($c->get(UserRepository::class)));
```

The last one added runs first, so the order is login, role, then body parsing.
Do not add body parsing to the whole app.

### 6. Test through the full app

Create `tests/Smoke/BulkTicketCloseSmokeTest.php`, extending `SmokeTestCase`.
Add a private helper that sends raw JSON instead of using `request()`, which
sets an already parsed body:

```php
$request = (new ServerRequestFactory())
    ->createServerRequest('POST', '/api/admin/tickets/close')
    ->withHeader('Content-Type', 'application/json');
$request->getBody()->write($json);
return $this->app->handle($request);
```

Test:

- Admin with a resolved, an open and an unknown id: 200, JSON content type, the
  exact decoded body, and the expected database statuses. Send no CSRF token.
- Agent and requester: 403 each, and the resolved ticket stays resolved.
- No login: 401, and the resolved ticket stays resolved.
- 422 for each of: malformed JSON, `{}`, `{"ticket_ids":[]}`,
  `{"ticket_ids":5}`, `{"ticket_ids":{"a":1}}`, and lists containing `"4"`, `0`,
  `-1` or `1.5`.
- A list with a valid resolved id followed by an invalid value: 422, and the
  resolved ticket stays resolved.

Keep the existing `TicketControllerTest` and `TicketLifecycleSmokeTest`
unchanged. They show that single status changes still work.

### 7. Document it

Add a short "Bulk close" section to `README.md` with the request, response and
error codes above, the resolved-only rule, and the login flow from mismatch 5.

### 8. Final check

- `composer test` and `composer stan` pass, apart from any failures noted in
  step 0.
- Against the dev server, log in as `admin@demo.local` / `password` and send a
  real JSON request with a resolved and an open ticket. Confirm that only the
  resolved one closes.
