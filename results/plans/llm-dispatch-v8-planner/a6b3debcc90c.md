# Implementation plan: ticket export for admins

Endpoint: `GET /api/admin/tickets/export` (CSV by default, `?format=xlsx` for Excel, optional `?status=`).

Read **Mismatches** first. Two things the ticket states as fact are not true in this
codebase, and one existing test forbids the most obvious implementation.

All paths are relative to the project root (the directory containing `composer.json`).

---

## Mismatches

### M1. `tickets.closed_at` does not exist

The ticket says `closed_at` is "the existing `tickets.closed_at` column". There is no such
column. `database/migrations/004_create_tickets.sql` defines `id, subject, description,
status, assignee_user_id, requester_user_id, category_id, created_at, updated_at`, and no
later migration (005–015) adds one. `App\Domain\Entity\Ticket` has no such field, and
nothing records when a ticket was closed (`TicketRepository::updateStatus()` only sets
`status`).

**Do this instead:**

- Keep `closed_at` as the 7th column so the column contract holds, but export it **empty
  for every row**. In SQL, select `NULL AS closed_at` (step 2).
- Do **not** add a migration, and do **not** change `TicketRepository::updateStatus()`.
- Do **not** substitute `updated_at`. It is `ON UPDATE CURRENT_TIMESTAMP`, so it changes on
  any later write, and `closed → open` is an allowed transition. It would put plausible
  but wrong dates into a report.
- Report it in `REPORT.md` under **Deviations**: "`closed_at` is exported empty because the
  column does not exist; no close time is stored anywhere."

Why not just add the column: that is a schema change plus a change to the status write
path, with open product questions (backfill for already-closed tickets? clear on reopen?)
that the ticket does not answer because its author believes the data already exists. That
needs the ticket owner's decision. The code is structured so the later switch is one SQL
expression (`NULL AS closed_at` → `t.closed_at`).

### M2. PhpSpreadsheet is not a dependency

The ticket says `phpoffice/phpspreadsheet` is "already a dependency in `composer.json`".
It is not in `composer.json`, not in `composer.lock`, and there is no `vendor/phpoffice/`.

**Do this instead:** add it as a runtime dependency (step 1). The ticket explicitly
requires this library, so adding it is in scope, but it is a new third-party package and
must be reported under **Deviations** in `REPORT.md` with the resolved version.

- Do not hand-roll XLSX with `ZipArchive`, and do not use a different library.
- Do not use `--ignore-platform-reqs` if Composer complains about a missing extension.
- **If it cannot be installed** (no network, missing PHP extension): deliver CSV only, let
  `?format=xlsx` fall into the "unsupported format" 422 branch (step 5), skip the XLSX
  tests, and report XLSX under **Deviations** as not delivered, with Composer's error text.

### M3. The export query must not go in `TicketRepository.php`

`tests/Integration/Repository/TicketRepositoryTest.php::testFindAllDoesNotJoinRelatedTables`
reads the **whole source file** of `TicketRepository` and fails if the string `JOIN`
appears anywhere in it, in any letter case, including comments. The export needs
`users.email` and `categories.name`, so the natural query is a JOIN, and the natural home
is `TicketRepository`. Putting it there breaks "all existing tests continue to pass".

**Do this instead:** put the query in a **new** class,
`App\Domain\Repository\TicketExportRepository` (step 2). Do not edit
`TicketRepository.php` at all, and do not edit that test.

Also do not reuse `TicketRepository::findAll()` / `findByStatus()` plus per-ticket
`UserRepository::findById()` / `CategoryRepository::findById()` lookups the way
`TicketController::index()` does. That is 1 + 2N queries for an export of every ticket.

### M4. RBAC tests cannot follow the existing controller-test pattern

Existing tests in `tests/Integration/Http/` instantiate the controller and call the
method directly, which bypasses all middleware. The 401 and 403 the ticket asks for come
from `AuthMiddleware` and `RoleMiddleware`, so a controller-direct test cannot see them.

**Do this instead:** the new test class lives in `tests/Integration/` (so it runs in the
`Integration` suite, as the ticket asks) but extends `App\Tests\Support\SmokeTestCase`,
which boots the full Slim app with routes and middleware (step 7).

