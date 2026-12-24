# Implementation plan: tag tickets

Goal: agents can add a tag to a ticket, remove it again, and see a ticket's tags on the ticket page.
A ticket has any number of tags. A tag can sit on many tickets. A tag is a short name, at most 50 characters.

This plan is written for someone who has not read the code. Everything below was checked against the repository.
Do the steps in the order given. Run `composer test` and `composer stan` after each numbered step.
The database must be running (`docker compose up -d`, MariaDB on port 3307).

## Mismatches (ticket vs. code)

1. **Nothing for tags exists yet.**
   There is no tags table, entity, repository, route or template.
   Everything is new, including the database change below.

2. **"Agents" and roles.**
   The `users.role` enum is `admin | agent | requester`.
   The existing mutating ticket action (`POST /tickets/{id}/status`) is limited with `new RoleMiddleware(['admin', 'agent'])`.
   Do the same for adding and removing tags.
   Viewing a ticket (`GET /tickets/{id}`) is open to every logged-in user, including requesters.
   Requesters therefore see tags but get no add or remove controls, and their POSTs get 403.

3. **"Remove a tag" must NOT be an HTTP `DELETE` route.**
   - `Routes.php` only uses GET and POST.
   - There is no `BodyParsingMiddleware`, so `DELETE`/`PUT` requests have a `null` parsed body.
   - `CsrfMiddleware` reads `_csrf` from the parsed body, so any DELETE would always get 403.
   - Plain HTML forms cannot send DELETE anyway.
   - Use `POST /tickets/{id}/tags/{tagId}/remove`.
   - Do not put the routes under `/api/`. That path is exempt from CSRF checks and is reserved for JSON, and this feature is server-rendered HTML like the rest of the app.

4. **Tag names are unique case-insensitively, whether or not you want it.**
   - All tables use `utf8mb4_unicode_ci`.
   - That collation is case-insensitive, accent-insensitive (`e` = `é`) and ignores trailing spaces.
   - A `UNIQUE` index on `tags.name` therefore treats `GDPR`, `gdpr` and `gdpr ` as the same tag.
   - The ticket's examples are lowercase.
   - **Normalise every name by trimming it and lowercasing it with `mb_strtolower` before it touches the database.**
   - Keep the collation as it is, to stay consistent with the other tables.
   - Accept the accent folding (`resume` and `résumé` are one tag). Pin it with a test so it is a known behaviour.

5. **"50 characters" means characters, not bytes.**
   - Validate with `mb_strlen($name)`, never `strlen`. `strlen` would reject a 30-letter Swedish name full of `å/ä/ö`.
   - The column is `VARCHAR(50)` under `utf8mb4`, which counts characters, so it matches.
   - MariaDB 10.11 runs in strict mode, so an over-long insert throws a `PDOException`.
   - Validate in PHP first so the user gets a clean 422.

6. **"See a ticket's tags when they open it"** means the ticket detail page, `GET /tickets/{id}` rendered by `templates/tickets/show.twig`.
   It does not mean the status value `open`.
   Do not change the ticket list (`tickets/index.twig`) or the comments page.
   `TicketControllerTest` has a test that counts the queries behind `index()`. Leave that action untouched.

7. **UI strings live in the database, not in files.**
   - `t('key')` reads `i18n_strings`, which is seeded by migrations `014_seed_i18n_strings_sv.sql` and `015_seed_i18n_strings_en.sql`.
   - **Do not edit 014 or 015.**
   - The `Migrator` records applied files by filename, so an edited 014 would never be re-applied on an existing dev database.
   - Add new seed migrations (016 to 020 below) instead.
   - A missing key does not error. `t()` returns the key itself, so check the text visually.
   - The test helper `IntegrationTestCase::createTwig()` loads no strings, so labels render as raw keys there.
   - Controller tests should therefore assert on tag names, not on labels.
   - To assert real Swedish text, copy the `I18nLoader` + `I18nExtension` setup from `CommentControllerTest::testCommentsViewRendersSwedishLabels`.

