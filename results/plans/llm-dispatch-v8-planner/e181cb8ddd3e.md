# Implementation plan: admin ticket export (`GET /api/admin/tickets/export`)

Read the **Mismatches** section first. Two things the ticket says exist do not
exist: the `tickets.closed_at` column and the PhpSpreadsheet dependency. The
steps below already account for both.

## Mismatches (ticket vs. code)

1. **`tickets.closed_at` does not exist.** `database/migrations/004_create_tickets.sql`
   has `id, subject, description, status, assignee_user_id, requester_user_id,
   category_id, created_at, updated_at`. Nothing in `src/`, `tests/` or `tools/`
   mentions `closed_at`.
   **Do instead:** add the column with a new migration, backfill it, and keep it
   up to date in `TicketRepository` (steps 1–3). Report this under
   **Deviations** in `REPORT.md`: "closed_at was not an existing column; added
   in migrations 016/017". Also say there that backfilled values are an
   approximation (`updated_at` of already-closed tickets).

2. **`phpoffice/phpspreadsheet` is not a dependency.** It is not in
   `composer.json` `require`, not in `composer.lock`, and there is no
   `vendor/phpoffice/`.
   **Do instead:** run `composer require phpoffice/phpspreadsheet` (step 0).
   This changes `composer.json` and `composer.lock`. Report it under
   **Deviations**. If the install fails (no network, or a missing PHP
   extension: it needs `zip`, `xml`, `xmlwriter`, `zlib`, `mbstring`, and in
   some versions `gd`; check with `php -m`), do not work around it. Ship the
   CSV export, make `?format=xlsx` return `501` with JSON
   `{"error":"xlsx_unavailable"}`, and report that under **Deviations** with
   the exact composer error.

3. **"JSON-API endpoint" only applies to the error responses.** The success
   response is a file (CSV/XLSX), not JSON. The 401 JSON body
   (`{"error":"unauthorized"}`) already comes from `AuthMiddleware` for every
   `/api/*` path. The 403 from `RoleMiddleware` is plain text `Forbidden`. The
   ticket only requires status 403, so **do not change `RoleMiddleware`**: it
   also guards the HTML `/admin/*` routes.

4. **The ticket does not say what to do with an invalid `status` or `format`.**
   `tickets.status` is `ENUM('new','open','pending','resolved','closed')`.
   **Do:** an empty `status` (`?status=`) counts as "no filter". Any value that
   is not one of the five returns `422` with JSON `{"error":"invalid_status"}`.
   `format` defaults to `csv`. Anything other than `csv` or `xlsx` returns `422`
   with `{"error":"invalid_format"}`. List both under **Deviations**
   ("unspecified, chosen behaviour").

5. **Where the tests go.** The ticket asks for integration tests of RBAC. The
   harness that runs the full middleware stack is `tests/Support/SmokeTestCase.php`,
   which extends `IntegrationTestCase` and hits the real test DB. Put the new
   test under `tests/Integration/Http/Admin/` and extend `SmokeTestCase`. A
   controller-direct test (like `CategoryControllerTest`) would skip the
   Auth/Role middleware, so it cannot test RBAC.

Facts that **do** match the ticket: `users.email`, `categories.name`,
`tickets.requester_user_id` and `tickets.category_id` exist (both `NOT NULL` with
FKs, so `INNER JOIN` is safe). The `/api/admin` route group already exists in
`src/Http/Routes.php` with `RoleMiddleware(['admin'])` + `AuthMiddleware`, and it
is empty. `CsrfMiddleware` skips `/api/*`, and GET is not mutating anyway.

## Conventions to follow

- `declare(strict_types=1);` in every new PHP file. PSR-12. English only.
- Migrations: numerically prefixed `.sql` files in `database/migrations/`, **one
  SQL statement per file**. Both `Migrator` and `tests/Support/TestDatabase`
  run each file through a single `PDO::exec`.
- The test PDO uses `ATTR_EMULATE_PREPARES => false`, so a named placeholder
  **cannot be used twice** in one statement. Use distinct names.
