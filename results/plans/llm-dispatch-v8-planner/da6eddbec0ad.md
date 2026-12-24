# Implementation plan: admin ticket export

Audience: a developer who has not read this codebase. Work from the repo root
(next to `composer.json`). Follow the steps in order. CLAUDE.md conventions
apply: `declare(strict_types=1)` in every PHP file, PSR-12, PascalCase classes,
camelCase methods, snake_case tables, English in code.

## Mismatches (ticket vs. code)

I checked every assumption the ticket makes. Two do not hold.

### 1. `tickets.closed_at` does not exist

The ticket calls it "the existing `tickets.closed_at` column". It is not there.
`database/migrations/004_create_tickets.sql` defines only `id, subject,
description, status, assignee_user_id, requester_user_id, category_id,
created_at, updated_at`. Nothing else in `database/migrations/` adds it, and
`closed_at` appears nowhere in `src/`, `tests/` or `tools/`.

What to do:

- Add a migration that creates the column (step 1).
- Backfill it for already-closed tickets.
- Keep it up to date from now on. The ticket needs the export to show a close
  time, and a column that nothing writes would export as empty for every ticket.
  `TicketRepository::updateStatus()` is the only code path that changes status
  (`TicketController::changeStatus` calls it), so maintain `closed_at` there
  and in `insert()` (step 3).
- Report this under **Deviations** in `REPORT.md`: the column was added by this
  change, not pre-existing, and `updateStatus`/`insert` now maintain it.

### 2. `phpoffice/phpspreadsheet` is not a dependency

The ticket says it is "already a dependency in `composer.json`". It is not:

- `composer.json` `require` has only slim/slim, slim/psr7, php-di/php-di,
  twig/twig, slim/twig-view and vlucas/phpdotenv. `require-dev` has phpunit and
  phpstan.
- `composer.lock` has no `phpoffice/phpspreadsheet`.
- `vendor/phpoffice/` does not exist.

What to do:

1. Run `composer require phpoffice/phpspreadsheet`. This updates
   `composer.json` and `composer.lock`. Commit both. `vendor/` is gitignored.
   Let composer pick the version. The project requires PHP `^8.4`, so use a
   release whose constraints allow 8.4. Do not hand-pick one from memory.
2. PhpSpreadsheet needs PHP extensions (at least zip, xml/dom/simplexml,
   mbstring, gd, fileinfo, and others, depending on version). Composer will
   refuse to install if one is missing. Do not use `--ignore-platform-reqs` to
   force it. Install the extension, or take the fallback below.
3. Fallback if composer or network is unavailable, or an extension is missing
   and cannot be installed: deliver the CSV path fully. Make
   `?format=xlsx` return HTTP 501 with the JSON body
   `{"error":"xlsx_unavailable"}`. Write no workbook code and no hand-rolled
   XLSX writer. Record it in `REPORT.md` under Deviations, with the reason and
   the exact composer error. Do not claim xlsx is delivered if it is not.
4. In any case, report under Deviations that the dependency was not already
   present.

I could not check PhpSpreadsheet's current API docs from this session. Before
writing step 4, open the installed package source under
`vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/` and confirm the method
names used below (`Spreadsheet`, `setCellValueExplicit`, `DataType::TYPE_STRING`,
`IOFactory::createWriter`, `save`).

### Confirmed assumptions (no action needed)

- The `/api/admin` route group already exists in `src/Http/Routes.php` (empty
  closure, lines ~71-74). It has `RoleMiddleware(['admin'])` and
  `AuthMiddleware`, with Auth outermost. Unauthenticated requests get 401 with
  the JSON body `{"error":"unauthorized"}` and `Content-Type: application/json`
  (see `AuthMiddleware::unauthorized`, which triggers on paths starting with
  `/api/`). Authenticated non-admins get 403 (body is plain `Forbidden`, see
  `RoleMiddleware`). That is the specified behaviour, so write no auth code.
- `CsrfMiddleware` skips `/api/` paths and only checks mutating methods. This is
  a GET, so CSRF is irrelevant.
- `users.email` and `categories.name` exist. `tickets.requester_user_id` and
  `tickets.category_id` are NOT NULL with FKs (`ON DELETE RESTRICT`), so an
  INNER JOIN never drops tickets.