8. **`TicketController` constructor changes.**
   - It has no tag dependency today, and it gets one in step 7.
   - `tests/Integration/Http/TicketControllerTest.php` builds the controller by hand in two places: `testIndexRendersSwedishLabels` and the `controller()` helper.
   - Both must get the new constructor argument.
   - Production wiring is PHP-DI, and `TicketController` is not registered explicitly, so it is autowired.
   - Autowiring will find `TagRepository` once step 6 registers it.

9. **Do not copy `TicketController::changeStatus`'s style.**
   Its transition rules sit inline in the controller.
   `CLAUDE.md` says business logic belongs in `src/Domain/Service/`, so tag rules go in a `TagService`.

## Design decisions (already made)

- **Schema.** Two tables.
  - `tags`: `id`, `name` (unique), `created_at`.
  - `ticket_tags`: a join table with composite primary key `(ticket_id, tag_id)`.
  - Both foreign keys use `ON DELETE CASCADE`. Deleting a ticket removes its tag links but not the tags.
  - Foreign keys are added in a separate migration, as in 008 to 012.
- **Orphan tags** (tags no ticket uses any more) are kept.
  Tags are reusable names, and no feature deletes them.
- **Adding is idempotent.**
  Adding a tag that is already on the ticket is a no-op that still redirects, with no error and no duplicate.
  Adding a name that exists on another ticket reuses the same `tags` row.
- **Removing is idempotent.**
  If the ticket exists, redirect even when the tag was not attached.
  A missing ticket gives 404.
- **Responses follow the existing bare-status style.**
  This is the same as `CommentController` and `TicketController`: 404 for a missing ticket, 422 for an invalid name, and 302 to `/tickets/{id}` on success.
  There are no flash messages. No code in `src/` uses flash.
- **Do not wrap repository or service code in `beginTransaction()`.**
  The integration tests already run inside a transaction, and PDO throws on nested `beginTransaction`.
  Every statement below is individually idempotent, so no transaction is needed.
- **Display order** is alphabetical by name.

## Steps

### 1. Migrations (`database/migrations/`)

Create these files. The numbering continues from `015`, and `TestDatabase` and `Migrator` both apply files in sorted filename order.
Follow the style of the existing files: InnoDB, `utf8mb4`, `utf8mb4_unicode_ci`, `INT UNSIGNED` ids.