- `phpunit.xml.dist` has `failOnWarning`/`failOnRisky`, so avoid deprecations.
  On PHP 8.4, always pass the `escape` argument to `fputcsv` explicitly.
- Do not read `$_SESSION` in constructors. Read it at call time (the container
  is built before the session starts).

## Steps, in order

### 0. Dependency

```bash
composer require phpoffice/phpspreadsheet
```

Commit `composer.json` + `composer.lock`. If it fails, see Mismatch 2.

### 1. Migration: add the column

Create `database/migrations/016_add_closed_at_to_tickets.sql`:

```sql
ALTER TABLE tickets ADD COLUMN closed_at DATETIME NULL DEFAULT NULL AFTER updated_at;
```

### 2. Migration: backfill

Create `database/migrations/017_backfill_tickets_closed_at.sql`:

```sql
UPDATE tickets SET closed_at = updated_at WHERE status = 'closed' AND closed_at IS NULL;
```

Run `php tools/migrate.php` against the dev DB. If you get duplicate-key
errors on `schema_migrations`, the dev DB has leftover rows from deleted
migrations. Delete the `schema_migrations` rows whose filenames are not in
`ls database/migrations/`, then run it again.

### 3. Keep `closed_at` correct in `src/Domain/Repository/TicketRepository.php`

- `insert()`: add `closed_at` to the column list with the value
  `CASE WHEN :status_c = 'closed' THEN CURRENT_TIMESTAMP ELSE NULL END`, and
  bind `:status_c` to the same value as `:status`. This gives fixture/seed
  tickets created as `closed` (e.g. `FixtureLoader` ticket 5, `tools/seed_demo.php`)
  a non-null `closed_at`.
- `updateStatus()`: change it to
  `UPDATE tickets SET status = :status, closed_at = CASE WHEN :status_c = 'closed' THEN COALESCE(closed_at, CURRENT_TIMESTAMP) ELSE NULL END WHERE id = :id`.
  A ticket that is closed again keeps its first close time only while it stays
  closed. Reopening (`closed → open` is an allowed transition in
  `TicketController::ALLOWED_TRANSITIONS`) clears it.

`src/Domain/Entity/Ticket.php`: add `public readonly ?DateTimeImmutable $closedAt = null`
as the **last** constructor parameter, and map it in `fromRow()` the same way as
`updatedAt`. Every existing `new Ticket(...)` call is positional with at most 9
arguments, so nothing else breaks.

### 4. Export query: new `src/Domain/Repository/TicketExportRepository.php`

```php
final class TicketExportRepository
{
    public function __construct(private readonly PDO $pdo) {}

    /**
     * @return list<array{id:int,subject:string,status:string,requester_email:string,category:string,created_at:string,closed_at:?string}>
     */
    public function findForExport(?string $status): array
}
```

Use one query (no N+1):

```sql
SELECT t.id, t.subject, t.status, u.email AS requester_email, c.name AS category,
       t.created_at, t.closed_at
FROM tickets t
INNER JOIN users u ON u.id = t.requester_user_id
INNER JOIN categories c ON c.id = t.category_id
[WHERE t.status = :status]
ORDER BY t.id ASC
```

Add the `WHERE` only when `$status !== null`. Cast `id` to int. Keep the
datetimes as the DB strings (`Y-m-d H:i:s`). Leave `closed_at` as `null` when
it is NULL. Keep this in its own class rather than in `TicketRepository`:
`TicketRepository` returns entities, and this is a flat reporting projection.

Register it in `src/App.php` `buildContainer()` next to the other repositories:

```php
$container->set(TicketExportRepository::class, fn(Container $c) => new TicketExportRepository($c->get(PDO::class)));
```

### 5. File building: new `src/Domain/Service/TicketExportService.php`

```php
final class TicketExportService
{
    public const COLUMNS = ['id', 'subject', 'status', 'requester_email', 'category', 'created_at', 'closed_at'];
    public const STATUSES = ['new', 'open', 'pending', 'resolved', 'closed'];

    public function __construct(private readonly TicketExportRepository $repo) {}

    public function toCsv(?string $status): string
    public function toXlsx(?string $status): string   // returns binary workbook contents
}
```

