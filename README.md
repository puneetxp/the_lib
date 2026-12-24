# the_lib

Dependencies Library for the THE framework.

## Database

MySQL/MariaDB (default) or PostgreSQL through PDO. Needs the `pdo_mysql` or
`pdo_pgsql` extension. Configure with constants or environment variables:
`dbdriver` (`mysql` or `postgres`), `dbhost`, `dbport`, `dbuser`, `dbpwd`,
`dbname`. Lowercase and uppercase constant names both work.

All models share one connection, opened on the first query.

## Settings from a .env file

`The\Env::load($file, ...)` reads the first file that exists and defines a lower-case constant
for each `KEY=value` line (`DBHOST` becomes `dbhost`), so projects need no `env.php`. Keys are
the constant names above plus `HOST`, `SSLHOST`, `SAMESITE`, `HTTPONLY`, `SECURE`, `CORS`,
`CORS_ORIGINS`; unquoted `true`/`false` become booleans; `"…"` and `'…'` keep spaces and `#`.
A constant that is already defined is kept. It returns the path it loaded, or `null`.

```php
require __DIR__ . '/vendor/autoload.php';
\The\Env::load(dirname(__DIR__) . '/.env', __DIR__ . '/.env') or exit('No .env file');
```

Keep `.env` above the web root, or refuse it in `.htaccess`. Test: `php tests/env_test.php`.

## Search engines and sharing

`The\Seo` writes the description, canonical link, Open Graph and Twitter tags and JSON-LD of a page,
and `sitemap.xml`. Give the model of every public page `"additional": ["seo_full"]` (compile-php
0.3.1 or newer). A page made of sections (`page_block`) gets its description, picture and questions
from them; what the admin writes in the columns comes first.

```php
$seo = new \The\Seo('https://example.com', 'Example', '/logo.png', ['@type' => 'LocalBusiness', 'telephone' => '+91…']);
$data = $seo->page($page, $blocks);                    // rows of pages and page_blocks
echo '<title>' . htmlspecialchars($data['title']) . '</title>' . $seo->head($data);
$seo->problem($_POST);                                 // before saving: a message, or null
$seo->sitemap([['path' => '/about', 'changed' => $page['updated_at'], 'row' => $page]]);
```

For another record (a product): `Seo::written($row, ['title' => …, 'description' => …]) + ['canonical' => $path, 'type' => 'ItemPage', 'schema' => [$product]]`.
Test: `php tests/seo_test.php`.

## Querying through models

```php
Book_stock::where(['publish' => 1, 'enable' => 1])
    ->whereHas('book', ['public_listing' => 1])
    ->whereHas('product', fn ($p) => $p->where(['enable' => 1]))
    ->orderBy('id')
    ->limit(50)
    ->get();
```

- **Chaining:** `where`, `whereHas`, `whereNotHas`, `orderBy` and `limit` can start a query (`User::where(...)`) or continue one (`->where(...)`).
- **Joins:** `withJoin(['rel'])` loads relations with a LEFT JOIN generated from the relations map, using the chain built so far.
- **`toSQL()`:** returns the SQL and params without running them.

Every adapter of the framework (Deno, PHP, ...) builds the same SQL for the same chain. `spec/query_cases.json` is the shared contract; it is the same file as the_deno's `spec/query_cases.json`.

**Tests:**
- `php tests/spec_test.php` replays the spec and needs no database.
- `DBTEST=1 ... php tests/db_test.php` runs the models against a real MySQL or PostgreSQL server. See the file header for the exact command.

## Passwords and CORS (the same in every adapter)

`spec/auth_cases.json` holds the cases for both. The file is the same in the_deno, the_lib and the_go, and each adapter's tests read it.

**Passwords:** bcrypt, cost 10. A hash made by any adapter logs in through the others.
- Old unsalted SHA3-256 hashes (the_deno base64, the_lib hex) still log in, and are replaced by bcrypt at that login.
- Any length works: bcrypt reads only 72 bytes, so a password over 72 bytes is first reduced to base64(SHA3-256(password)), 44 characters. Every byte counts (a long Hindi passphrase is fine), and the stored hash is still a plain bcrypt string.
- A new password must have 6 to 128 characters (Unicode characters, not bytes). The messages, "Password must be at least 6 characters" and "Password is too long", say nothing about how passwords are stored.

**CORS:** a switch, off by default.

| Setting | Effect |
| --- | --- |
| `CORS` unset or `off` | no other site may call the API with cookies; same-origin setups need nothing |
| `CORS=on` | other sites may: any origin, for development |
| `CORS=on` with `CORS_ORIGINS=https://a.com,https://b.com` | only those origins, for production |

In PHP these settings are the constants `cors` and `cors_origins` (in env.php), or the environment variables. `The\Password` and `The\Cors` implement them. Tests: `php tests/auth_spec_test.php`, plus `DBTEST=1 ... php tests/auth_db_test.php`.