**`016_create_tags.sql`**
```sql
CREATE TABLE tags (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_tags_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

**`017_create_ticket_tags.sql`**
```sql
CREATE TABLE ticket_tags (
    ticket_id INT UNSIGNED NOT NULL,
    tag_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (ticket_id, tag_id),
    KEY idx_ticket_tags_tag (tag_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```
The primary key serves lookups by ticket. The extra key serves lookups by tag, which the future "group related tickets" feature needs, and it is needed by the foreign key anyway.

**`018_add_fk_ticket_tags.sql`** (two statements, like `012`)
```sql
ALTER TABLE ticket_tags
    ADD CONSTRAINT fk_ticket_tags_ticket
    FOREIGN KEY (ticket_id) REFERENCES tickets(id)
    ON DELETE CASCADE ON UPDATE CASCADE;

ALTER TABLE ticket_tags
    ADD CONSTRAINT fk_ticket_tags_tag
    FOREIGN KEY (tag_id) REFERENCES tags(id)
    ON DELETE CASCADE ON UPDATE CASCADE;
```

**`019_seed_i18n_strings_tags_sv.sql`** and **`020_seed_i18n_strings_tags_en.sql`**
- Use the same `INSERT INTO i18n_strings (locale, key_name, value) VALUES (...)` shape as 014 and 015.
- Use one file per locale. Put `'sv'` rows in 019 and `'en'` rows in 020.
- Keys:

| key | sv | en |
|---|---|---|
| `tags.title` | Etiketter | Tags |
| `tags.empty` | Inga etiketter. | No tags. |
| `tags.form.name_label` | Ny etikett | New tag |
| `tags.form.submit` | Lägg till | Add |
| `tags.remove` | Ta bort etikett %name% | Remove tag %name% |

`%name%` is substituted by `t('tags.remove', {name: tag.name})`. `I18nExtension::t` supports params.

Apply to the dev DB with `php tools/migrate.php`. The test DB is rebuilt from the files on every PHPUnit run.
If the dev DB complains about a duplicate key or orphaned `schema_migrations` rows, compare that table with `ls database/migrations/`.

### 2. Entity: `src/Domain/Entity/Tag.php`

Copy the shape of `Comment.php`.
- `final class Tag`, `declare(strict_types=1)`.
- Public readonly constructor properties: `?int $id`, `string $name`, `?DateTimeImmutable $createdAt = null`.
- `public static function fromRow(array $row): self`, with the `@param array<string, mixed> $row` docblock and the same `isset(...) ? ... : null` handling of `id` and `created_at`.

### 3. Service: `src/Domain/Service/TagService.php`

Holds the rules. Constructor: `private readonly TagRepository $tags`.

- `public const MAX_NAME_LENGTH = 50;`
- `public static function normalizeName(string $raw): string`
  - `trim` it, then `mb_strtolower($name, 'UTF-8')`.
  - Throw `\InvalidArgumentException` if the result is `''`.
  - Throw `\InvalidArgumentException` if `mb_strlen($name, 'UTF-8') > self::MAX_NAME_LENGTH`.
  - Return the normalised name.
  - It is static and pure, so it can be unit-tested without a database.
  - Internal spaces and punctuation are allowed (`release-1.5` must work). Do not restrict the character set.
- `public function addToTicket(int $ticketId, string $rawName): Tag`
  - Normalise, call `TagRepository::findOrCreate`, then `TagRepository::attach`, and return the `Tag`.
  - The caller must already have checked that the ticket exists.
- `public function removeFromTicket(int $ticketId, int $tagId): void`
  - Delegates to `TagRepository::detach`.
- `public function forTicket(int $ticketId): array`
  - `@return list<Tag>`.
  - Delegates to `TagRepository::findByTicket`.

### 4. Repository: `src/Domain/Repository/TagRepository.php`

Copy the style of `CommentRepository`: `final`, `private readonly PDO $pdo`, prepared statements with named placeholders.

- `findById(int $id): ?Tag`
- `findOrCreate(string $name): Tag`
  - Expects an already-normalised name.
  - Run `INSERT INTO tags (name) VALUES (:name) ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)`.
  - Then `findById((int) $this->pdo->lastInsertId())`, and throw `\RuntimeException('insert failed')` if null, like the other repositories.
  - This is safe when two agents add the same new tag at once, and it returns the existing row for an existing name, even one whose stored casing differs.
- `attach(int $ticketId, int $tagId): void`
  - `INSERT INTO ticket_tags (ticket_id, tag_id) VALUES (:ticket, :tag) ON DUPLICATE KEY UPDATE ticket_id = ticket_id`.
  - Do not use `INSERT IGNORE`. It would also hide foreign-key failures.
- `detach(int $ticketId, int $tagId): void`
  - `DELETE FROM ticket_tags WHERE ticket_id = :ticket AND tag_id = :tag`.
- `findByTicket(int $ticketId): array`
  - `@return list<Tag>`.
  - `SELECT t.* FROM tags t JOIN ticket_tags tt ON tt.tag_id = t.id WHERE tt.ticket_id = :ticket ORDER BY t.name ASC`.
  - Map with `array_map(Tag::fromRow(...), $stmt->fetchAll())`.

PHPStan runs at level 6 over `src/`. Every array return or param needs a `@return` / `@param` docblock.

### 5. Controller: `src/Http/Controller/TagController.php`

Thin controller, like `CommentController`.
Constructor: `TicketRepository $tickets`, `TagService $tagService`.
Action signatures match the existing ones: `(ServerRequestInterface $request, ResponseInterface $response, array $args)`, with `@param array<string,string> $args`.

- `add`
  - `$ticketId = (int) ($args['id'] ?? 0)`. Return `404` if `$this->tickets->findById($ticketId) === null`.
  - Read `$body = $request->getParsedBody()` and `$name = is_array($body) ? (string) ($body['name'] ?? '') : ''`.
  - Call `$this->tagService->addToTicket($ticketId, $name)` inside `try`. On `\InvalidArgumentException`, return `422`.
  - On success, return `302` with `Location: /tickets/{$ticketId}`.
- `remove`
  - Same 404 check. Read `(int) ($args['tagId'] ?? 0)` and call `removeFromTicket`.
  - Return `302` to `/tickets/{$ticketId}`.

### 6. Wiring

**`src/App.php`**, in `buildContainer()`, next to the other repositories and services:
```php
$container->set(TagRepository::class, fn(Container $c) => new TagRepository($c->get(PDO::class)));
$container->set(TagService::class, fn(Container $c) => new TagService($c->get(TagRepository::class)));
```
Add the matching `use` lines. `TagController` is autowired, like `TicketController`.

**`src/Http/Routes.php`**
- Add `use App\Http\Controller\TagController;`.
- Inside the authenticated group, after the status route, add:
```php
$g->post('/tickets/{id}/tags', [TagController::class, 'add'])
    ->add(new RoleMiddleware(['admin', 'agent']));
$g->post('/tickets/{id}/tags/{tagId}/remove', [TagController::class, 'remove'])
    ->add(new RoleMiddleware(['admin', 'agent']));
```
`CsrfMiddleware` is global, so the forms must send a hidden `_csrf` field.

### 7. Show tags on the ticket page

**`src/Http/Controller/TicketController.php`**
- Add `private readonly TagRepository $tags` as the **last** constructor argument, after `Twig`.
- In `show()`, add `'tags' => $this->tags->findByTicket($id),` to the context array.
- Do not touch `index()`, `create()` or `changeStatus()`.

**`tests/Integration/Http/TicketControllerTest.php`**
- Add `new TagRepository($this->pdo)` as the fourth argument in both `new TicketController(...)` calls (`testIndexRendersSwedishLabels` and `controller()`).
- Add the `use` line.

**`templates/tickets/show.twig`**
- Insert a new `<section>` between the description section and the `{% if user and user.role in ['admin', 'agent'] %}` status block. Match the existing Tailwind class style.
- Inside it:
  - A heading `<h2 class="text-sm font-semibold text-gray-700 mb-1">{{ t('tags.title') }}</h2>`.
  - If `tags is empty`, show `{{ t('tags.empty') }}`.
  - Otherwise, render one chip per tag with `{{ tag.name }}`.
  - Tag names are user input. Rely on Twig auto-escaping and never use `|raw`.
- For `user and user.role in ['admin', 'agent']` only, per tag, add a small POST form:
  - `action="/tickets/{{ ticket.id }}/tags/{{ tag.id }}/remove"`
  - hidden `_csrf` = `{{ csrf_token }}`
  - a submit button labelled `×`, with `aria-label="{{ t('tags.remove', {name: tag.name}) }}"`.
- For the same roles, add one form below the chips:
  - `method="post" action="/tickets/{{ ticket.id }}/tags"`
  - hidden `_csrf`
  - `<input type="text" name="name" maxlength="50" required>` with a `<label>` using `t('tags.form.name_label')`
  - a submit button using `t('tags.form.submit')`
- Plain forms are enough. No Alpine is needed.

### 8. Tests

Follow the conventions in the existing tests: `declare(strict_types=1)`, namespace under `App\Tests\...`, and extend `IntegrationTestCase` (it opens and rolls back a transaction per test) or `SmokeTestCase`.
Get data from `(new FixtureLoader($this->pdo))->seedMinimal()`.
Do **not** change `seedMinimal()`, since its docblock and other tests rely on the fixed data.
Tests that insert rows into seeded tables must not collide with seeded UNIQUE values. No tags are seeded by migrations, so plain names are safe.
`seedMinimal()` returns `admin`, `agents[]`, `requesters[]` and `tickets[]` (5 tickets).

1. **`tests/Unit/Service/TagServiceTest.php`**, no database, for `TagService::normalizeName`:
   - trims and lowercases (`'  GDPR '` → `'gdpr'`);
   - keeps `release-1.5` and `billing-dispute` as they are;
   - a 50-character name is accepted, and a 51-character name throws;
   - a 50-character name made of `å` (multi-byte) is accepted, which proves `mb_strlen` is used;
   - `''` and `'   '` throw.
2. **`tests/Integration/Repository/TagRepositoryTest.php`**
   - `findOrCreate` creates a tag, and a second call with the same name returns the same id.
   - `findOrCreate('GDPR')` after `'gdpr'` returns the same row (the collation behaviour from Mismatch 4). `resume` and `résumé` are also one tag.
   - `attach` twice leaves exactly one `ticket_tags` row.
   - One tag attached to two tickets: `findByTicket` for each returns it, and only one `tags` row exists.
   - A ticket with several tags returns them sorted by name. A ticket with none returns `[]`.
   - `detach` removes only that link. The other ticket keeps the tag, and the `tags` row still exists.
   - `detach` of a link that does not exist is a no-op.
   - Deleting a ticket (`DELETE FROM tickets WHERE id = ...`) removes its `ticket_tags` rows (cascade) but not the tag.
   - `attach` with a non-existent ticket id throws `\PDOException`.
3. **`tests/Integration/Service/TagServiceTest.php`**
   - `addToTicket` normalises, creates and attaches, and returns the `Tag`.
   - It is idempotent.
   - An invalid name throws `\InvalidArgumentException` and writes nothing.
   - `removeFromTicket` and `forTicket` behave as described.
   - Name this class differently from the unit one (e.g. `TagServiceIntegrationTest`), because PHPUnit and PSR-4 need unique class names even across directories.
4. **`tests/Integration/Http/TagControllerTest.php`**, in the style of `CommentControllerTest` (call the controller directly with `ServerRequestFactory` / `ResponseFactory`, and pass the `user` attribute for roles):
   - `add` returns 302 with `Location: /tickets/{id}` and the tag appears in `tags` / `ticket_tags`.
   - `add` with an empty name returns 422. A 51-character name returns 422. A name that is only whitespace returns 422.
   - `add` on an unknown ticket returns 404.
   - `remove` returns 302 and removes the link.
   - `remove` on an unknown ticket returns 404.
   - `remove` of a tag that is not on the ticket still returns 302.
5. **`tests/Smoke/TicketTagsSmokeTest.php`** (extends `SmokeTestCase`, goes through the real middleware stack). Use `loginAs(...)` and send `'_csrf' => $this->csrf()` in each POST body.
   - An agent POSTs `/tickets/{id}/tags` with `name` = `GDPR`. The response is 302. Then `GET /tickets/{id}` returns 200 and contains `gdpr`.
   - The agent adds a second tag and removes the first with `POST /tickets/{id}/tags/{tagId}/remove`. The page shows only the second.
   - A requester POSTing to either route gets 403. The same requester `GET`ting the ticket sees the tags but no add form (assert that the `name="name"` input is absent).
   - A POST without `_csrf` gets 403.
   - A tag named `<script>alert(1)</script>` (under 50 characters) is rendered escaped. The body contains `&lt;script&gt;` and not `<script>alert`.
   - Optional: with `$_SESSION['locale'] = 'en'`, the page contains `Tags`, and with the default locale it contains `Etiketter`. This exercises migrations 019 and 020.
6. **Extend `tests/Integration/SchemaTest.php`**: in `testAllCoreTablesExist`, add `assertContains('tags', $rows)` and `assertContains('ticket_tags', $rows)`.
   This test class does not use a transaction, so do not insert data in it.
7. **Keep existing tests green.**
   `TicketControllerTest` (including the N+1 query-count test), `ViewRenderingSmokeTest::testTicketShowRendersStatusBadgeAndConfirmModal` and `TicketLifecycleSmokeTest` must pass unchanged, apart from the constructor edit in step 7.

### 9. Demo data and docs (small, but do them)

- `tools/seed_demo.php`
  - After the tickets and comments are seeded, add a few tags (e.g. `billing-dispute`, `gdpr`, `release-1.5`).
  - Attach them to some tickets through `TagService` (or `TagRepository`).
  - Use the same style as the surrounding code, including its `echo "Seeding ...\n"` progress line.
  - The script exits early if users already exist, so test it on a fresh database.
- `README.md`: add the bullet "Tagging tickets" under **Features**.

### 10. Final check

- `composer test` passes with all three suites.
- `composer stan` reports no errors.
- Manual check (optional): on a fresh dev DB run `php tools/migrate.php && php tools/seed_demo.php`.
  Start the server with `php -S localhost:8080 -t public`.
  Log in as `agent1@demo.local` / `password`, open a ticket, add `GDPR` and see `gdpr`, then remove it.
  Log in as a requester and confirm the tags are visible with no controls.
