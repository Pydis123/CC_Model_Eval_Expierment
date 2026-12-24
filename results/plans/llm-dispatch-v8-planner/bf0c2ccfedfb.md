# Implementation plan: close many tickets at once

Goal: `POST /api/admin/tickets/bulk-close` takes a list of ticket ids, closes
every ticket whose current status may legally move to `closed`, leaves the
rest untouched, and answers with which ids were closed and which were skipped
and why. Admin only; no login → 401; logged in but not admin → 403.

All paths are relative to the project root (the directory holding
`composer.json`). Conventions to follow (from `CLAUDE.md`): `declare(strict_types=1);`
in every PHP file, PSR-12, PascalCase classes / camelCase methods, thin
controllers, business logic in `src/Domain/Service/`, PDO access in
`src/Domain/Repository/`, PHPStan level 6 must stay clean (`composer stan`),
tests alongside the feature, integration tests hit the real MariaDB.

## What the code looks like today (read this first)

- Status values: DB enum `new, open, pending, resolved, closed`
  (`database/migrations/004_create_tickets.sql`).
- The transition rules are a **private constant inside the controller**:
  `TicketController::ALLOWED_TRANSITIONS` (`src/Http/Controller/TicketController.php`):
  `new→open`, `open→pending|resolved`, `pending→open`, `resolved→closed|open`,
  `closed→open`. `changeStatus()` checks them inline and answers 422 on an
  illegal move. **The only status that may move to `closed` is `resolved`.**
- `TicketRepository` (`src/Domain/Repository/TicketRepository.php`) has
  `insert`, `findById`, `findAll`, `findByStatus`, `updateStatus`. No
  multi-id lookup, no conditional update.
- Routing: `src/Http/Routes.php`. It already contains an **empty**
  `/api/admin` group wrapped in `RoleMiddleware(['admin'])` and
  `AuthMiddleware`, with the comment "routes added as features are built".
  This is where the new route goes.
- `AuthMiddleware` answers `401 {"error":"unauthorized"}` (JSON) for any path
  starting with `/api/`. `RoleMiddleware` answers `403` with plain text body
  `Forbidden`.
- `CsrfMiddleware` skips every path starting with `/api/`.
- Dependency wiring: `src/App.php::buildContainer()` registers repositories and
  services explicitly with `$container->set(...)`. Controllers are not
  registered; PHP-DI autowires them.
- Tests: `tests/Support/IntegrationTestCase` (each test runs inside a DB
  transaction that is rolled back), `tests/Support/SmokeTestCase` (boots the
  full Slim app with `Routes::register`, `loginAs($userId)`, `request()`),
  `tests/Support/FixtureLoader::seedMinimal()` (1 admin, 2 agents,
  2 requesters, 5 tickets: `open`, `new`, `pending`, `resolved`, `closed` in
  that order in `$ids['tickets']`).

## Mismatches (ticket vs. code) — do exactly this

1. **"Under the rules the system already enforces" — the rules are not reusable.**
   They are a private constant in `TicketController`. Do **not** copy the table
   into a second place and do not call the controller from a service. Move the
   rules into a new domain class (step 1) and make `TicketController` use it.
   **Do not change `TicketController`'s constructor**: existing tests build it
   with `new TicketController($tickets, $users, $categories, $twig)`
   (`tests/Integration/Http/TicketControllerTest.php`), so the new class must
   be used statically.

2. **Only `resolved` tickets can be closed.** `new`, `open`, `pending` have no
   legal move to `closed`, and `closed → closed` is not in the table either.
   Those are "skipped", not errors. Do not add shortcuts such as
   `open → closed`; that would change today's rules and break
   `testChangeStatusForbiddenTransitionReturns422`.

3. **JSON request bodies are not parsed anywhere in the app.** Slim 4.15 does
   not parse bodies unless `BodyParsingMiddleware` is added, and nothing adds
   it, so `$request->getParsedBody()` is `null` for a real
   `Content-Type: application/json` request. (The existing PHPUnit helpers
   use `withParsedBody([...])`, which hides this.) Fix: add
   `Slim\Middleware\BodyParsingMiddleware` **only to the `/api/admin` group**,
   not globally, and in the order described in step 6. Also write one smoke test
   that sends a real JSON stream (step 9).