### Checked and correct (no action)

- The route group `/api/admin` already exists in `src/Http/Routes.php`, empty, with
  `RoleMiddleware(['admin'])` and `AuthMiddleware` attached. Auth and RBAC need no new code.
- `AuthMiddleware` already returns 401 with `{"error":"unauthorized"}` and
  `Content-Type: application/json` for paths starting with `/api/`.
- `RoleMiddleware` returns 403 with the plain-text body `Forbidden` (not JSON). The ticket
  only requires the status code for 403. Leave the middleware unchanged.
- `CsrfMiddleware` skips `/api/` paths, and this is a GET anyway.
- `tickets.status` is `ENUM('new','open','pending','resolved','closed')`, indexed
  (`idx_tickets_status`).
- `tickets.requester_user_id` and `tickets.category_id` are `NOT NULL` with foreign keys
  (migrations 010, 011), so inner joins to `users` and `categories` drop no tickets.
  `users.email`, `categories.name` and `tickets.created_at` exist as the ticket says.
- Controllers are not registered in the container; PHP-DI autowires them
  (see `TicketController`). Repositories and services are registered explicitly in
  `App::buildContainer()`.
- `SmokeTestCase::request('GET', '/path?status=closed')` works: slim/psr7 parses query
  parameters lazily from the URI string.

### Not verified while writing this plan

I could read the code but could not execute `php` or `composer`, or reach the network.
So, before relying on them, the developer must check:

- That the suite is green **before** any change (step 0).
- Which PHP extensions are loaded. PhpSpreadsheet needs, from memory and unverified:
  `ctype, dom, fileinfo, gd, iconv, libxml, mbstring, simplexml, xml, xmlreader,
  xmlwriter, zip, zlib`. Composer will name any that are missing.
- The PhpSpreadsheet version Composer resolves and its API. The calls named in step 3 are
  the long-standing string-coordinate forms, written from memory; confirm them against the
  installed source in `vendor/phpoffice/phpspreadsheet/src/` before use.

---

## Decisions the ticket leaves open

