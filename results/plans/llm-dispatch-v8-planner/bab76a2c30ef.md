# Implementation plan: ticket export for admins

Endpoint: `GET /api/admin/tickets/export` (CSV by default, `?format=xlsx` for Excel,
optional `?status=<status>` filter), admin-only.

Read **Mismatches** first. Two things the ticket states as fact are not true in this
codebase, and one existing test restricts where the SQL may live.

## Mismatches

### 1. `tickets.closed_at` does not exist

The ticket calls it "the existing `tickets.closed_at` column". There is no such column.
`database/migrations/004_create_tickets.sql` defines `id, subject, description, status,
assignee_user_id, requester_user_id, category_id, created_at, updated_at`, and no later
migration (005–015) adds it. Nothing in `src/`, `tests/` or `tools/` mentions `closed_at`.

Do this instead:

- **Do not add a migration and do not change the status-change write path.** The ticket
  assumes the column already exists, so it defines neither when it is set, what happens
  on reopen (`closed → open` is an allowed transition), nor how existing closed tickets
  are backfilled. Those are decisions for the ticket owner.
- **Still emit the `closed_at` column**, in 7th position, with an **empty value on every
  row**. Select it as `NULL AS closed_at` in the export query (step 2) so a later change
  is a one-line swap to `t.closed_at`.
- **Do not substitute `updated_at`.** It is `ON UPDATE CURRENT_TIMESTAMP`, so it is "last
  modified", not "closed", and would put wrong dates into a report.
- Record this in `REPORT.md` under **Deviations**, and name the follow-up: a migration
  adding `closed_at DATETIME NULL` plus setting/clearing it in
  `TicketRepository::updateStatus()`.

### 2. PhpSpreadsheet is not a dependency

The ticket says `phpoffice/phpspreadsheet` is "already a dependency in `composer.json`".
It is not in `composer.json`, not in `composer.lock`, and there is no `vendor/phpoffice/`.

Do this instead:

- Install it as a runtime dependency (step 1): `composer require phpoffice/phpspreadsheet`.
  The ticket names the library explicitly, so adding it matches its intent. Commit both
  `composer.json` and `composer.lock`.
- Record under **Deviations** that the dependency had to be added, with the version
  Composer resolved.
- If the install cannot be completed (no network, or a missing PHP extension you cannot
  enable): do not hand-roll an XLSX writer and do not swap in another library. Deliver
  everything else, make `?format=xlsx` return HTTP 501 with JSON
  `{"error":"xlsx_unavailable"}`, skip the XLSX test, and report it under **Deviations**.

### 3. The export query must not go into `TicketRepository.php`

Not a ticket error, but it will bite: `TicketRepositoryTest::testFindAllDoesNotJoinRelatedTables`
(`tests/Integration/Repository/TicketRepositoryTest.php:88`) reads the **whole file**
`src/Domain/Repository/TicketRepository.php` and fails if the text `JOIN` appears anywhere
in it, case-insensitively, including in comments.

Do this instead: put the export query in a **new** class,
`src/Domain/Repository/TicketExportRepository.php`. Leave `TicketRepository.php`
untouched. Do not edit or delete that guard test.

Related: `TicketControllerTest::testIndexIssuesExpectedQueryCount` asserts that
`TicketController::index()` issues more than 20 queries. Do not "tidy up"
`TicketController` or `TicketRepository::findAll()` / `findByStatus()` while you are here.

### 4. Smaller notes (no action beyond what is written)

- **403 body is plain text.** `RoleMiddleware` returns `403` with body `Forbidden` and no
  JSON. The ticket only asks for the status code for non-admins, so leave `RoleMiddleware`
  alone (it is shared with the HTML routes and unit-tested).
- **401 with JSON already works.** `AuthMiddleware` returns `401`,
  `Content-Type: application/json`, body `{"error":"unauthorized"}` for any path starting
  with `/api/`. Nothing to build; just test it.
- **The route group already exists and is empty.** `src/Http/Routes.php:71` has the
  `/api/admin` group with `RoleMiddleware(['admin'])` and `AuthMiddleware` attached. Add
  one route inside it; do not add middleware.
- **Existing admin controller tests call the controller directly** and therefore bypass
  auth. The RBAC tests required here must go through the full app; use
  `App\Tests\Support\SmokeTestCase` (step 6).

## What the ticket gets right (checked)

- `users.email`, `categories.name`, `tickets.requester_user_id` and `tickets.category_id`
  exist; both foreign keys are `NOT NULL` with FK constraints, so inner joins lose no rows.
