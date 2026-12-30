# SaaS / Multi-Account

If you run a SaaS where each customer has their own Hostpinnacle account, you can enable **multi-account** mode. Each tenant/user stores their own credentials in the database and sends SMS using their account. Single-account usage is unchanged.

## Enable SaaS

1. **Config:** In `config/hostpinnacle.php`, set `saas.enabled` to `true` (or set `HOSTPINNACLE_SAAS_ENABLED=true` in `.env`).

2. **Migration:** Publish and run the accounts table:

   ```bash
   php artisan vendor:publish --tag=hostpinnacle-migrations
   php artisan migrate
   ```

   ::: warning Migration and config
   The migration uses `saas.table`, `saas.owner_key` and `saas.owner_key_type` from config to create the table and owner column. **Set these values before running the migration.** Use `owner_key_type` = `uuid` or `string` if your owner model (e.g. User) has a UUID or string primary key. Do not change these after the migration has run—the model and database would no longer match, and you would need a new migration to alter the table.
   :::

3. **Routes (optional):** The package registers **API** and **Web** routes for CRUD on Hostpinnacle accounts when SaaS is enabled. You can turn them on/off in config:
   - **API routes** — JSON; for SPAs, mobile apps, or Vue/React calling the API (e.g. `api/hostpinnacle/accounts`). Use `saas.api_routes_enabled` and middleware such as `auth:sanctum`.
   - **Web routes** — same CRUD under `web` + `auth`; support form submissions (redirect + flash) or AJAX with `Accept: application/json`. Use `saas.web_routes_enabled`. Path prefix defaults to `hostpinnacle` (e.g. `hostpinnacle/accounts`).

   Build your own UI (Blade, Vue, SPA, etc.) and call these endpoints or use the `HostpinnacleAccount` model directly.

## Sending SMS as a stored account

Resolve the account (e.g. for the current user or tenant), then use the facade:

```php
use Itsmurumba\Hostpinnacle\Facades\Hostpinnacle;
use Itsmurumba\Hostpinnacle\Models\HostpinnacleAccount;

$account = HostpinnacleAccount::where('user_id', auth()->id())->first(); // or your owner key
$response = Hostpinnacle::for($account)->sendQuickSMS(['mobile' => '254720xxxxxx', 'msg' => 'Hello!']);
```

You can also pass `HostpinnacleCredentials` to `Hostpinnacle::for($credentials)` if you have a value object instead of a model.

`Hostpinnacle::for($account)` also gives you every account-administration client documented in
[Usage](/guide/usage#account-administration), scoped to that account's credentials:

```php
$response = Hostpinnacle::for($account)->schedule()->read([
    'fromdate' => '2026-08-01',
    'todate' => '2026-08-31',
]);
```

## Config options (SaaS)

See [Config reference](/reference/config) for the full list. Key options:

| Key | Description |
|-----|-------------|
| `saas.enabled` | Turn on multi-account features (migrations, routes, `Hostpinnacle::for()`). |
| `saas.table` | Table name for accounts (default: `hostpinnacle_accounts`). |
| `saas.owner_key` / `saas.owner_key_type` / `saas.owner_model` | Owner of an account; set `owner_key_type` to `uuid` or `string` when the owner model uses a non-integer primary key. |
| `saas.api_routes_enabled` / `saas.web_routes_enabled` | Enable API and/or Web CRUD routes. |
| `saas.api_prefix` / `saas.web_prefix` | Route prefixes (e.g. `api`, `hostpinnacle`). |
| `saas.api_middleware` / `saas.web_middleware` | Middleware for API and Web routes. |

## Security (SaaS)

- Use **HTTPS** in production so credentials are not sent in clear text.
- API keys and passwords are stored encrypted with your `APP_KEY`. Keep that key safe: without it, they can't be read.
- `api_key` and `password` are left out when a `HostpinnacleAccount` is turned into an array or JSON. The package's own API responses show a masked `api_key` and never return `password`.
- Do not log credentials.

## Upgrading: encrypted API keys

Earlier versions stored `api_key` as plain text. A new migration widens the column and encrypts the rows you already have.

1. Back up the `hostpinnacle_accounts` table.
2. On Laravel 10 or older, run `composer require doctrine/dbal`. Laravel needs it to change a column.
3. Update the package.
4. If `saas.enabled` is off but you use the table, publish the new migration: `php artisan vendor:publish --tag=hostpinnacle-migrations`. When `saas.enabled` is on, it is loaded for you.
5. Run `php artisan migrate` as part of the same deploy.
6. Run `php artisan queue:restart`. Workers still running the old code can't read encrypted keys.

Sending keeps working between steps 3 and 5, because a key that is still plain is used as it is. Avoid saving accounts in that time: an encrypted key may not fit the old column.

Check your own code for these changes:

- `$account->api_key` still gives the plain key, but `toArray()` and `toJson()` no longer include it. If you need it there, call `$account->makeVisible('api_key')`.
- `where('api_key', ...)` no longer finds a row, and `DB::table(...)` gives the encrypted value.
- If you added an index on `api_key`, drop it before migrating.

To go back to an older version, roll back this migration first, while the new version is still installed. It puts the plain keys back.

Old backups still hold plain keys. Delete them, or create new API keys, if that worries you.
