# Implementation plan: tag tickets

Goal: agents can add a tag to a ticket, remove it again, and see a ticket's tags on the ticket page. Tags are short names (max 50 chars), a ticket has any number of tags, and a tag can be on many tickets.

Do the steps in the order given. Run `composer test` and `composer stan` at the end (the MariaDB container must be up: `docker compose up -d`). Every PHP file starts with `declare(strict_types=1);`, uses PSR-12, and English identifiers.

## Mismatches (ticket vs. code)

1. **There is no tag concept in the code.** No `tags` table, no join table, no entity, no repository, no package. Nothing to reuse and nothing to install. The "many tags per ticket, one tag on many tickets" requirement means a many-to-many design: a `tags` table plus a `ticket_tags` join table. Do not add a column to `tickets`.
2. **Existing migrations must not be edited.** `Migrator` records applied filenames, so an edited `001`–`015` file never reruns on a dev DB. The i18n strings live in the DB (`i18n_strings`, seeded by `014`/`015`), not in files. Add new strings in a new migration (step 1e), never in `014`/`015`.
3. **Removing a tag cannot use `DELETE /tickets/{id}/tags/{tagId}`.** `public/index.php` has no `BodyParsingMiddleware`, so DELETE/PUT requests have a null parsed body. `CsrfMiddleware` reads `_csrf` from the parsed body, so it would always answer 403. HTML forms cannot send DELETE anyway. Use `POST /tickets/{id}/tags/{tagId}/delete`, as the existing status change uses `POST /tickets/{id}/status`. Do not add the routes under `/api/`: that prefix skips CSRF, and the UI is plain HTML forms like the rest of the app.
4. **`TicketController` has a 4-argument constructor that existing tests call directly** (`TicketControllerTest::controller()` and `testIndexRendersSwedishLabels`). Adding a required 5th parameter would break them. Add the tag repository as an optional trailing parameter (`?TagRepository $tags = null`) and register `TicketController` explicitly in the container (step 6). Do not edit the existing tests to fit a new signature.
5. **"Agents" means roles `admin` and `agent`.** `RoleMiddleware(['admin', 'agent'])` already guards the status change. Use the same guard for add/remove. The role `requester` exists and today can open any ticket (no ownership check; this is existing behaviour, leave it). Tags like "billing-dispute" and "gdpr" are internal labels, so show the tags section only to `admin`/`agent`. Any test that renders `tickets/show.twig` and expects to see tags must pass a `user` request attribute with one of those roles.
6. **Case and whitespace.** The tables use `utf8mb4_unicode_ci`, which is case-insensitive, accent-insensitive and ignores trailing spaces. A `UNIQUE` index on `tags.name` therefore treats "GDPR", "gdpr" and "Gdpr" as one tag, and a `WHERE name = :name` lookup also matches all of them. Decision: trim the input, keep the spelling the first user typed, and let the collation make names unique. Do not lowercase.
7. **MariaDB runs in strict mode, so an over-long name fails with an SQL error, not a truncation.** Validate the length in PHP before touching the DB. Use `mb_strlen` (characters), never `strlen` (bytes): "ärende" is 6 characters but 7 bytes.
8. **There is no flash-message mechanism in use.** `partials/_flash.twig` exists but no controller sets `flash_message`. Follow the existing controllers: redirect (302) on success and return a bare 422/404 on bad input. Do not build flash support. Because of this, the flash strings seeded in `014`/`015` are not an example to follow.
9. **No transaction inside repositories.** `IntegrationTestCase::setUp()` already opens a transaction, and PDO does not nest transactions (`beginTransaction()` would throw "already an active transaction"). The repository methods below are each safe without a transaction, so don't add one.
10. **The N+1 guard test must keep passing.** `TicketControllerTest::testIndexIssuesExpectedQueryCount` asserts that `TicketController::index()` issues more than 20 queries. Do not touch `index()` and do not add tags to the ticket list. Tags are shown on the ticket page only.
11. **Test seeds.** `FixtureLoader::seedMinimal()` is documented and relied on as "5 tickets, 10 comments". Do not add tags to it. Tests create their own tags through `TagRepository`. No migration seeds rows into `tags`, so no `__test__.` prefix is needed for tag names (that convention applies to seeded tables such as `i18n_strings`). Do not assert on auto-increment ids across tests; they are not rolled back.

