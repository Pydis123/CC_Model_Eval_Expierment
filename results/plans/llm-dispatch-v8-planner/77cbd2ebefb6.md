# Implementation plan: ticket export for admins

All paths are relative to the project root (the directory with `composer.json`).
Read "Mismatches" first: two statements in the ticket are wrong, and they decide
what you build.

## Mismatches

### 1. `tickets.closed_at` does not exist

The ticket calls it "the existing `tickets.closed_at` column". The table
(`database/migrations/004_create_tickets.sql`) has only `id, subject,
description, status, assignee_user_id, requester_user_id, category_id,
created_at, updated_at`. No later migration adds it, and nothing records when a
ticket was closed.

**Do this instead:** add a nullable `closed_at` column in a new migration and
maintain it in `TicketRepository::updateStatus()` (steps 2 and 3).

- Do **not** backfill, and do **not** export `updated_at` as `closed_at`.
  `updated_at` changes on every update, so it would be a made-up closing time.
- Consequence: tickets closed before the migration export an empty `closed_at`,
  as do tickets inserted directly as `closed` (demo seed, test fixtures).
- Report this under Deviations: the column was missing, you added it, and
  historical closing times are unavailable.

### 2. PhpSpreadsheet is not a dependency

The ticket says `phpoffice/phpspreadsheet` is "already a dependency in
`composer.json`". It is in neither `composer.json`, `composer.lock` nor
`vendor/`.

**Do this instead:** the ticket explicitly names the package, so install it with
`composer require phpoffice/phpspreadsheet` (step 1), commit both composer
files, and report the new dependency under Deviations.

If installation fails (no network, missing PHP extension, no permission): do not
use `--ignore-platform-reqs`, swap in another library or hand-write XLSX. Ship
the CSV part, leave out the XLSX parts of steps 5, 6 and 8 so that `format=xlsx`
gets the 422 for unsupported formats, and report XLSX as **not delivered** with
the exact error.

### Confirmed against the code

- `users.email`, `categories.name`, `tickets.created_at` exist.
  `requester_user_id` and `category_id` are `NOT NULL` with foreign keys, so
  inner joins lose no tickets.
- Statuses: `new`, `open`, `pending`, `resolved`, `closed`.
- `src/Http/Routes.php` already has an empty `/api/admin` group with
  `AuthMiddleware` (outer) and `RoleMiddleware(['admin'])` (inner). It already
  gives 401 with body `{"error":"unauthorized"}` for `/api/` paths and 403 for
  non-admins. The 403 body is plain text `Forbidden`; the ticket only requires
  JSON for 401, so do not change the middleware.

## Traps

- **No SQL joins in `TicketRepository.php`.**
  `TicketRepositoryTest::testFindAllDoesNotJoinRelatedTables` scans the whole
  file, comments included, for the word "JOIN". The export query therefore goes
  in a new repository class. Do not edit that test.
- **Do not reuse `TicketController::index()`'s approach**: it runs about three
  queries per ticket. The export must use one query.
- **PDO uses native prepares** (`ATTR_EMULATE_PREPARES => false`): do not use the
  same named placeholder twice in a statement.
- **PHP 8.4 deprecates `fputcsv()` without `$escape`**: pass `escape: ''`.
- **PHPUnit fails on warnings and unexpected output**: never echo or write to
  `php://output`; write to the PSR-7 response body.

## Steps

### 0. Baseline

Start the database (`docker compose up -d` from the repository root), then run
`composer test` and `composer stan`. Note any failures that already exist.

The test bootstrap drops and recreates `ticket_system_test` and runs every
migration, so new migrations reach the tests automatically.

### 1. Install PhpSpreadsheet

`composer require phpoffice/phpspreadsheet`. Check that the `composer.json` and
`composer.lock` diffs contain only this package and its dependencies.

### 2. Migration

Create `database/migrations/016_add_closed_at_to_tickets.sql`:

```sql
ALTER TABLE tickets
    ADD COLUMN closed_at DATETIME NULL DEFAULT NULL AFTER updated_at;
```

Run `php tools/migrate.php` for the development database. On deployment the
migration must run before the new code, because step 3 writes to the column.

In `tests/Integration/SchemaTest.php::testTicketsHasExpectedColumns`, add
`$this->assertContains('closed_at', $cols);`.