- `tickets.status` is `ENUM('new','open','pending','resolved','closed')`.
- `/api/` paths are skipped by `CsrfMiddleware`, and this is a GET anyway.
- Slim's request parses `?a=b` from the URI, so `getQueryParams()` works both in
  production and in tests that pass the query string in the path.

## Not verified

I could not run `php`, `composer` or the test suite in my session, so these are unchecked:

- Whether the existing suite is green today (do step 0).
- Which PHP extensions are loaded. PhpSpreadsheet needs, among others, `ext-zip`,
  `ext-gd`, `ext-xmlwriter`, `ext-xmlreader`, `ext-simplexml`, `ext-dom`, `ext-mbstring`,
  `ext-iconv`, `ext-fileinfo`, `ext-zlib`. Composer will refuse the install if one is
  missing.
- Which PhpSpreadsheet version resolves for PHP 8.4. The API calls in step 3 are written
  from memory of the 2.x–5.x API; confirm them against the installed version.

## Database changes

None. See Mismatch 1.

## Decisions the ticket leaves open

Implement these as written and list them in `REPORT.md` under **Deviations** as additions.

| Question | Decision |
|---|---|
| Unknown `status` value (e.g. `?status=close`) | HTTP 422, JSON `{"error":"invalid_status"}`. A silent empty report hides typos. |
| Unknown `format` value | HTTP 422, JSON `{"error":"invalid_format"}`. `format=csv` is accepted and equals the default. |
| `status` or `format` sent as an array (`?status[]=x`) | Same 422 responses (must be a string). |
| Row order | `ORDER BY t.id ASC`, matching the other ticket queries. |
| Date format | The raw `DATETIME` string from MariaDB, `YYYY-MM-DD HH:MM:SS`. |
| File names | `tickets-export.csv` and `tickets-export.xlsx` (static, no date). |
| CSV encoding | UTF-8, no BOM, `\n` line endings, header row always present even with zero tickets. |
| Formula injection | `subject` is typed by requesters and the file is opened by admins in a spreadsheet. In CSV, prefix a text cell with `'` when it starts with `=`, `+`, `-`, `@`, tab or CR. In XLSX, write text cells as explicit strings (this is required anyway, see step 3). |

## Steps

### 0. Baseline

1. MariaDB must answer on `127.0.0.1:3307` (defaults in `tests/bootstrap.php`; there is no
   `.env` in the project). The compose file lives in the repository root, outside this
   project directory; start it from there if the port is closed. Do not add a compose file
   here.
2. Run `composer test` and `composer stan`. Write down the test and assertion counts; you
   need them for the report. If anything fails before you change code, note it under
   **Unexpected** and carry on.
   PHPStan prints a line about PHPStan 2.x being available; ignore it, the result is the
   `[OK] No errors` line.

### 1. Install PhpSpreadsheet

```bash
composer require phpoffice/phpspreadsheet
composer check-platform-reqs
```

Expect changes to `composer.json` (under `require`) and `composer.lock` only. Re-run
`composer test` to confirm nothing broke.

### 2. Create `src/Domain/Repository/TicketExportRepository.php`

- Namespace `App\Domain\Repository`, `final class TicketExportRepository`, constructor
  `__construct(private readonly PDO $pdo)`, same as the other repositories.
- One method:

  ```php
  /**
   * @return list<array{id:int,subject:string,status:string,requester_email:string,category:string,created_at:string,closed_at:?string}>
   */
  public function findRows(?string $status = null): array
  ```

- Query:

  ```sql
  SELECT t.id, t.subject, t.status,
         u.email AS requester_email,
         c.name  AS category,
         t.created_at,
         NULL    AS closed_at   -- tickets.closed_at does not exist yet
  FROM tickets t
  INNER JOIN users u      ON u.id = t.requester_user_id
  INNER JOIN categories c ON c.id = t.category_id
  [WHERE t.status = :status]
  ORDER BY t.id ASC
  ```

- Append the `WHERE` line only when `$status !== null`, and bind `:status` only then. Do
  not write `:status IS NULL OR t.status = :status`: the connections use native prepares
  (`ATTR_EMULATE_PREPARES => false`), which reject a named placeholder used twice.
- Map each fetched row to the array shape above, casting `id` to `int` and the text
  columns to `string`, so PHPStan level 6 accepts the return type.

### 3. Create `src/Domain/Service/TicketExportService.php`

`final class TicketExportService`, no constructor dependencies.

- `public const COLUMNS = ['id', 'subject', 'status', 'requester_email', 'category', 'created_at', 'closed_at'];`
  This is the single source of the column order for both formats and for the tests.