## Step 1. Database (4 migrations, `database/migrations/`)

The codebase's pattern is: create table, then indexes, then foreign keys, each in its own numbered file. `TestDatabase` and `tools/migrate.php` both run every `*.sql` in filename order, so no other wiring is needed.

a. `016_create_tags.sql`
```sql
CREATE TABLE tags (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_tags_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

b. `017_create_ticket_tags.sql`. The column types must be exactly `INT UNSIGNED`, matching `tickets.id` and `tags.id`, or the foreign keys in 019 fail.
```sql
CREATE TABLE ticket_tags (
    ticket_id INT UNSIGNED NOT NULL,
    tag_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (ticket_id, tag_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```
The composite primary key stops the same tag being attached twice to one ticket, and serves lookups by ticket.

c. `018_add_indexes_ticket_tags.sql`
```sql
CREATE INDEX idx_ticket_tags_tag ON ticket_tags (tag_id);
```

d. `019_add_fk_ticket_tags.sql` (two statements; the existing `012` does the same). Both cascade, so deleting a ticket or a tag cleans up the join rows.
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

e. `020_seed_i18n_strings_tags.sql`: one `INSERT INTO i18n_strings (locale, key_name, value) VALUES ...` with both locales (the table has `UNIQUE (locale, key_name)`, so every key needs to be unique per locale). Mirror the style of `014`/`015`.

| key | sv | en |
|---|---|---|
| `tags.title` | Taggar | Tags |
| `tags.empty` | Inga taggar ännu. | No tags yet. |
| `tags.form.name_label` | Tagg | Tag |
| `tags.form.submit` | Lägg till tagg | Add tag |
| `tags.remove` | Ta bort | Remove |

Do not create or edit migrations beyond these five. Dev databases may hold orphan `schema_migrations` rows from deleted files; if `php tools/migrate.php` reports a duplicate key, compare `schema_migrations` with `ls database/migrations/`.

## Step 2. Entity: `src/Domain/Entity/Tag.php`

Same shape as `Category`/`Comment`: `final class Tag` with a constructor using `public readonly` properties `?int $id`, `string $name`, `?DateTimeImmutable $createdAt = null`, and `public static function fromRow(array $row): self` (with the `@param array<string, mixed> $row` docblock; phpstan level 6 requires it) mapping `id`, `name`, `created_at`.

## Step 3. Repository: `src/Domain/Repository/TagRepository.php`

`final class TagRepository` with `__construct(private readonly PDO $pdo)`. Use prepared statements with named parameters, as the other repositories do. Methods:

- `findById(int $id): ?Tag`
- `findByName(string $name): ?Tag`. `WHERE name = :name`; matching is case-insensitive via the collation.
- `findByTicket(int $ticketId): array`. Docblock `@return list<Tag>`. `SELECT t.* FROM tags t INNER JOIN ticket_tags tt ON tt.tag_id = t.id WHERE tt.ticket_id = :ticket ORDER BY t.name ASC`.
- `attach(int $ticketId, string $name): Tag`. Gets or creates the tag, then links it. It is idempotent: attaching a tag that is already on the ticket changes nothing and does not error. Two statements, no transaction (mismatch 9):
  1. `INSERT INTO tags (name) VALUES (:name) ON DUPLICATE KEY UPDATE name = name`
  2. `$tag = $this->findByName($name) ?? throw new \RuntimeException('attach failed');`
  3. `INSERT INTO ticket_tags (ticket_id, tag_id) VALUES (:ticket, :tag) ON DUPLICATE KEY UPDATE ticket_id = ticket_id`
  4. return `$tag`.

  Do not use `INSERT IGNORE`: it would also swallow data-too-long and foreign-key errors. The `ON DUPLICATE KEY` form makes concurrent adds of the same new tag safe without a lock.
- `detach(int $ticketId, int $tagId): bool`. `DELETE FROM ticket_tags WHERE ticket_id = :ticket AND tag_id = :tag`; return `$stmt->rowCount() > 0`. Do not delete the `tags` row even if no ticket uses it any more (tags are a reusable vocabulary; cleaning up unused tags is out of scope).

## Step 4. Service: `src/Domain/Service/TagService.php`

Holds the business rules so the controller stays thin.

```php
final class TagService
{
    public const MAX_NAME_LENGTH = 50;

    public function __construct(private readonly TagRepository $tags) {}

    /** @throws \InvalidArgumentException when empty after trimming or longer than 50 characters */
    public static function normalize(string $raw): string

    /** @throws \InvalidArgumentException (via normalize) */
    public function addToTicket(int $ticketId, string $rawName): Tag   // normalize() then $this->tags->attach()

    public function removeFromTicket(int $ticketId, int $tagId): bool  // $this->tags->detach()
}
```
`normalize()` is `static` and has no DB access so it can be tested in the Unit suite (`TagRepository` is `final` and cannot be mocked). Trim with `preg_replace('/^\s+|\s+$/u', '', $raw)` so Unicode whitespace such as a non-breaking space is stripped as well (plain `trim()` only strips ASCII whitespace). Check the length with `mb_strlen($name) > self::MAX_NAME_LENGTH`. Exactly 50 characters is valid, 51 is not.

## Step 5. HTTP

### 5a. `src/Http/Controller/TagController.php`

`final class TagController`, constructor `(TicketRepository $tickets, TagService $tags)`. Same signature style as `CommentController` (`array $args` with `@param array<string,string> $args`).

- `add(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface`
  1. `$ticketId = (int) ($args['id'] ?? 0)`; if `$this->tickets->findById($ticketId) === null` return 404.
  2. Read the parsed body the way `CommentController::create` does: `$body = $request->getParsedBody(); $raw = is_array($body) ? (string) ($body['name'] ?? '') : '';`
  3. `try { $this->tags->addToTicket($ticketId, $raw); } catch (\InvalidArgumentException) { return $response->withStatus(422); }`
  4. Return `302` with `Location: /tickets/{$ticketId}`.
- `remove(...)`: same ticket check (404), `$tagId = (int) ($args['tagId'] ?? 0)`; if `removeFromTicket()` returns false, return 404 (the tag is not on this ticket); otherwise 302 to `/tickets/{$ticketId}`.

The controller does not check the role: the route middleware does (5c).

### 5b. `src/Http/Controller/TicketController.php` (change `show()` only)

- Add a trailing constructor parameter `private readonly ?TagRepository $tags = null` (after `Twig $twig`) and the `use App\Domain\Repository\TagRepository;` import.
- In `show()`, add `'tags' => $this->tags?->findByTicket($id) ?? [],` to the Twig context. Change nothing else, in particular not `index()`.

### 5c. `src/Http/Routes.php`

Inside the authenticated `''` group, next to the status route, add the two routes (and `use App\Http\Controller\TagController;`):
```php
$g->post('/tickets/{id}/tags', [TagController::class, 'add'])
    ->add(new RoleMiddleware(['admin', 'agent']));
$g->post('/tickets/{id}/tags/{tagId}/delete', [TagController::class, 'remove'])
    ->add(new RoleMiddleware(['admin', 'agent']));
```
Do not add any middleware to the global stack. CSRF is already applied to all POSTs outside `/api/`; the forms in step 7 must therefore send the `_csrf` field.

## Step 6. Container: `src/App.php`, `buildContainer()`

Add (with the matching `use` lines), next to the other repositories and services:
```php
$container->set(TagRepository::class, fn(Container $c) => new TagRepository($c->get(PDO::class)));
$container->set(TagService::class, fn(Container $c) => new TagService($c->get(TagRepository::class)));
$container->set(TicketController::class, fn(Container $c) => new TicketController(
    $c->get(TicketRepository::class),
    $c->get(UserRepository::class),
    $c->get(CategoryRepository::class),
    $c->get(Twig::class),
    $c->get(TagRepository::class),
));
```
The explicit `TicketController` entry guarantees the optional `$tags` argument is really injected (don't rely on autowiring of an optional parameter). `TagController` needs no entry: like `CommentController`, it is autowired from the entries above. Don't read `$_SESSION` anywhere at container-build time.

## Step 7. Template: `templates/tickets/show.twig`

Insert a new section after the description `<section>` and before the change-status block, gated on role:

```twig
{% if user and user.role in ['admin', 'agent'] %}
    <section class="pt-4 border-t border-gray-200">
        <h2 class="text-sm font-semibold text-gray-700 mb-2">{{ t('tags.title') }}</h2>
        {% if tags is empty %}
            <p class="text-sm text-gray-600">{{ t('tags.empty') }}</p>
        {% else %}
            <ul class="flex flex-wrap gap-2 mb-3">
                {% for tag in tags %}
                    <li class="inline-flex items-center gap-1 bg-gray-100 rounded px-2 py-0.5 text-xs">
                        <span>{{ tag.name }}</span>
                        <form method="post" action="/tickets/{{ ticket.id }}/tags/{{ tag.id }}/delete">
                            <input type="hidden" name="_csrf" value="{{ csrf_token }}">
                            <button type="submit" class="text-gray-500 hover:text-red-700"
                                    aria-label="{{ t('tags.remove') }} {{ tag.name }}">×</button>
                        </form>
                    </li>
                {% endfor %}
            </ul>
        {% endif %}
        <form method="post" action="/tickets/{{ ticket.id }}/tags" class="flex gap-2">
            <input type="hidden" name="_csrf" value="{{ csrf_token }}">
            <input type="text" name="name" maxlength="50" required
                   aria-label="{{ t('tags.form.name_label') }}"
                   class="border border-gray-300 rounded px-3 py-2 text-sm">
            <button type="submit" class="bg-blue-600 text-white text-sm rounded px-3 py-2 hover:bg-blue-700">
                {{ t('tags.form.submit') }}
            </button>
        </form>
    </section>
{% endif %}
```
Plain forms, no Alpine. This avoids the existing Alpine pitfalls (the page's confirm modal is scoped to the status form, and the nav has a logout form that comes first in the DOM). Twig autoescape is on, so tag names are escaped with `{{ }}`; never use `|raw`. `maxlength="50"` is only a convenience, and the server-side check in `TagService` is the real rule.

## Step 8. Tests (write them alongside the code above; follow the existing styles)

All new test files use `declare(strict_types=1)` and the `App\Tests\...` namespaces. Integration tests extend `App\Tests\Support\IntegrationTestCase` (transaction + rollback per test; `$this->pdo`), not plain `TestCase`. Use `FixtureLoader::seedMinimal()` for users, categories and tickets.

1. **Extend `tests/Integration/SchemaTest.php`**: assert `tags` and `ticket_tags` are in `SHOW TABLES`; `ticket_tags` columns contain `ticket_id`, `tag_id`; a test that inserting a `ticket_tags` row for a non-existent ticket/tag throws `\PDOException` (same pattern as `testForeignKeysAreEnforced`); a test that inserting two `tags` rows whose names differ only in case throws `\PDOException` (unique + collation).
2. **`tests/Unit/Service/TagServiceTest.php`** (Unit suite, calls `TagService::normalize()` statically): trims surrounding spaces; keeps case ("GDPR" stays "GDPR"); keeps hyphens and dots ("release-1.5"); a 50-character name passes; a 51-character name throws; a 50-character multibyte name such as `str_repeat('ä', 50)` passes (this proves `mb_strlen` is used); empty string, whitespace-only string and a string of non-breaking spaces throw `\InvalidArgumentException`.
3. **`tests/Integration/Repository/TagRepositoryTest.php`**: `attach` creates the tag and links it and `findByTicket` returns it; attaching the same name twice leaves one `ticket_tags` row and one `tags` row; attaching "GDPR" after "gdpr" reuses the existing tag (same id, one `tags` row); the same tag on two tickets shares one `tags` row and `findByTicket` returns it for both; one ticket with several tags returns them ordered by name; `findByTicket` for a ticket without tags returns `[]`; `detach` returns true and removes only the link for that ticket (the other ticket keeps the tag, the `tags` row remains); `detach` of a tag that is not on the ticket returns false; deleting a ticket (`DELETE FROM tickets WHERE id = ...`) removes its `ticket_tags` rows; `findByName` is case-insensitive.
4. **`tests/Integration/Http/TagControllerTest.php`**: construct `new TagController(new TicketRepository($this->pdo), new TagService(new TagRepository($this->pdo)))`, call the actions directly like `CommentControllerTest` does, and cover: `add` returns 302 with `Location: /tickets/{id}` and stores the tag; `add` with an empty name returns 422 and stores nothing; `add` with a 51-character name returns 422; `add` for an unknown ticket id returns 404; `add` twice with the same name returns 302 both times and stores one link; `remove` returns 302 and deletes the link; `remove` for a tag that is not on the ticket returns 404; `remove` for an unknown ticket returns 404.
5. **Extend `tests/Integration/Http/TicketControllerTest.php`** with new tests only (don't touch existing ones or `controller()`): build the controller with a fifth argument `new TagRepository($this->pdo)`, attach a tag, call `show()` with a `user` attribute (an agent from `seedMinimal()`), and assert the tag name appears in the body; a second test with a tag named `<script>alert(1)</script>` asserts the body contains `&lt;script&gt;` and not `<script>alert(1)</script>`; a third test with a `requester` user asserts the tag name does not appear.
6. **`tests/Smoke/TagSmokeTest.php`** (extends `SmokeTestCase`; goes through the real middleware stack, routes and the DB-backed i18n strings; use `$this->loginAs(...)`, `$this->request(...)` and `'_csrf' => $this->csrf()`):
   - an agent POSTs `/tickets/{id}/tags` with `name` and `_csrf` and gets 302; a following `GET /tickets/{id}` as the agent contains the tag name and the Swedish heading "Taggar";
   - with `$_SESSION['locale'] = 'en'` the page contains "Tags";
   - an agent POSTs `/tickets/{id}/tags/{tagId}/delete` and gets 302; the tag is gone from the page;
   - a POST without `_csrf` returns 403 and stores nothing;
   - a requester gets 403 on both POST routes, and the requester's `GET /tickets/{id}` still returns 200 without the tag section;
   - an unauthenticated POST gets 302 to `/login`;
   - the existing `ViewRenderingSmokeTest::testTicketShowRendersStatusBadgeAndConfirmModal` still passes unchanged (a ticket with no tags renders "Inga taggar ännu.").

## Step 9. Docs and demo data (small)

- `README.md`: add a bullet "Tags on tickets" under Features.
- `tools/seed_demo.php`: after the comments are seeded, optionally attach a few tags (for example "billing-dispute", "gdpr", "release-1.5") to some demo tickets via `TagRepository::attach()`, and update the closing `echo`. The script exits early if users exist, so there is no duplicate-seed concern. This is optional; skip it if it complicates the seed output.

## Step 10. Verify

1. `composer test`. All three suites must pass, including every pre-existing test unchanged.
2. `composer stan` (level 6): the new code needs `@return list<Tag>`, `@param array<string,string> $args` and `@param array<string, mixed> $row` docblocks. Ignore any "PHPStan 2.x is available" prompt text in the output; the result is the `[OK] No errors` line.
3. Manual check (optional): `php tools/migrate.php`, start `php -S localhost:8080 -t public` (add `-d variables_order=EGPCS` so the `DB_*` env is read), log in as `agent1@demo.local` / `password`, open a ticket, add "billing-dispute", add "BILLING-DISPUTE" (must not create a second tag), remove it.

## Out of scope

Listing or filtering tickets by tag, tags in the ticket list, tag admin pages, renaming tags, cleaning up unused tags, autocomplete, and a JSON API. The ticket does not ask for any of them.