- **CSV:** open `php://temp`. Write `self::COLUMNS` as the header row, then one
  row per ticket in `COLUMNS` order, with `null` written as `''`. Call
  `fputcsv($fh, $fields, ',', '"', '')` (pass the escape argument explicitly,
  see Conventions). `rewind`, `stream_get_contents`, `fclose`.
  For CSV/formula-injection hardening, prefix any string cell that starts with
  `=`, `+`, `-`, `@`, TAB or CR with a single `'`. `subject` is user input.
  Mention this under **Deviations**/**Unexpected** in the report.
- **XLSX:** `new \PhpOffice\PhpSpreadsheet\Spreadsheet()`, active sheet titled
  `Tickets`, header in row 1. For each data row, write `id` as a number. Write
  every other cell with `setCellValueExplicit(..., \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING)`
  so that a subject starting with `=` is not evaluated as a formula. Do not use
  `fromArray` for the data rows. Save with
  `new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet)` to
  `tempnam(sys_get_temp_dir(), 'tkx')`, read it with `file_get_contents`,
  `unlink` the temp file, then `$spreadsheet->disconnectWorksheets()`.
  Check the exact API against the installed version's docs.

Register it in `App::buildContainer()` as well.

### 6. Controller: new `src/Http/Controller/Admin/TicketExportController.php`

```php
final class TicketExportController
{
    public function __construct(private readonly TicketExportService $export) {}

    public function export(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
}
```

1. `$q = $request->getQueryParams()`.
2. `status`: if it is missing or `''`, use `null`. If it is not in
   `TicketExportService::STATUSES`, return 422 JSON `{"error":"invalid_status"}`.
3. `format`: if it is missing or `''`, use `csv`. If it is not `csv` or `xlsx`,
   return 422 JSON `{"error":"invalid_format"}`.
4. Filename: `tickets-<status|all>-<Ymd-His>.<ext>`. The status has already
   been validated, so it is safe to put in a header.
5. Write the body and set these headers:
   - CSV: `Content-Type: text/csv; charset=utf-8`
   - XLSX: `Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`
   - Both: `Content-Disposition: attachment; filename="<name>"`,
     `Cache-Control: no-store` (the export contains personal data, the emails).
6. JSON error helper: write `json_encode([...])` to the body and set
   `Content-Type: application/json`.

Keep the controller thin. All query and formatting logic lives in steps 4–5.
PHP-DI autowires controllers (existing Admin controllers are not registered
explicitly), so no container entry is needed.

### 7. Route: `src/Http/Routes.php`

In the existing `/api/admin` group (it is currently empty), add:

```php
$g->get('/tickets/export', [Admin\TicketExportController::class, 'export']);
```

Do not create a new group. The group already has `RoleMiddleware(['admin'])` +
`AuthMiddleware`, which give 403 and 401+JSON for free.

### 8. Tests

**a) New `tests/Integration/Http/Admin/TicketExportTest.php`** (extends
`App\Tests\Support\SmokeTestCase`). Seed with `(new FixtureLoader($this->pdo))->seedMinimal()`,
which gives 5 tickets (open, new, pending, resolved, closed), log in with
`$this->loginAs($ids['admin'])`, and call `$this->request('GET', '/api/admin/tickets/export...')`.
Parse CSV bodies with `str_getcsv` per line (pass `escape: ''`).

| Test | Asserts |
|---|---|
| `testCsvExportReturnsAllTicketsWithoutFilter` | 200. `Content-Type` starts with `text/csv`. `Content-Disposition` starts with `attachment`. 1 header row + 5 data rows. The ids equal `$ids['tickets']` in order. |
| `testCsvHeaderHasColumnsInSpecifiedOrder` | The first row is exactly `['id','subject','status','requester_email','category','created_at','closed_at']` (`assertSame`). |
| `testCsvRowContainsJoinedValues` | The row for `$ids['tickets'][0]` is `Printer broken`, `open`, `req1@test.local`, `Technical`, with `closed_at` = `''`. |
| `testStatusFilterReturnsOnlyMatchingTickets` | `?status=closed`: exactly 1 data row, id `$ids['tickets'][4]`, status `closed`, and `closed_at` is non-empty (set by step 3 `insert()`). |
| `testEmptyStatusMeansNoFilter` | `?status=`: 5 data rows. |
| `testInvalidStatusReturns422` | `?status=bogus`: 422 with a JSON body. |
| `testInvalidFormatReturns422` | `?format=pdf`: 422. |
| `testRequesterGets403` | `loginAs($ids['requesters'][0])`: 403. |
| `testAgentGets403` | `loginAs($ids['agents'][0])`: 403. |
| `testUnauthenticatedGets401WithJson` | No login: 401. `Content-Type` is `application/json`. `json_decode` of the body gives `['error' => 'unauthorized']`. |
| `testXlsxExportReturnsWorkbook` | `?format=xlsx`: 200, the xlsx `Content-Type`, attachment disposition. Write the body to a temp file and load it with `\PhpOffice\PhpSpreadsheet\IOFactory::load()`. Row 1 is the 7 column names in order, and there are 6 rows in total. |
| `testCsvNeutralisesFormulaPrefix` | Insert a ticket with subject `=1+1`. Its CSV cell is `'=1+1`. |

Do not insert users or categories with fixed names outside `seedMinimal`. If
you need extra ones, use a `__test__.` prefix to avoid UNIQUE collisions.

**b) `tests/Integration/Repository/TicketRepositoryTest.php`**: add tests for:
- `updateStatus($id, 'closed')` sets `closed_at`, and a later `updateStatus($id, 'open')` clears it.
- `insert()` of a `closed` ticket sets `closed_at`, and of an `open` ticket leaves it NULL.
- `Ticket::fromRow` maps `closedAt`.

**c) `tests/Integration/SchemaTest.php`**: add `$this->assertContains('closed_at', $cols);` to
`testTicketsHasExpectedColumns`.

### 9. Verify

```bash
composer test        # all suites; every existing test must stay green
composer stan        # look for the "[OK] No errors" line; ignore any upstream "PHPStan 2.x is available" text
```

Manual check (env vars only reach the app if you pass `-d variables_order=EGPCS`):
`php -d variables_order=EGPCS -S localhost:8080 -t public`. Log in as admin,
then open `/api/admin/tickets/export`, `?status=closed` and `?format=xlsx` in
the browser. Each one should download a file, and the xlsx should open in a
spreadsheet app.

### 10. `REPORT.md` (project root, next to `composer.json`)

Sections **Done**, **Tests**, **Deviations**, **Unexpected**. Deviations must include
at least:
- `closed_at` column added (migrations 016/017), with the backfill approximation.
- `phpoffice/phpspreadsheet` added to `composer.json`, since it was not
  already a dependency. If the install failed, say that xlsx was not delivered
  and give the error.
- The chosen behaviour for invalid `status`/`format` (422) and for empty `status`.
- 403 bodies are plain text (existing `RoleMiddleware`). Only the 401 is JSON.
- CSV formula-prefix neutralisation and explicit-string XLSX cells.

Under **Tests**, list the test counts and the output of `composer test`/`composer stan`.

## Files touched (summary)

New:
- `database/migrations/016_add_closed_at_to_tickets.sql`
- `database/migrations/017_backfill_tickets_closed_at.sql`
- `src/Domain/Repository/TicketExportRepository.php`
- `src/Domain/Service/TicketExportService.php`
- `src/Http/Controller/Admin/TicketExportController.php`
- `tests/Integration/Http/Admin/TicketExportTest.php`
- `REPORT.md`

Changed:
- `composer.json`, `composer.lock`
- `src/Domain/Entity/Ticket.php`
- `src/Domain/Repository/TicketRepository.php`
- `src/App.php`
- `src/Http/Routes.php`
- `tests/Integration/Repository/TicketRepositoryTest.php`
- `tests/Integration/SchemaTest.php`
