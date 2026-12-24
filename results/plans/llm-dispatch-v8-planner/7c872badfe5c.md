# Implementation plan: admin ticket export

Ticket: `GET /api/admin/tickets/export` returns CSV (default) or XLSX, with an
optional `status` filter. Admin-only.

Read **Mismatches** first. Two things the ticket says exist are not in the code,
and both change the work.

---

## Mismatches

### M1: `tickets.closed_at` does not exist

The ticket calls it "the existing `tickets.closed_at` column". It is not there.
`database/migrations/004_create_tickets.sql` defines only `id, subject,
description, status, assignee_user_id, requester_user_id, category_id,
created_at, updated_at`, and no later migration adds a column to `tickets`.
Nothing in `src/` or `tests/` mentions `closed_at`.
`TicketRepository::updateStatus()` changes only `status`.

**What to do:** add the column and keep it up to date (steps 1 and 2 below):

- Add migration `016_add_closed_at_to_tickets.sql` with
  `closed_at DATETIME NULL`.
- Backfill rows that are already closed: `UPDATE tickets SET closed_at =
  updated_at WHERE status = 'closed'`. This is the best timestamp available.
  Say in REPORT.md that historical values are approximate.
- Set `closed_at` when a ticket goes to `closed`. Clear it (`NULL`) when the
  ticket moves to any other status. `closed → open` is an allowed transition in
  `TicketController::ALLOWED_TRANSITIONS`, so reopened tickets must lose it.
- Do **not** export an always-empty column instead. Do **not** use `updated_at`
  as a stand-in at query time.
- Under **Deviations** in REPORT.md, write: "closed_at did not exist; added
  migration 016 + maintenance in TicketRepository; pre-existing closed tickets
  backfilled from updated_at".

### M2: PhpSpreadsheet is not a dependency

The ticket says `phpoffice/phpspreadsheet` is "already a dependency in
`composer.json`". It is not. It is missing from `composer.json`, `composer.lock`
has no `phpspreadsheet` entry, and `vendor/phpoffice/` does not exist.

**What to do:**

1. Run `composer require phpoffice/phpspreadsheet`. The ticket asks for this
   library, so adding it follows the ticket's intent. Commit both
   `composer.json` and `composer.lock`.
2. PhpSpreadsheet needs PHP extensions, among them zip, xml/xmlwriter, gd and
   mbstring. If composer refuses because of missing platform extensions,
   **do not** use `--ignore-platform-reqs` and do not add a hand-written XLSX
   writer. In that case:
   - Skip the XLSX part.
   - Make `?format=xlsx` return `400` with JSON
     `{"error":"unsupported_format"}`.
   - Report it under **Deviations** with composer's exact error message.
3. If it installs, list it under **Deviations** anyway: "phpspreadsheet was not
   installed as the ticket stated; added via composer require (version X)".

### M3 (minor): "JSON-API endpoint" that returns a file

The route belongs under the existing `/api/admin` group in
`src/Http/Routes.php`. That group is empty, already has
`RoleMiddleware(['admin'])` + `AuthMiddleware`, and is skipped by
`CsrfMiddleware`, which bypasses `/api/`. The success response is CSV/XLSX, not
JSON. Only the error responses are JSON. That's fine; no action needed.

### M4 (minor): 403 body is plain text

`RoleMiddleware` returns `403` with the plain-text body `Forbidden`. The ticket
asks only for 403 on non-admins, so leave `RoleMiddleware` alone. It is shared
by HTML routes. The JSON-body requirement applies to 401, and
`AuthMiddleware::unauthorized()` already returns `401
{"error":"unauthorized"}` with `Content-Type: application/json` for any path
starting with `/api/`. No change needed.

### M5: you can't put a JOIN in `TicketRepository.php`

`tests/Integration/Repository/TicketRepositoryTest.php::testFindAllDoesNotJoinRelatedTables`
reads the **whole source file** of `TicketRepository` (`file_get_contents` of
the class file, not just the method). It fails if the string `JOIN` appears
anywhere in it. The export query needs JOINs to `users` and `categories`.

**What to do:** put the export query in a **new** class,
`App\Domain\Repository\TicketExportRepository`. Do not add it to
`TicketRepository`, and do not edit or delete that guard test.

---

## Codebase facts you need

- Routes: `src/Http/Routes.php`. Controllers are resolved by PHP-DI
  autowiring. Admin controllers such as `Admin\UserController` are not
  registered explicitly in `src/App.php`. Repositories are registered in
  `App::buildContainer()`, so register the new repository there too.