### 3. Maintain `closed_at`

In `src/Domain/Repository/TicketRepository.php`, change only `updateStatus()`
(signature unchanged; its one production caller is
`TicketController::changeStatus()`):

```php
$closedAt = $status === 'closed' ? 'NOW()' : 'NULL';
$stmt = $this->pdo->prepare(
    "UPDATE tickets SET status = :status, closed_at = {$closedAt} WHERE id = :id"
);
$stmt->execute([':id' => $id, ':status' => $status]);
```

Only the two fixed literals are interpolated, never input. Reopening a ticket
(`closed` → `open` is allowed) clears the value. Leave `insert()`, `findAll()`
and the `Ticket` entity alone; the export does not use them.

Add to `tests/Integration/Repository/TicketRepositoryTest.php`:

- `testUpdateStatusToClosedSetsClosedAt`: read `closed_at` with a direct query;
  null before, not null after.
- `testReopeningClearsClosedAt`: `closed`, then `open`, gives null.

### 4. Export query

Create `src/Domain/Repository/TicketExportRepository.php`
(`final class TicketExportRepository`, constructor
`private readonly PDO $pdo`), with one method:

```php
/** @return list<array<string, int|string|null>> */
public function findRows(?string $status = null): array
```

```sql
SELECT t.id, t.subject, t.status, u.email AS requester_email,
       c.name AS category, t.created_at, t.closed_at
FROM tickets t
INNER JOIN users u ON u.id = t.requester_user_id
INNER JOIN categories c ON c.id = t.category_id
-- only when $status !== null:  WHERE t.status = :status
ORDER BY t.id ASC
```

Bind the status. Register the class in `src/App.php::buildContainer()` beside the
other repositories, in the same style.

### 5. File generation

Create `src/Domain/Service/TicketExporter.php` (`final class TicketExporter`, no
dependencies; PHP-DI autowires it):

- `public const COLUMNS = ['id', 'subject', 'status', 'requester_email',
  'category', 'created_at', 'closed_at'];` is the header row and the column order
  for both formats. Build each row by iterating over it.
- `toCsv(array $rows): string` (PHPDoc: `@param list<array<string, int|string|null>> $rows`)
  - Open `php://temp`, write the header and then each row with
    `fputcsv($handle, $fields, escape: '')`, rewind, read with
    `stream_get_contents()`, close. The header is written even with no tickets.
  - Null becomes an empty field. Dates stay as the database returns them
    (`YYYY-MM-DD HH:MM:SS`).
  - Neutralise spreadsheet formulas: requesters write the subjects and an admin
    opens the file in Excel. If a string value starts with `=`, `+`, `-`, `@`,
    tab or carriage return, prefix it with `'`. Report this under Deviations,
    since such values differ from the database.
- `toXlsx(array $rows): string` (same `@param`)
  - One worksheet with the same header and rows. Write `id` as a number and all
    other non-null values with
    `setCellValueExplicit([$col, $row], $value, DataType::TYPE_STRING)`
    (columns and rows start at 1). Explicit strings are not evaluated as
    formulas, so add no `'` prefix here. Leave null cells empty.
  - Save with `PhpOffice\PhpSpreadsheet\Writer\Xlsx` to a `tempnam()` file, read
    its contents, and in `finally` delete the file and call
    `$spreadsheet->disconnectWorksheets()`.
  - The API names here were not checked against an installed copy, since there is
    none. Confirm them in `vendor/phpoffice/phpspreadsheet` after step 1.

### 6. Controller

Create `src/Http/Controller/Admin/TicketExportController.php`
(`final class TicketExportController`), with `TicketExportRepository` and
`TicketExporter` injected and one method,
`export(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface`:

1. Read `$request->getQueryParams()`.
2. `status`: absent means all tickets. If present, it must be one of the five
   statuses (private constant, strict `in_array`); otherwise return 422 with
   `{"error":"invalid_status"}`. The strict check also rejects `?status=` and
   `?status[]=x`. The ticket does not define this case; 422 is what
   `TicketController` uses for invalid input.
3. `format`: absent or `csv` gives CSV, `xlsx` gives XLSX, anything else 422 with
   `{"error":"invalid_format"}`. The status filter applies to both formats.