- `tickets.status` is `ENUM('new','open','pending','resolved','closed')`.
- PHP-DI autowires controllers (e.g. `Admin\UserController` has no container
  entry). New controller and service classes whose constructor dependencies are
  classes already registered in `App::buildContainer()` need no registration.
- PDO is configured with native prepares (`ATTR_EMULATE_PREPARES => false`) and
  `FETCH_ASSOC`. **Consequence: a named placeholder cannot appear twice in one
  SQL string.** Do not write `CASE WHEN :status = ...` and `SET status = :status`
  in the same statement.

## Design decisions the ticket leaves open

Implement these as written and list the ones that add behaviour under
Deviations or Unexpected.

| Case | Behaviour |
|---|---|
| `status` absent or empty string | No filter, export everything |
| `status` not one of the five enum values | 422, JSON `{"error":"invalid_status"}` (otherwise a typo silently yields an empty file) |
| `format` absent or empty | `csv` |
| `format` is `csv` or `xlsx` | as specified |
| any other `format` | 422, JSON `{"error":"invalid_format"}` |
| no tickets match | Valid export containing the header row only |
| ordering | `ORDER BY t.id ASC`, same as the rest of the repository |
| NULL `closed_at` | empty cell/field |
| Date format | The DB `DATETIME` string as is (`Y-m-d H:i:s`), no timezone conversion |
| Formula injection | See "Spreadsheet formula safety" below |

Spreadsheet formula safety: ticket subjects are user-entered and admins open
exports in Excel. Cells beginning with `=`, `+`, `-` or `@` execute as formulas
there.

- XLSX: write every cell with `setCellValueExplicit(..., DataType::TYPE_STRING)`.
  PhpSpreadsheet's plain `setCellValue` treats a string starting with `=` as a
  formula.
- CSV: prefix a cell with a single quote `'` when its first character is `=`,
  `+`, `-`, `@`, tab or carriage return. This alters those values, so note it
  under Deviations. The ticket says "the same data" and this is the one place
  they differ. If you decide not to do it, say so there too.

## Steps (in order)

### Step 1. Migration: `database/migrations/016_add_closed_at_to_tickets.sql`

The last existing migration is `015_seed_i18n_strings_en.sql`. The Migrator and
`tests/Support/TestDatabase.php` both run `*.sql` in sorted filename order, so
`016_` is picked up automatically by `php tools/migrate.php` and the test
bootstrap. Contents:

```sql
ALTER TABLE tickets
    ADD COLUMN closed_at DATETIME NULL DEFAULT NULL AFTER updated_at;

UPDATE tickets
    SET closed_at = updated_at,
        updated_at = updated_at
    WHERE status = 'closed' AND closed_at IS NULL;
```

`updated_at = updated_at` is deliberate. Without it MariaDB's
`ON UPDATE CURRENT_TIMESTAMP` would bump `updated_at` on every closed ticket.
The backfill is an approximation, because the true close time was never
recorded. Say so in `REPORT.md`.

Multi-statement SQL is fine here. `Migrator::run()` uses `PDO::exec`, and
migrations `006` and `014` are already multi-statement.

Dev database: run `php tools/migrate.php`. If it fails with a duplicate key on
`schema_migrations`, the dev DB has orphaned rows from deleted migration files.
Compare `schema_migrations` against `ls database/migrations/` and clean up. Do
not edit old migrations.

### Step 2. Entity: `src/Domain/Entity/Ticket.php`

- Append one constructor parameter after `$updatedAt`:
  `public readonly ?DateTimeImmutable $closedAt = null,`. Appending with a
  default keeps every existing `new Ticket(...)` call (src, tests, FixtureLoader,
  seed_demo) valid.
- In `fromRow()`, add
  `closedAt: isset($row['closed_at']) ? new DateTimeImmutable((string) $row['closed_at']) : null,`.

### Step 3. Repository: `src/Domain/Repository/TicketRepository.php`

Three changes.

**a) Keep `closed_at` correct.**

- `updateStatus(int $id, string $status)`: branch in PHP, with no repeated
  placeholder:
  - If `$status === 'closed'`:
    `UPDATE tickets SET status = :status, closed_at = COALESCE(closed_at, NOW()) WHERE id = :id`
  - Otherwise:
    `UPDATE tickets SET status = :status, closed_at = NULL WHERE id = :id`

  This clears `closed_at` when a closed ticket is reopened (`closed => open` is
  allowed in `TicketController::ALLOWED_TRANSITIONS`).