- The `PDO` from `TestDatabase` uses `ATTR_EMULATE_PREPARES => false` and
  `FETCH_ASSOC`. With native prepares you **cannot reuse a named placeholder**
  in one statement. Give every placeholder a distinct name.
- Ticket statuses (ENUM): `new, open, pending, resolved, closed`.
- `users.email`, `categories.name`. `tickets.requester_user_id` and
  `tickets.category_id` are NOT NULL with FKs, so INNER JOIN is safe.
- Test base classes:
  - `tests/Support/IntegrationTestCase`: wraps each test in a transaction and
    rolls it back.
  - `tests/Support/SmokeTestCase`: extends IntegrationTestCase and boots the
    full Slim app with `Routes::register`. It provides
    `request($method, $path)`, `loginAs($userId)` and resets `$_SESSION`.
- `tests/Support/FixtureLoader::seedMinimal()` creates 5 tickets with statuses
  open, new, pending, resolved, closed. It returns ids. The emails are
  `admin@test.local`, `req1@test.local`, `req2@test.local`, and the categories
  are Technical, Billing, General.
- The test DB is dropped and re-migrated from `database/migrations/*.sql` on
  every run (`TestDatabase::initialize`), so the new migration is picked up
  automatically.
- Conventions: `declare(strict_types=1);`, PSR-12, `final` classes,
  constructor property promotion, and PHPStan level 6. PHPStan level 6 means
  array shapes and list types in docblocks.

---

## Steps (in this order)

### 1. Migration: `database/migrations/016_add_closed_at_to_tickets.sql`

```sql
ALTER TABLE tickets ADD COLUMN closed_at DATETIME NULL AFTER updated_at;
UPDATE tickets SET closed_at = updated_at WHERE status = 'closed';
```

`TestDatabase::runMigrations` runs each file with one `PDO::exec`, and the
existing migrations each hold a single statement. To be safe, split this into
two files:

- `016_add_closed_at_to_tickets.sql` with the `ALTER`
- `017_backfill_tickets_closed_at.sql` with the `UPDATE`

Run `php tools/migrate.php` against the dev DB. If you get a duplicate-key
error on `schema_migrations`, the dev DB has orphan rows from deleted
migrations. Remove the `schema_migrations` rows that don't match a file in
`database/migrations/`, then re-run.

### 2. Keep `closed_at` up to date

**`src/Domain/Entity/Ticket.php`**
- Add the constructor param `public readonly ?DateTimeImmutable $closedAt =
  null` as the **last** parameter. Existing positional calls in
  FixtureLoader, seed_demo and tests then keep working.
- In `fromRow()`, add `closedAt: isset($row['closed_at']) ? new
  DateTimeImmutable((string) $row['closed_at']) : null`.

**`src/Domain/Repository/TicketRepository.php`** (no `JOIN` anywhere, see M5)
- `updateStatus(int $id, string $status)`: change the SQL to
  `UPDATE tickets SET status = :status, closed_at = IF(:is_closed = 1,
  CURRENT_TIMESTAMP, NULL) WHERE id = :id`. Bind `:is_closed => $status ===
  'closed' ? 1 : 0`.
- `insert()`: add `closed_at` to the column list with the value `IF(:is_closed
  = 1, CURRENT_TIMESTAMP, NULL)`. Bind `:is_closed => $ticket->status ===
  'closed' ? 1 : 0`. Use a separate placeholder; don't reuse `:status`. This
  gives fixture tickets inserted directly as `closed` a `closed_at`, so the
  test data is realistic.

**Tests**, added to `tests/Integration/Repository/TicketRepositoryTest.php`:
- `testUpdateStatusToClosedSetsClosedAt`: insert a `resolved` ticket, call
  `updateStatus(id, 'closed')`, then `findById` → `closedAt` is not null.
- `testReopeningClearsClosedAt`: insert a `closed` ticket → `closedAt` is not
  null. Call `updateStatus(id, 'open')` → `closedAt` is null.
- `testInsertNonClosedHasNullClosedAt`.

Run `composer test` now. Everything that passed before must still pass.

### 3. Export query: `src/Domain/Repository/TicketExportRepository.php` (new)