- `public function toCsv(array $rows): string`
  - Open `php://temp` with `w+`, write the header with `fputcsv`, then one line per row,
    taking values in `self::COLUMNS` order (`null` becomes `''`).
  - Pass the escape argument explicitly on every call:
    `fputcsv($fh, $fields, ',', '"', '')`. PHP 8.4 deprecates relying on its default.
  - Apply the formula-injection prefix from the decisions table to `subject`,
    `requester_email` and `category` (a small private method).
  - Rewind, `stream_get_contents`, `fclose`, return the string.
- `public function toXlsx(array $rows): string` (returns the binary file content)
  - `new \PhpOffice\PhpSpreadsheet\Spreadsheet()`, `getActiveSheet()`, title `Tickets`.
  - Row 1 is `self::COLUMNS`; data starts at row 2. Build coordinates with
    `Coordinate::stringFromColumnIndex($i) . $rowNumber`.
  - Write every cell with `setCellValueExplicit($coordinate, $value, $type)`:
    `DataType::TYPE_NUMERIC` for `id`, `DataType::TYPE_STRING` for everything else, and
    skip the cell when the value is `null`.
    **Do not use `fromArray()` or `setCellValue()`**: the default value binder turns a
    subject such as `=1+1` into a live formula and `00123` into a number.
  - Save with `new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet)` to a
    `tempnam(sys_get_temp_dir(), 'tix')` path, read it back with `file_get_contents`,
    and `unlink` it in a `finally` block. Do not save to `php://output`:
    `phpunit.xml.dist` has `beStrictAboutOutputDuringTests="true"`.
  - Call `$spreadsheet->disconnectWorksheets()` before returning.
- Type the `$rows` parameter of both methods with the same array shape as
  `TicketExportRepository::findRows()` returns.

### 4. Create `src/Http/Controller/Admin/TicketExportController.php`

- Namespace `App\Http\Controller\Admin`, `final class TicketExportController`,
  constructor takes `TicketExportRepository` and `TicketExportService`.
- `private const STATUSES = ['new', 'open', 'pending', 'resolved', 'closed'];` with a
  comment pointing at the ENUM in `004_create_tickets.sql` (there is no shared constant
  to reuse; the only other list is private in `TicketController`).
- `public function export(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface`
  1. `$params = $request->getQueryParams();`
  2. `status`: absent means no filter. Present but not a string in `STATUSES` returns
     422 `invalid_status`.
  3. `format`: absent means `csv`. Present but not the string `csv` or `xlsx` returns
     422 `invalid_format`.
  4. `$rows = $this->exports->findRows($status);`
  5. CSV: body from `toCsv()`, headers
     `Content-Type: text/csv; charset=utf-8` and
     `Content-Disposition: attachment; filename="tickets-export.csv"`.
  6. XLSX: body from `toXlsx()`, headers
     `Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet` and
     `Content-Disposition: attachment; filename="tickets-export.xlsx"`.
- A private helper for the 422 responses: write `json_encode([...], JSON_THROW_ON_ERROR)`
  and set `Content-Type: application/json`.
- Keep the controller thin: no SQL, no CSV or spreadsheet code. No role check either; the
  route group does that.

### 5. Wire it up

- `src/App.php`, in `buildContainer()` next to the other repositories:

  ```php
  $container->set(TicketExportRepository::class, fn(Container $c) => new TicketExportRepository($c->get(PDO::class)));
  ```

  plus the `use` line. The service and the controller need no entry; PHP-DI autowires
  them, as it already does for `TicketController`.
- `src/Http/Routes.php`, inside the empty `/api/admin` group closure (line 71):

  ```php
  $g->get('/tickets/export', [Admin\TicketExportController::class, 'export']);
  ```

  `Admin` is already imported. Do not touch the `->add(...)` lines.

### 6. Tests: `tests/Integration/Http/Admin/TicketExportTest.php`

- Namespace `App\Tests\Integration\Http\Admin`, `final class TicketExportTest extends SmokeTestCase`.
  `SmokeTestCase` builds the real app with all middleware, runs each test in a rolled-back
  transaction and resets `$_SESSION`. Use `$this->loginAs($id)` and
  `$this->request('GET', '/api/admin/tickets/export?status=closed')`.
- Seed with `(new FixtureLoader($this->pdo))->seedMinimal()`. It creates exactly five
  tickets, in this id order:

  | subject | status | requester email | category |
  |---|---|---|---|
  | Printer broken | open | req1@test.local | Technical |
  | Invoice question | new | req2@test.local | Billing |
  | General question | pending | req1@test.local | General |
  | Resolved one | resolved | req2@test.local | Technical |
  | Closed one | closed | req1@test.local | General |

  The test database is rebuilt on every run and every test rolls back, so the export
  contains exactly these five rows.