- `insert()`: tickets are normally inserted as `new`, but `FixtureLoader` and
  the seed script insert `closed` tickets directly. Add `closed_at` to the
  INSERT using the entity value:
  `:closed_at => $ticket->closedAt?->format('Y-m-d H:i:s')`. In addition, when
  `$ticket->status === 'closed'` and `closedAt === null`, use
  `date('Y-m-d H:i:s')` or equivalent so the invariant "closed implies
  `closed_at` set" holds. A small private helper is fine.

  Integration tests freeze `NOW()` per test (`SET TIMESTAMP`, see
  `IntegrationTestCase`/`TestDatabase`). Using SQL `NOW()` in `updateStatus` is
  consistent with that. For `insert()`, either use `NOW()` in SQL via a `CASE`
  on a single placeholder, or the PHP-side value. Pick one and keep it simple.

**b) Add the export query.**

```php
/**
 * @return list<array{id:int|string,subject:string,status:string,requester_email:string,category:string,created_at:string,closed_at:?string}>
 */
public function findForExport(?string $status = null): array
```

SQL (one query, no per-row lookups):

```sql
SELECT t.id, t.subject, t.status, u.email AS requester_email,
       c.name AS category, t.created_at, t.closed_at
FROM tickets t
JOIN users u ON u.id = t.requester_user_id
JOIN categories c ON c.id = t.category_id
[WHERE t.status = :status]
ORDER BY t.id ASC
```

Build the WHERE only when `$status !== null`, and use prepare/execute (never
interpolate). Return `fetchAll()` rows. Select the columns in exactly the
required output order. Do not rely on `SELECT *`.

Do NOT use `findAll()`/`findByStatus()` plus `UserRepository::findById` per row.
`TicketController::index` does that, and it is an N+1 pattern the export must
not copy.

**c)** Keep `findAll`/`findByStatus` unchanged. They select `*`, so they pick up
`closed_at` automatically and `Ticket::fromRow` handles it.

### Step 4. Service: `src/Domain/Service/TicketExportService.php`

CLAUDE.md puts business logic in `src/Domain/Service/`. Keep the controller thin.

```php
final class TicketExportService
{
    public const COLUMNS = ['id','subject','status','requester_email','category','created_at','closed_at'];
    public const STATUSES = ['new','open','pending','resolved','closed'];

    public function __construct(private readonly TicketRepository $tickets) {}

    public function toCsv(?string $status): string;   // full CSV text
    public function toXlsx(?string $status): string;  // binary .xlsx contents
}
```

CSV:

- Build into `php://temp` (`fopen('php://temp', 'r+')`), `fputcsv` the header
  `COLUMNS`, then one row per ticket in the same key order. Read it back with
  `stream_get_contents`.
- **PHP 8.4:** `fputcsv`/`fgetcsv` emit a deprecation unless `$escape` is passed
  explicitly. Call `fputcsv($fh, $row, ',', '"', '')` (empty escape). Without
  this the test run prints deprecations.
- Cast every value to string. `id` may come back as int, and `closed_at` null
  becomes `''`. Apply the formula guard here.
- No BOM. Mention under Unexpected that Excel may mis-detect UTF-8 in the CSV.
  The xlsx format exists for that reason.
- Line endings: `fputcsv` uses `\n`. Leave it.

XLSX (skip if on the fallback path):

- `$spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();` take the active
  sheet, write the header in row 1 and data from row 2. Use
  `setCellValueExplicit($coordinate, $value, DataType::TYPE_STRING)` for every
  cell. `id` as a string is acceptable. If you prefer a numeric `id`, use
  `TYPE_NUMERIC` for that column only.
- Write with `IOFactory::createWriter($spreadsheet, 'Xlsx')`. Saving to a temp
  file is the safe route with PSR-7 responses:
  `$tmp = tempnam(sys_get_temp_dir(), 'export_');`, `$writer->save($tmp)`,
  `$bytes = file_get_contents($tmp)`, then `unlink($tmp)` in a `finally`. Also
  call `$spreadsheet->disconnectWorksheets()` and unset it.
- Return the bytes. Fail loudly (throw `\RuntimeException`) if the file cannot
  be read.

### Step 5. Controller: `src/Http/Controller/Admin/TicketExportController.php`

Namespace `App\Http\Controller\Admin`. Constructor takes
`TicketExportService`. One public method with the same signature style as
`HealthController`/`UserController`:

```php
public function export(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
```

Logic:

1. `$q = $request->getQueryParams();` (Slim PSR-7 parses the URI query lazily,
   so a path like `/api/admin/tickets/export?status=closed` works in tests.)
2. `$status = is_string($q['status'] ?? null) && $q['status'] !== '' ? $q['status'] : null;`
   If `$status !== null` and not in `TicketExportService::STATUSES`, return a
   JSON 422 (see below). Array-valued `?status[]=x` is not a string: treat it as
   invalid, not as absent.
3. `$format = ...` same pattern, default `'csv'`. Must be `csv` or `xlsx`, else
   JSON 422 `invalid_format`.
4. CSV: write the string to `$response->getBody()`. Headers:
   `Content-Type: text/csv; charset=utf-8`,
   `Content-Disposition: attachment; filename="tickets-YYYYMMDD.csv"`,
   `Cache-Control: no-store`.
5. XLSX: same, with
   `Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`
   and filename `.xlsx`. Add the status to the filename if filtered, e.g.
   `tickets-closed-YYYYMMDD.csv`. The filename is built only from validated
   enum values and the date, so it needs no escaping.
6. JSON errors: `{"error":"invalid_status"}` etc. via `json_encode`, header
   `Content-Type: application/json`, status 422. Follow the manual style in
   `AuthMiddleware`/`HealthController` (no JSON helper exists in this codebase).

No `t()`/i18n: this is a machine endpoint and the column names are fixed
identifiers, not UI strings.

### Step 6. Route: `src/Http/Routes.php`

Inside the existing empty `/api/admin` group closure, add:

```php
$g->get('/tickets/export', [Admin\TicketExportController::class, 'export']);
```

`Admin` is already imported at the top (`use App\Http\Controller\Admin;`). Do
not add middleware: the group already applies Role(admin) + Auth. Update the
comment above the group ("routes added as features are built") only if you want
to.

Confirm the final path is `/api/admin/tickets/export`. Slim groups concatenate
the prefix and route pattern.

### Step 7. Tests

Put tests in `tests/Integration/Http/Admin/TicketExportTest.php`, namespace
`App\Tests\Integration\Http\Admin`. Extend `App\Tests\Support\SmokeTestCase`.
It extends `IntegrationTestCase`, so it is a real-MariaDB test, and it is the
only harness that runs the whole route stack. That is needed for 401/403. Its
helpers:

- `$this->request('GET', '/api/admin/tickets/export?status=closed')`. The query
  string goes in the path.
- `$this->loginAs($userId)`, which sets `$_SESSION`. Without it the request is
  unauthenticated, because `setUp` resets `$_SESSION = []`.
- `(new FixtureLoader($this->pdo))->seedMinimal()` returns ids (`admin`,
  `requesters[]`, `agents[]`, `tickets[]`, ...). It seeds 5 tickets (open, new,
  pending, resolved, closed) with requester emails `req1@test.local` /
  `req2@test.local` and categories Technical/Billing/General. All tests run
  inside a rolled-back transaction, so no cleanup is needed.

Parse the response body with `str_getcsv` per line. Do not use `explode(',')`.
Subjects may contain commas. For multi-line subjects use `fopen('php://temp')`
+ `fgetcsv($fh, 0, ',', '"', '')`, again with an explicit escape on 8.4.