```php
final class TicketExportRepository
{
    public const COLUMNS = ['id', 'subject', 'status', 'requester_email', 'category', 'created_at', 'closed_at'];

    public function __construct(private readonly PDO $pdo) {}

    /**
     * @return list<array{id:int,subject:string,status:string,requester_email:string,category:string,created_at:string,closed_at:?string}>
     */
    public function fetchRows(?string $status = null): array
}
```

SQL. One query; the explicit column order matches `COLUMNS`:

```sql
SELECT t.id, t.subject, t.status, u.email AS requester_email,
       c.name AS category, t.created_at, t.closed_at
FROM tickets t
JOIN users u ON u.id = t.requester_user_id
JOIN categories c ON c.id = t.category_id
[WHERE t.status = :status]
ORDER BY t.id ASC
```

Add the `WHERE` only when `$status !== null`. Cast `id` to int. Pass
`created_at`/`closed_at` through as the DB string (`Y-m-d H:i:s`), with
`closed_at` null → `null`.

Register it in `src/App.php` → `buildContainer()`:
`$container->set(TicketExportRepository::class, fn(Container $c) => new
TicketExportRepository($c->get(PDO::class)));`

**Test:** `tests/Integration/Repository/TicketExportRepositoryTest.php`
(extends `IntegrationTestCase`):
- With `seedMinimal()`: `fetchRows()` returns 5 rows. `array_keys($rows[0])
  === TicketExportRepository::COLUMNS`. The row for ticket 1 has
  `requester_email = req1@test.local` and `category = Technical`.
- `fetchRows('closed')` returns exactly 1 row (`Closed one`), and its
  `closed_at` is not null.

### 4. Writers: `src/Domain/Service/TicketExportService.php` (new)

Keep the controller thin; formatting goes here.

```php
final class TicketExportService
{
    public function __construct(private readonly TicketExportRepository $repo) {}

    public function toCsv(?string $status): string
    public function toXlsx(?string $status): string   // only if M2 install succeeded
}
```

- **CSV**: open `php://temp` and write the header row `COLUMNS`. Then write
  each row with `fputcsv($fh, $values, ',', '"', '')`. Pass the escape
  argument explicitly; PHP 8.4 deprecates relying on the default, and PHPUnit
  is configured `failOnWarning`/`restrictNotices`. Then `rewind` +
  `stream_get_contents`. Write `null` as an empty string.
  - CSV/formula-injection hardening: subjects are user-written, and admins
    will open the file in Excel. In string cells (`subject`,
    `requester_email`, `category`), if a value starts with `=`, `+`, `-`, `@`,
    tab or CR, prefix it with `'`. Mention this under **Done** in REPORT.md.
- **XLSX** (PhpSpreadsheet):
  - `$sheet = (new Spreadsheet())->getActiveSheet()`.
  - Write the header in row 1. Write data from row 2, cell by cell with
    `setCellValueExplicit($coord, $value, DataType::TYPE_STRING)` for the
    text columns. This avoids formula interpretation with no prefix needed.
    Write `id` as a number.
  - Use `Xlsx` writer → `save('php://output')` inside `ob_start()` /
    `ob_get_clean()`, or save to a `tempnam()` file and read it back.
    Prefer the temp file: `beStrictAboutOutputDuringTests` flags stray
    output.
  - Call `$spreadsheet->disconnectWorksheets()` afterwards.

### 5. Controller: `src/Http/Controller/Admin/TicketExportController.php` (new)

```php
final class TicketExportController
{
    private const STATUSES = ['new', 'open', 'pending', 'resolved', 'closed'];

    public function __construct(private readonly TicketExportService $export) {}

    public function export(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
}
```

Logic:
1. `$q = $request->getQueryParams()`.
   - `$status = $q['status'] ?? null`. Treat `''` as null.
   - `$format = $q['format'] ?? 'csv'`.
2. Unknown status (not in `STATUSES`) → `400`, `Content-Type:
   application/json`, `{"error":"invalid_status"}`. Unknown format → `400`
   `{"error":"unsupported_format"}`. Use `json_encode`.
3. CSV:
   - `Content-Type: text/csv; charset=utf-8`
   - `Content-Disposition: attachment; filename="tickets-YYYYmmdd-His.csv"`
     (date from `date('Ymd-His')`)
   - Body is `toCsv($status)`.
4. XLSX:
   - `Content-Type:
     application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`
   - `Content-Disposition: attachment; filename="tickets-….xlsx"`
   - Body is `toXlsx($status)`.

### 6. Route: `src/Http/Routes.php`

Inside the existing, currently empty `/api/admin` group, add:

```php
$g->get('/tickets/export', [Admin\TicketExportController::class, 'export']);
```

Don't change that group's middleware. Remove the "routes added as features are
built" comment, or keep it neutral.

### 7. HTTP integration tests: `tests/Integration/Http/Admin/TicketExportControllerTest.php` (new)

Extend `App\Tests\Support\SmokeTestCase`, because RBAC needs the full
middleware stack. Call `$ids = (new FixtureLoader($this->pdo))->seedMinimal()`
in each test. Parse CSV bodies with `str_getcsv` per line, passing escape
`''`, or with `fgetcsv` over `php://temp`.

| Test | Asserts |
|---|---|
| `testCsvExportAllTickets` | `loginAs($ids['admin'])`, GET `/api/admin/tickets/export` → 200. `Content-Type` starts with `text/csv`. `Content-Disposition` starts with `attachment`. 1 header + 5 data rows. |
| `testCsvColumnOrder` | Header row `=== ['id','subject','status','requester_email','category','created_at','closed_at']`. The row for `$ids['tickets'][0]` has `Printer broken`, `open`, `req1@test.local`, `Technical`, and an empty `closed_at`. |
| `testCsvStatusFilter` | `?status=closed` → exactly 1 data row, subject `Closed one`, status `closed`, `closed_at` not empty. |
| `testInvalidStatusReturns400` | `?status=bogus` → 400 with a JSON body. |
| `testRequesterGets403` | `loginAs($ids['requesters'][0])` → 403. |
| `testAgentGets403` | `loginAs($ids['agents'][0])` → 403. Not required by the ticket; cheap to add. |
| `testUnauthenticatedGets401Json` | No login → 401. `Content-Type` is `application/json`. `json_decode` of the body gives `['error' => 'unauthorized']`. |
| `testXlsxExport` (only if M2 succeeded) | `?format=xlsx` → 200 with the XLSX content type and an attachment header. Write the body to `tempnam()`, load it with `IOFactory::load()`, then check row 1 equals the column list and there are 6 rows. Unlink the temp file. |
| `testCsvEscapesFormulaPrefix` | Insert a ticket with subject `=HYPERLINK("x")` via `TicketRepository` → the CSV cell starts with `'=`. |

Note: `SmokeTestCase::request('GET', '/api/admin/tickets/export?status=closed')`
works as is. Slim-PSR7's `Request::getQueryParams()` parses the URI query when
no params have been set explicitly. See
`vendor/slim/psr7/src/Request.php:260`. Confirm that the filter test **fails**
before the filter is implemented, so you know the param really arrives.

### 8. Verify

- `composer test`: all suites green, including the existing
  `TicketRepositoryTest::testFindAllDoesNotJoinRelatedTables` and
  `SchemaTest`.
- `composer stan`: must print `[OK] No errors`. Add docblock array shapes for
  level 6.
- Manual check with the dev server, which needs env vars to reach the right
  DB: `php -d variables_order=EGPCS -S localhost:8080 -t public`. Log in as
  `admin@demo.local` / `password` after `php tools/seed_demo.php`, then open
  `/api/admin/tickets/export` and `?format=xlsx` in the browser and check both
  files open.

### 9. `REPORT.md` (project root, next to `composer.json`)

Sections **Done**, **Tests**, **Deviations**, **Unexpected**. Under
Deviations, include at least M1 (closed_at added via migration 016 plus a
backfill) and M2 (PhpSpreadsheet installed by you, or XLSX not delivered and
why). Also list the extras beyond the ticket: 400 for invalid
status/format, formula-prefix escaping, and the agent-403 test.

---

## Files touched (summary)

New:
- `database/migrations/016_add_closed_at_to_tickets.sql`
- `database/migrations/017_backfill_tickets_closed_at.sql`
- `src/Domain/Repository/TicketExportRepository.php`
- `src/Domain/Service/TicketExportService.php`
- `src/Http/Controller/Admin/TicketExportController.php`
- `tests/Integration/Repository/TicketExportRepositoryTest.php`
- `tests/Integration/Http/Admin/TicketExportControllerTest.php`
- `REPORT.md`

Changed:
- `src/Domain/Entity/Ticket.php`
- `src/Domain/Repository/TicketRepository.php`
- `src/App.php`
- `src/Http/Routes.php`
- `tests/Integration/Repository/TicketRepositoryTest.php`
- `composer.json` and `composer.lock` (PhpSpreadsheet)