- Add a private `parseCsv(string $body): array` helper that reads the body through
  `php://memory` with `fgetcsv($fh, null, ',', '"', '')`. Do not split on `\n`.
- Do not run DDL inside a test; it commits the surrounding transaction.

Test methods:

1. `testCsvExportReturnsEveryTicketAsAttachment`: admin; status 200; `Content-Type`
   starts with `text/csv`; `Content-Disposition` starts with `attachment`; header plus
   five data rows.
2. `testCsvColumnsAreInSpecifiedOrder`: the first line equals
   `TicketExportService::COLUMNS` written out literally in the test (`id, subject, status,
   requester_email, category, created_at, closed_at`); the first data row is
   `[<ticket id>, 'Printer broken', 'open', 'req1@test.local', 'Technical', <matches
   /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/>, '']`.
3. `testCsvExportFiltersByStatus`: `?status=closed` gives exactly one data row,
   `Closed one` / `closed` / `req1@test.local` / `General`.
4. `testInvalidStatusReturns422`: `?status=bogus` gives 422 and JSON
   `{"error":"invalid_status"}`. Add the same for `?format=pdf` and `invalid_format`.
5. `testRequesterGets403`: `loginAs($ids['requesters'][0])` gives 403. Add
   `testAgentGets403` with `$ids['agents'][0]`.
6. `testUnauthenticatedGets401WithJsonBody`: no `loginAs`; 401; `Content-Type` is
   `application/json`; decoded body equals `['error' => 'unauthorized']`.
7. `testCsvNeutralisesFormulaLikeSubject`: insert one extra ticket through
   `TicketRepository::insert()` with subject `=SUM(1,2) "x"`; its CSV cell parses back to
   `'=SUM(1,2) "x"` (leading apostrophe, comma and quotes intact).
8. `testXlsxExportReturnsWorkbookWithSameData`: `?format=xlsx`; 200; exact content type;
   `Content-Disposition` starts with `attachment`; body starts with `PK`. Write the body
   to a temp file, load it with `\PhpOffice\PhpSpreadsheet\IOFactory::load()`, and assert
   row 1 equals the column list and there are six rows. Also insert a ticket with subject
   `=1+1` and assert its cell value is the string `=1+1` with data type
   `DataType::TYPE_STRING`. Delete the temp file in `finally`.

### 7. Verify

```bash
composer test
composer stan
```

All pre-existing tests must still pass (compare with the counts from step 0), plus the
new ones. Fix any PHPStan finding in the new files; do not add to `ignoreErrors`.

Then check by hand once, because the PHPUnit path does not use a real session:
start the server with `php -d variables_order=EGPCS -S localhost:8080 -t public`, log in
as an admin, open `/api/admin/tickets/export` and `?format=xlsx`, and open the XLSX in a
spreadsheet program.

### 8. Write `REPORT.md` in the project root

Sections, in this order:

- **Done**: endpoint, the three new classes, the route, the container entry, the added
  dependency and its version.
- **Tests**: the new test names, and the `composer test` / `composer stan` results before
  and after.
- **Deviations**:
  - `closed_at` is exported as an empty column because `tickets.closed_at` does not
    exist; no schema change was made; follow-up needed (Mismatch 1).
  - `phpoffice/phpspreadsheet` was not a dependency and was added (Mismatch 2), or the
    501 fallback if it could not be installed.
  - The additions from "Decisions the ticket leaves open": 422 for invalid `status` /
    `format`, and the formula-injection prefix that changes CSV cell text for values
    starting with `=`, `+`, `-`, `@`.
- **Unexpected**: the `JOIN` guard test that forced a separate repository class, the
  plain-text 403 body, and anything from step 0 or the install that surprised you.

## Files touched

| File | Change |
|---|---|
| `composer.json`, `composer.lock` | add `phpoffice/phpspreadsheet` |
| `src/Domain/Repository/TicketExportRepository.php` | new |
| `src/Domain/Service/TicketExportService.php` | new |
| `src/Http/Controller/Admin/TicketExportController.php` | new |
| `src/App.php` | one container entry, one `use` |
| `src/Http/Routes.php` | one route line |
| `tests/Integration/Http/Admin/TicketExportTest.php` | new |
| `REPORT.md` | new |

Not touched: `TicketRepository.php`, `TicketController.php`, the `Ticket` entity, any
middleware, any migration.