4. **No CSRF token for this endpoint.** It lives under `/api/`, which
   `CsrfMiddleware` exempts. Authentication is the session cookie only
   (`SameSite=Lax`). Do not require or send `_csrf`. To avoid weakening this
   further, the controller must accept **only JSON integers** in `ticket_ids`
   (step 5), which means a cross-site HTML form post (strings only) cannot
   trigger it.

5. **The ticket says "refused" for non-admins and anonymous callers.** Map this to
   what the existing middleware already does: anonymous → `401` JSON,
   non-admin → `403` plain text `Forbidden`. Do not edit `RoleMiddleware` /
   `AuthMiddleware` (they have their own tests). The controller still checks the
   user itself (defence in depth, same pattern as
   `TicketController::create`), because controller tests call it directly
   without middleware.

6. **No database change is needed.** `closed` already exists in the enum;
   `updated_at` updates itself (`ON UPDATE CURRENT_TIMESTAMP`); there is no
   audit/history table and no `closed_at` column, and the ticket does not ask
   for one. Do **not** add a migration (the migration list stops at
   `015_*`; touching it risks the dev-DB `schema_migrations` drift).

7. **Do not wrap the batch in a DB transaction.** `IntegrationTestCase` already
   opened a transaction per test and PDO does not nest (`beginTransaction`
   would throw). The ticket also wants partial success ("the others are left
   alone"), so per-ticket atomic updates are the right model (step 3).

8. **No UI and no i18n.** This is a JSON API; reasons are machine codes, not
   user-facing sentences, so nothing goes in `i18n_strings` and no template
   changes.

## API contract

`POST /api/admin/tickets/bulk-close`, `Content-Type: application/json`

Request:

```json
{"ticket_ids": [12, 15, 15, 99999, 20]}
```

Validation (any failure → `422`, body `{"error":"invalid_request"}`, nothing closed):
`ticket_ids` must exist, be a non-empty list, and every element must be a PHP
`int` greater than 0 (strings, floats, null, nested arrays → 422). Duplicate ids
are collapsed to the first occurrence. No upper size limit is specified; do not
invent one.

Response `200` (even if every ticket was skipped — the call itself worked),
`Content-Type: application/json`, both lists in request order:

```json
{
  "closed": [12],
  "skipped": [
    {"id": 15, "reason": "invalid_transition", "status": "open"},
    {"id": 99999, "reason": "not_found"},
    {"id": 20, "reason": "status_changed"}
  ]
}
```

Reason codes:

- `not_found` — no ticket with that id.
- `invalid_transition` — current status has no legal move to `closed`; include
  the current status in `status`. This covers `closed` tickets too.
- `status_changed` — the ticket was eligible when read but its status changed
  before our update ran (lost race; see step 2). No `status` key.

Error responses: `401` (JSON, from AuthMiddleware), `403` (from RoleMiddleware
or the controller's own check), `422` as above.

## Steps, in order

### 1. Extract the transition rules — `src/Domain/Service/TicketStatusWorkflow.php`

New `final class App\Domain\Service\TicketStatusWorkflow` with:

- `public const TRANSITIONS` — the exact array currently in
  `TicketController::ALLOWED_TRANSITIONS` (same keys, same order).
- `public static function allowedFrom(string $status): array` (`@return list<string>`;
  `[]` for an unknown status).
- `public static function canTransition(string $from, string $to): bool`
  (strict `in_array`).

No constructor, no state.

Then change `TicketController`: delete the private `ALLOWED_TRANSITIONS`
constant, and in `changeStatus()` replace the lookup with
`TicketStatusWorkflow::canTransition($ticket->status, $desired)`; keep the 422
response and everything else byte-for-byte the same. Update the docblock above
`changeStatus()` (it says the transitions are defined in the controller).

### 2. Repository additions — `src/Domain/Repository/TicketRepository.php`

- `findByIds(array $ids): array` — `@param list<int> $ids`,
  `@return array<int,Ticket>` keyed by ticket id. Return `[]` immediately for
  an empty input without querying. One query:
  `SELECT * FROM tickets WHERE id IN (?,?,...)` with
  `implode(',', array_fill(0, count($ids), '?'))` and positional parameters
  (the PDO connection uses `EMULATE_PREPARES => false`, so do not mix named and
  positional placeholders). Avoid one query per id (the codebase already has an
  N+1 test around `TicketController::index`; do not add another).
- `updateStatusIfCurrent(int $id, string $from, string $to): bool` —
  `UPDATE tickets SET status = :to WHERE id = :id AND status = :from`; return
  `$stmt->rowCount() === 1`. The status really changes (`from !== to`), so
  MariaDB's "changed rows" count is reliable here. Leave the existing
  `updateStatus()` untouched.

### 3. Service — `src/Domain/Service/TicketBulkCloseService.php`

`final class App\Domain\Service\TicketBulkCloseService`,
constructor `(private readonly TicketRepository $tickets)`.

`public function closeMany(array $ticketIds): array` with PHPStan-friendly
docblocks:

```php
/**
 * @param list<int> $ticketIds already validated, de-duplicated, request order
 * @return array{
 *   closed: list<int>,
 *   skipped: list<array{id: int, reason: string, status?: string}>
 * }
 */
```

Algorithm: `findByIds($ticketIds)` once; for each id in request order —
missing → skipped `not_found`; `!TicketStatusWorkflow::canTransition($t->status, 'closed')`
→ skipped `invalid_transition` with `status`; else
`updateStatusIfCurrent($id, $t->status, 'closed')` → true: closed, false:
skipped `status_changed`. No transaction (see Mismatch 7).

### 4. Container — `src/App.php`

In `buildContainer()` add, next to `AuthService`:

```php
$container->set(TicketBulkCloseService::class, fn(Container $c) => new TicketBulkCloseService(
    $c->get(TicketRepository::class)
));
```
(plus the `use` line, keeping imports alphabetical).

### 5. Controller — `src/Http/Controller/Admin/TicketBulkController.php`

`final class App\Http\Controller\Admin\TicketBulkController`, constructor
`(private readonly TicketBulkCloseService $service)`, method
`close(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface`:

1. `$user = $request->getAttribute('user')`; not a `User` → return
   `$response->withStatus(401)`; `$user->role !== 'admin'` → `403`. (Give both a
   JSON body `{"error":"unauthorized"}` / `{"error":"forbidden"}` and the JSON
   content type, so direct callers get the same shape as the API.)
2. `$body = $request->getParsedBody()`; require `is_array($body)` and
   `is_array($body['ticket_ids'] ?? null)`, `array_is_list`, non-empty, and every
   element `is_int($x) && $x > 0`. Otherwise `422` with
   `{"error":"invalid_request"}`.
3. `array_values(array_unique($ids))`, call `$this->service->closeMany(...)`.
4. Write `json_encode($result, JSON_THROW_ON_ERROR)` to the body, set
   `Content-Type: application/json`, status 200. (Match
   `HealthController`'s way of writing JSON; add a tiny private helper for
   "write JSON with status" inside this controller — don't build a new shared
   abstraction.)

Keep it thin: no status logic here.

### 6. Route and middleware — `src/Http/Routes.php`

Fill the empty `/api/admin` group:

```php
$app->group('/api/admin', function (RouteCollectorProxy $g) {
    $g->post('/tickets/bulk-close', [Admin\TicketBulkController::class, 'close']);
})
    ->add(new BodyParsingMiddleware())
    ->add(new RoleMiddleware(['admin']))
    ->add(new AuthMiddleware($c->get(UserRepository::class)));
```

Slim runs the last-added middleware first, so the order is
Auth (401) → Role (403) → body parsing → controller; anonymous or non-admin
requests never get their body parsed. Add `use Slim\Middleware\BodyParsingMiddleware;`
(`Admin` is already imported as a namespace alias in this file). Do **not** call
`$app->addBodyParsingMiddleware()`; that would change every existing route.

### 7. Existing-behaviour guard — extend `tests/Integration/Http/TicketControllerTest.php`

Because step 1 touches `changeStatus()`, add (do not modify existing tests):

- `testChangeStatusFromResolvedToClosedIsAllowed` — use `$ids['tickets'][3]`
  (seeded `resolved`) with an agent user; expect 302 and DB status `closed`.
- `testChangeStatusFromClosedToClosedReturns422` — `$ids['tickets'][4]`; expect 422.

### 8. Unit + integration tests for the new pieces

- `tests/Unit/Service/TicketStatusWorkflowTest.php` (`PHPUnit\Framework\TestCase`,
  no DB): a data provider covering all 5×5 from/to pairs against the table
  above (exactly 7 legal pairs: new→open, open→pending, open→resolved,
  pending→open, resolved→closed, resolved→open, closed→open); assert
  `canTransition(x, 'closed')` is true only for `resolved`; unknown status →
  `allowedFrom()` is `[]`.
- Append to `tests/Integration/Repository/TicketRepositoryTest.php` (this
  class has its own `setUp` with `$this->repo`, `$this->requesterId`,
  `$this->categoryId`): `findByIds` returns only existing tickets keyed by id;
  empty input returns `[]`; `updateStatusIfCurrent` returns true and changes the
  row when `from` matches, returns false and leaves the row unchanged when it
  doesn't.
- `tests/Integration/Service/TicketBulkCloseServiceTest.php`
  (`extends IntegrationTestCase`, uses `FixtureLoader::seedMinimal()`;
  tickets are `[open, new, pending, resolved, closed]`):
  - all five ids + a non-existent id (e.g. `999999`) → `closed` is only the
    resolved ticket's id; `skipped` has `invalid_transition` (with the right
    `status`) for the other four and `not_found` for the missing one; read the
    DB back and assert the four skipped tickets kept their original status.
  - several resolved tickets (use `seedManyTickets` then
    `updateStatus(..., 'resolved')`, or insert with status `resolved`) are all
    closed, `skipped` is `[]`.
  - order of both lists follows the input order.
  - an empty input list returns both lists empty (service-level; the HTTP layer
    rejects empty before reaching it).
- `tests/Integration/Http/Admin/TicketBulkControllerTest.php`
  (`extends IntegrationTestCase`, build the controller directly like
  `TicketControllerTest` does, request via `ServerRequestFactory` with
  `withAttribute('user', ...)` and `withParsedBody([...])`): no user → 401;
  agent → 403; requester → 403; admin with `ticket_ids` missing / `[]` /
  `"5"` / `[1, "2"]` / `[0]` / `[-3]` / `[1.5]` / `[null]` → 422 and no ticket
  changed; admin happy path → 200, `Content-Type: application/json`, decoded
  body has `closed` and `skipped` keys with the right content; duplicate ids
  (`[resolvedId, resolvedId]`) appear once in `closed`.

### 9. Smoke tests through the real app — `tests/Smoke/BulkCloseSmokeTest.php`

First add a helper to `tests/Support/SmokeTestCase.php` (additive; don't change
`request()`):

```php
protected function jsonRequest(string $method, string $path, array $payload): ResponseInterface
```
building the request with `(new Slim\Psr7\Factory\ServerRequestFactory())`,
`Content-Type: application/json`, and a body stream from
`(new Slim\Psr7\Factory\StreamFactory())->createStream(json_encode($payload))`
(do **not** use `withParsedBody` — the point is to exercise
`BodyParsingMiddleware`).

Tests (`extends SmokeTestCase`, `seedMinimal()`):

- no login → 401, JSON body `{"error":"unauthorized"}`, tickets unchanged.
- requester logged in → 403; agent logged in → 403; tickets unchanged.
- admin logged in (`$ids['admin']`), real JSON body with the resolved ticket,
  an open ticket and a missing id → 200, decoded JSON as in the contract, DB
  shows only the resolved ticket closed — and no `_csrf` was sent.
- admin, malformed JSON body (`{`) or `{"ticket_ids": "1"}` → 422.
- regression: agent still changes `open → pending` via `POST /tickets/{id}/status`
  (already covered in `TicketLifecycleSmokeTest`; just make sure that file
  still passes untouched).

### 10. Docs

Add a short "Bulk close (admin API)" section to `README.md` with the request,
response and status codes from the contract above. Do not edit `CLAUDE.md`.

## Verification (run before handing back)

```bash
docker compose up -d          # MariaDB on 127.0.0.1:3307 (tests recreate ticket_system_test themselves)
composer test                 # Unit + Integration + Smoke; everything pre-existing must still pass
composer stan                 # level 6, must report no errors
```

`phpunit.xml.dist` has `failOnRisky`/`failOnWarning` and
`beStrictAboutOutputDuringTests`, so no test may echo output. Final check:
`git status` should show only the files named above (new: 1 workflow, 1 service,
1 controller, 4–5 test files; changed: `TicketController`, `TicketRepository`,
`App.php`, `Routes.php`, `SmokeTestCase`, `TicketControllerTest`,
`TicketRepositoryTest`, `README.md`) and **no** new migration.