Required cases (the ticket's list):

1. CSV without filter: 200, `Content-Type` starts with `text/csv`,
   `Content-Disposition` starts with `attachment`, header row plus 5 data rows.
2. CSV with `?status=closed`: exactly one data row, `status` = `closed`
   (subject "Closed one"). Add another status, e.g. `open`, and assert the row
   count and that no other statuses leak in.
3. Column order: the first row equals exactly
   `['id','subject','status','requester_email','category','created_at','closed_at']`.
   Also spot-check one data row (requester email from `users`, category name
   from `categories`).
4. RBAC: requester role gets 403 (`loginAs($ids['requesters'][0])`). Also check
   an agent gets 403. No session gets 401 with
   `Content-Type: application/json` and the body `{"error":"unauthorized"}`.

Additional cases to add:

5. `closed_at`:
   - After `UPDATE tickets SET closed_at = '2026-01-02 03:04:05' WHERE id = <closed ticket>`,
     the export shows that value, and the other rows show an empty string.
   - Through the app, the status change updates `closed_at`: POST
     `/tickets/{id}/status` as an agent/admin with `status` + `_csrf` (see
     `TicketLifecycleSmokeTest::testAgentCanTransitionTicketFromOpenToPending`).
     Move the `resolved` fixture to `closed` and assert `closed_at` is set;
     move it back to `open` and assert it is NULL.
6. `?status=bogus` gives 422 with the JSON `invalid_status`. `?format=bogus`
   gives 422 `invalid_format`. `?status=` (empty) behaves as no filter.
7. XLSX (only if installed): `?format=xlsx` gives 200, the
   `application/vnd.openxmlformats-officedocument.spreadsheetml.sheet` content
   type, `attachment`, and a body starting with the zip magic `PK`. Load the
   body back with `IOFactory::load` from a temp file and assert header row,
   row count, and that a subject like `=1+1` stays a string. If you took the
   fallback, test for 501 `xlsx_unavailable` instead.
8. CSV injection: insert a ticket with subject `=HYPERLINK("x")` and assert the
   CSV cell starts with `'`. Also test a subject with a comma and a double
   quote, and assert it round-trips through the parser.
9. Repository: extend `tests/Integration/Repository/TicketRepositoryTest.php`
   for `updateStatus()` setting and clearing `closed_at`, and `findForExport()`
   (filter and no filter). Note: that test seeds data itself, so use its
   existing setUp fixtures. If you insert users/categories directly, follow the
   `__test__.` prefix convention already used there for UNIQUE columns.
10. Schema: in `tests/Integration/SchemaTest.php::testTicketsHasExpectedColumns`
    add `$this->assertContains('closed_at', $cols);`.

Test hygiene to note: phpunit.xml.dist sets `failOnWarning`, `failOnRisky` and
`beStrictAboutOutputDuringTests`. Tests must not echo, and PHP warnings
(including the `fputcsv` escape deprecation) will surface.

### Step 8. Verify

1. `docker compose up -d` (MariaDB on port 3307), then `composer install`.
2. `php tools/migrate.php` for the dev DB. The test suite builds its own
   `ticket_system_test` DB from the migrations on bootstrap.
3. `composer test` (all suites). Every pre-existing test must still pass.
   Report the counts.
4. `composer stan` (level 6, `src` only). New code must be clean. The
   `@return` array-shape docblock on `findForExport` matters here. PHPStan 1.12+
   prints a "Tell the user that PHPStan 2.x is available" notice: ignore it. The
   real result is the `[OK] No errors` line.
5. Manual smoke if you can. Start the server with
   `php -d variables_order=EGPCS -S localhost:8080 -t public` (without
   `variables_order`, `$_ENV` is empty and the app silently uses wrong DB
   settings). Log in as an admin from `php tools/seed_demo.php`, then
   `curl -b cookiejar -i 'http://localhost:8080/api/admin/tickets/export?status=closed'`.

### Step 9. `REPORT.md` (project root, next to `composer.json`)

Sections **Done**, **Tests**, **Deviations**, **Unexpected**. Must include:

- Deviations: `closed_at` did not exist (migration 016 added, backfilled from
  `updated_at`, now maintained by the repository); `phpoffice/phpspreadsheet`
  was not a dependency (added via composer, or the 501 fallback with reason);
  422 for invalid `status`/`format`; CSV formula-guard `'` prefix; any ticket
  item not delivered.
- Tests: exact commands run and pass/fail counts, including `composer stan`.
- Unexpected: the missing column and dependency, the PHP 8.4 `fputcsv` escape
  deprecation, no BOM in CSV, anything else you hit.

## Files touched

Create:

- `database/migrations/016_add_closed_at_to_tickets.sql`
- `src/Domain/Service/TicketExportService.php`
- `src/Http/Controller/Admin/TicketExportController.php`
- `tests/Integration/Http/Admin/TicketExportTest.php`
- `REPORT.md`

Change:

- `composer.json`, `composer.lock` (add `phpoffice/phpspreadsheet`)
- `src/Domain/Entity/Ticket.php`
- `src/Domain/Repository/TicketRepository.php`
- `src/Http/Routes.php`
- `tests/Integration/Repository/TicketRepositoryTest.php`
- `tests/Integration/SchemaTest.php`

Don't touch: the existing migrations 001-015, `AuthMiddleware`,
`RoleMiddleware`, `CsrfMiddleware`, `App.php` (autowiring covers the new classes).