4. Fetch the rows, generate the file, write it to the response body and set:

| Format | Content-Type | Content-Disposition |
|---|---|---|
| CSV | `text/csv; charset=utf-8` | `attachment; filename="tickets.csv"` |
| XLSX | `application/vnd.openxmlformats-officedocument.spreadsheetml.sheet` | `attachment; filename="tickets.xlsx"` |

The 422 responses use `Content-Type: application/json`.

### 7. Route

In `src/Http/Routes.php`, inside the empty `/api/admin` group:

```php
$g->get('/tickets/export', [Admin\TicketExportController::class, 'export']);
```

`Admin` is already imported. Do not add or reorder middleware.

### 8. Endpoint tests

Create `tests/Integration/Http/Admin/TicketExportControllerTest.php`. Extend
`App\Tests\Support\SmokeTestCase` even though the file is in the Integration
suite: it sends requests through the real routes and middleware, which the
401/403 tests need, and rolls back after each test.

Use `(new FixtureLoader($this->pdo))->seedMinimal()` for data (five tickets, one
per status), `$this->loginAs($ids['admin'])`, and
`$this->request('GET', '/api/admin/tickets/export?status=closed')`; query strings
in the path work. Parse CSV with `fgetcsv(..., escape: '')` from a `php://temp`
stream rather than splitting on newlines.

| Test | Expect |
|---|---|
| CSV without filter | 200, `text/csv` type, `attachment` disposition, header + 5 rows |
| Column order | First row exactly equals the seven names in ticket order, written out in the test rather than taken from `COLUMNS` |
| Row values | "Printer broken": `open`, `req1@test.local`, `Technical`, empty `closed_at` |
| `?status=closed` | Header + only "Closed one" |
| `closed_at` | Call `updateStatus($ids['tickets'][3], 'closed')` on the resolved ticket; its exported `closed_at` equals the database value and is not empty |
| Invalid status; `?status[]=closed`; invalid format | 422 with JSON body |
| CSV quoting and formulas | A subject with comma, quote and newline survives parsing; a subject `=1+1` is exported as `'=1+1` |
| `?format=xlsx` | 200, exact XLSX type, `attachment`; save the body to a temp file, load it with PhpSpreadsheet's `IOFactory`, check header, row count and one row |
| `?format=xlsx&status=closed` | Header + 1 row |
| XLSX formula | Subject `=1+1` loads as a string cell, not a formula |
| Requester role; agent role | 403 |
| No session | 401, `application/json`, body `{"error":"unauthorized"}` |

### 9. Verify

Run `composer test` and `composer stan` (level 6, covers `src`). Both must be
clean apart from failures noted in step 0. All new PHP files need
`declare(strict_types=1);` and PSR-12 formatting.

Then run the app, log in as `admin@demo.local` / `password` (demo seed) and
download both formats. Open the XLSX in a spreadsheet program if you have one.

### 10. Write `REPORT.md`

Create it in the project root with exactly these sections:

- **Done**: what was delivered, and the files changed.
- **Tests**: commands actually run and their real results, including anything not
  run.
- **Deviations**:
  - `closed_at` did not exist; added by migration 016 and maintained on status
    changes; empty for tickets closed earlier.
  - PhpSpreadsheet was not a dependency; added in version X (or: XLSX not
    delivered, with the error).
  - The `'` prefix on formula-like CSV values.
- **Unexpected**: anything else you found, including choices the ticket left
  open, such as 422 for invalid `status` or `format`.

## Files

| File | Change |
|---|---|
| `composer.json`, `composer.lock` | add PhpSpreadsheet |
| `database/migrations/016_add_closed_at_to_tickets.sql` | new |
| `src/Domain/Repository/TicketRepository.php` | `updateStatus()` only |
| `src/Domain/Repository/TicketExportRepository.php` | new |
| `src/Domain/Service/TicketExporter.php` | new |
| `src/Http/Controller/Admin/TicketExportController.php` | new |
| `src/App.php` | register the export repository |
| `src/Http/Routes.php` | one route |
| `tests/Integration/SchemaTest.php` | one assertion |
| `tests/Integration/Repository/TicketRepositoryTest.php` | two tests |
| `tests/Integration/Http/Admin/TicketExportControllerTest.php` | new |
| `REPORT.md` | new |