Implement these as stated and list them in `REPORT.md` (Deviations, as "specified
behaviour extended").

| Question | Decision |
|---|---|
| Unknown `status` value (e.g. `?status=bogus`) | 422 with JSON `{"error":"invalid status"}`. 422 is what existing controllers use for invalid input. |
| `?status=` (empty string) | Treated as absent: export everything. |
| Unknown `format` value | 422 with JSON `{"error":"unsupported format"}`. Absent `format` means `csv`; `format=csv` is accepted. |
| `status` or `format` sent as an array (`?status[]=x`) | Same 422 as an invalid value. |
| Row order | `ORDER BY t.id ASC`, same as the existing repository methods. |
| Date format | The DB string as stored, `YYYY-MM-DD HH:MM:SS`. No timezone conversion. |
| Filenames | `attachment; filename="tickets.csv"` and `attachment; filename="tickets.xlsx"`. |
| CSV `Content-Type` | Exactly `text/csv`, as the ticket writes it. UTF-8, no BOM. |
| No matching tickets | 200 with the header row only. |
| Spreadsheet formula injection | `subject` is free text typed by requesters and the file is opened by admins in Excel. Neutralise it (step 3). This goes beyond the ticket. |

Out of scope: no UI link or button, no Twig template, no i18n strings, no pagination or
streaming, no change to any middleware.

---

## Steps

### Step 0 — Baseline

1. The tests need MariaDB on `127.0.0.1:3307` (`ticket_app` / `ticket_app_pw`). The
   bootstrap drops and recreates `ticket_system_test` and runs every file in
   `database/migrations/` on each run. `docker-compose.yml` lives in the repository root,
   one level **above** this project, not next to `composer.json`.
2. Run `composer test` and `composer stan` before changing anything. Note the test count.
   If either is already failing, stop and record it under **Unexpected**; do not fix
   unrelated failures. If the database is unreachable, say so in `REPORT.md` rather than
   reporting tests as passing.

### Step 1 — Add PhpSpreadsheet (see M2)

```bash
composer require phpoffice/phpspreadsheet
```

- No version argument: let Composer pick the newest release compatible with `php ^8.4`
  and write the caret constraint into `require` (not `require-dev`).
- Inspect the `composer.lock` diff. It should only **add** packages (PhpSpreadsheet and
  its own dependencies). If it upgrades an already locked package, stop and report it.
- Commit `composer.json` and `composer.lock` together. `vendor/` is git-ignored.
- Re-run `composer test` to confirm the install alone broke nothing.

### Step 2 — Repository: `src/Domain/Repository/TicketExportRepository.php` (new)

```php
namespace App\Domain\Repository;

final class TicketExportRepository
{
    public function __construct(private readonly PDO $pdo) {}

    /**
     * @return list<array{id:int, subject:string, status:string, requester_email:string,
     *                    category:string, created_at:string, closed_at:string|null}>
     */
    public function findRows(?string $status = null): array
}
```

Query (one statement, prepared, `:status` bound only when `$status !== null`):

```sql
SELECT t.id, t.subject, t.status,
       u.email AS requester_email,
       c.name  AS category,
       t.created_at,
       NULL    AS closed_at          -- see M1: the column does not exist
FROM tickets t
JOIN users u      ON u.id = t.requester_user_id
JOIN categories c ON c.id = t.category_id
[WHERE t.status = :status]
ORDER BY t.id ASC
```

- Returns plain associative rows, not `Ticket` entities (the entity has no email, category
  name or close time).
- Never concatenate `$status` into the SQL.
- Add a one-line comment on the `NULL AS closed_at` expression pointing at the reason.

### Step 3 — Service: `src/Domain/Service/TicketExportService.php` (new)

Pure formatting, no PDO, no HTTP. Controllers stay thin (project convention).

```php
namespace App\Domain\Service;

final class TicketExportService
{
    public const COLUMNS = ['id', 'subject', 'status', 'requester_email',
                            'category', 'created_at', 'closed_at'];

    /** @param list<array<string, int|string|null>> $rows */
    public function toCsv(array $rows): string

    /** @param list<array<string, int|string|null>> $rows  @return string XLSX bytes */
    public function toXlsx(array $rows): string
}
```

Shared private helper: map one row to a `list<string>` in `COLUMNS` order, reading each
key by name (never rely on the row's key order), casting to string, `null` → `''`. Both
formats use it, so they cannot drift apart.

**`toCsv`**

- Write to `fopen('php://temp', 'r+')`, header row first (`COLUMNS`), then one row per
  ticket, `rewind`, `stream_get_contents`, `fclose`.
- Call `fputcsv($fh, $cells, ',', '"', '')` with **all** arguments explicit. On PHP 8.4,
  omitting `$escape` raises a deprecation, and the legacy `\` escape produces
  non-standard CSV. Leave the line ending at the default `"\n"`.
- Formula neutralisation: for the three text columns (`subject`, `requester_email`,
  `category`), if the value's first character is one of `=`, `+`, `-`, `@`, tab or
  carriage return, prefix the value with a single quote `'`. Do not touch `id`, `status`,
  `created_at`, `closed_at`.
- `fopen` and `stream_get_contents` can return `false`; throw `\RuntimeException` in that
  case (PHPStan level 6 runs on `src/`).

**`toXlsx`** (confirm the API against the installed version, see "Not verified")

- `new \PhpOffice\PhpSpreadsheet\Spreadsheet()`, `getActiveSheet()`, title `Tickets`.
- Row 1 is `COLUMNS`; data starts on row 2.
- Write every cell with `setCellValueExplicit($coordinate, $value, $type)` where
  `$coordinate` is a string such as `B2`, built with
  `Coordinate::stringFromColumnIndex($columnNumber) . $rowNumber`. Use
  `DataType::TYPE_NUMERIC` for `id` and `DataType::TYPE_STRING` for everything else.
  Do **not** use `fromArray()` or plain `setCellValue()`: they would interpret a subject
  starting with `=` as a formula. With explicit string cells no quote prefix is needed
  here.
- Save with `new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet)` to a
  `tempnam(sys_get_temp_dir(), 'ticket_export_')` path, read it back with
  `file_get_contents`, and delete the temp file in a `finally` block. Call
  `$spreadsheet->disconnectWorksheets()` afterwards. Do not save to `php://output`
  (PHPUnit runs with `beStrictAboutOutputDuringTests`).
- `tempnam` and `file_get_contents` can return `false`; throw `\RuntimeException`.

### Step 4 — Container: `src/App.php`

In `App::buildContainer()`, next to the other repository/service entries, add:

```php
$container->set(TicketExportRepository::class,
    fn(Container $c) => new TicketExportRepository($c->get(PDO::class)));
$container->set(TicketExportService::class, fn() => new TicketExportService());
```

plus the two `use` imports. The controller itself is autowired; do not register it.

### Step 5 — Controller: `src/Http/Controller/Admin/TicketExportController.php` (new)

```php
namespace App\Http\Controller\Admin;

final class TicketExportController
{
    private const STATUSES = ['new', 'open', 'pending', 'resolved', 'closed'];

    public function __construct(
        private readonly TicketExportRepository $rows,
        private readonly TicketExportService $exporter,
    ) {}

    public function export(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
}
```

`export()` in order:

1. `$params = $request->getQueryParams();`
2. `format`: absent → `'csv'`. If not a string, or not `'csv'` / `'xlsx'` → 422 JSON
   `{"error":"unsupported format"}`.
3. `status`: absent or `''` → `null`. Otherwise if not a string or not in `STATUSES`
   (strict `in_array`) → 422 JSON `{"error":"invalid status"}`.
4. `$rows = $this->rows->findRows($status);`
5. Build the body with `toCsv()` or `toXlsx()`, write it to `$response->getBody()`, and
   return with:
   - CSV: `Content-Type: text/csv`,
     `Content-Disposition: attachment; filename="tickets.csv"`
   - XLSX: `Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`,
     `Content-Disposition: attachment; filename="tickets.xlsx"`

JSON error responses: write the JSON string to the body, set
`Content-Type: application/json`, status 422 (same style as `AuthMiddleware`).

No auth or role check in the controller. The route group does that.

`STATUSES` duplicates the DB enum because the list is not centralised anywhere
(`TicketController::ALLOWED_TRANSITIONS` is private). Do not refactor that here.

### Step 6 — Route: `src/Http/Routes.php`

Inside the existing, currently empty `/api/admin` group closure add:

```php
$g->get('/tickets/export', [Admin\TicketExportController::class, 'export']);
```

`Admin` is already imported as a namespace alias. Do not touch the `->add(...)` calls on
the group: `RoleMiddleware` is added first and `AuthMiddleware` last, so auth runs
outermost (401 before 403).

### Step 7 — Tests

**7a. `tests/Unit/Service/TicketExportServiceTest.php` (new, no database)**

Extends `PHPUnit\Framework\TestCase`. Parse CSV output in tests with `fgetcsv` /
`str_getcsv` passing `',', '"', ''` explicitly.

- `toCsv([])` returns exactly the header line.
- Header equals `TicketExportService::COLUMNS`, which equals the ticket's column list
  written out literally in the test.
- A row whose keys are in a scrambled order still comes out in column order.
- `closed_at => null` becomes an empty last field.
- A subject containing a comma, a double quote and a newline round-trips unchanged.
- A subject starting with `=` (e.g. `=1+1`) comes out as `'=1+1`; a subject with `=` in
  the middle is unchanged.
- If PhpSpreadsheet was installed: `toXlsx()` output starts with the bytes `PK`.

**7b. `tests/Integration/Http/Admin/TicketExportControllerTest.php` (new)**

Namespace `App\Tests\Integration\Http\Admin`, **extends
`App\Tests\Support\SmokeTestCase`** (see M4). Use
`(new FixtureLoader($this->pdo))->seedMinimal()`, `$this->loginAs($id)` and
`$this->request('GET', $path)`. Each test runs in a transaction that is rolled back.

`seedMinimal()` gives five tickets, one per status, in id order: `Printer broken` (open,
`req1@test.local`, Technical), `Invoice question` (new, `req2@test.local`, Billing),
`General question` (pending, req1, General), `Resolved one` (resolved, req2, Technical),
`Closed one` (closed, req1, General). It returns the ids under `admin`, `agents`,
`requesters`, `tickets`.

Add a small private helper that splits the body on `"\n"` and `str_getcsv`s each line
(the fixtures contain no embedded newlines).

Required by the ticket:

1. **CSV without filter** — admin, `GET /api/admin/tickets/export` → 200; `Content-Type`
   is `text/csv`; `Content-Disposition` starts with `attachment`; header + 5 data rows;
   the `id` column equals `$ids['tickets']` in order.
2. **Column order** — header row is exactly
   `['id','subject','status','requester_email','category','created_at','closed_at']`, and
   the first data row is `[id, 'Printer broken', 'open', 'req1@test.local', 'Technical',
   <created_at read from the DB for that id>, '']`.
3. **CSV with filter** — `?status=closed` → header + exactly 1 row, subject `Closed one`,
   status `closed`.
4. **403 for the requester role** — `loginAs($ids['requesters'][0])` → 403. Add the same
   for `$ids['agents'][0]`.
5. **401 without a session** — no `loginAs()` → 401, `Content-Type: application/json`,
   body decodes to `['error' => 'unauthorized']`.

Additional:

6. `?status=bogus` → 422 with JSON error body.
7. `?format=pdf` → 422 with JSON error body.
8. No matches → header only: after seeding, run
   `UPDATE tickets SET status = 'open' WHERE status = 'new'` through `$this->pdo`, then
   `?status=new` → 200 with exactly one line.
9. XLSX (only if installed) — `?format=xlsx` → 200, the XLSX `Content-Type`,
   `Content-Disposition` starts with `attachment`, body starts with `PK`. Write the body
   to a temp file, load it with `\PhpOffice\PhpSpreadsheet\IOFactory::load()`, and assert
   row 1 equals the column list and there are 5 data rows. Cast cell values to string and
   treat `null` as `''` before comparing; delete the temp file in `finally`.
10. XLSX with filter — `?format=xlsx&status=closed` → 1 data row.

Do not edit existing tests, `FixtureLoader`, `SmokeTestCase` or `IntegrationTestCase`.

### Step 8 — Verify

```bash
./vendor/bin/phpunit --testsuite Unit
composer test
composer stan
```

- All tests from the step 0 baseline still pass, plus the new ones.
- `composer stan` reports no errors (level 6, `src/` only).
- Check `git status`: the only changed or new files are the ones listed below.

### Step 9 — `REPORT.md` (project root, next to `composer.json`)

Sections **Done**, **Tests**, **Deviations**, **Unexpected**.

- **Tests**: the exact commands run and their real results (counts, failures). If
  something could not be run, say so.
- **Deviations** must contain at least:
  1. `closed_at` exported empty; the column does not exist (M1).
  2. `phpoffice/phpspreadsheet` was not a dependency and was added, with the resolved
     version and the transitive packages it pulled in (M2). Or: XLSX not delivered, and
     why.
  3. Export query lives in a new `TicketExportRepository` instead of `TicketRepository`,
     because an existing test forbids joins in that file (M3).
  4. The behaviours from "Decisions the ticket leaves open": 422 on invalid `status` /
     `format`, and the leading-quote formula neutralisation in CSV, which means such a
     cell differs by one character between CSV and XLSX.
- **Unexpected**: anything found along the way, including a failing baseline, a missing
  PHP extension, or a PhpSpreadsheet API that differs from step 3.

---

## Files

| File | Action |
|---|---|
| `composer.json`, `composer.lock` | changed by `composer require` |
| `src/Domain/Repository/TicketExportRepository.php` | new |
| `src/Domain/Service/TicketExportService.php` | new |
| `src/Http/Controller/Admin/TicketExportController.php` | new |
| `src/App.php` | two container entries + imports |
| `src/Http/Routes.php` | one route line |
| `tests/Unit/Service/TicketExportServiceTest.php` | new |
| `tests/Integration/Http/Admin/TicketExportControllerTest.php` | new |
| `REPORT.md` | new |

No database migration. No change to `TicketRepository.php`, the `Ticket` entity, any
middleware, any template, or any existing test.

Conventions for every new PHP file: `declare(strict_types=1);`, `final class`, PSR-12,
constructor property promotion with `private readonly`, English identifiers.
