# Laravel PowerSync

A Laravel backend for [PowerSync](https://www.powersync.com) apps: it issues the tokens your app
connects with, and applies the changes your app uploads, without losing data along the way.

> **Status: early release (0.x).** It works and is tested, but the API may still change before 1.0.

## Why

PowerSync syncs data down to the device. Your backend's job is to accept the changes the device sends back.
That looks simple, and it is where offline-first apps lose data:

- **A 422 blocks the queue.** The device retries the same failed change for ever, and every change after it
  waits. One bad field can stop a user's whole app from syncing.
- **The device sends only the fields that changed.** A rule like `required_with:unit` fails when only
  `quantity` changed, because `unit` was left out, not because it's missing.
- **Nulling a bad reference deletes a relationship.** `nullable|uuid` accepts `null`, so "clear the invalid
  `list_id`" quietly unlinks the row.
- **Devices retry.** The same upload can arrive twice. Applying it twice must give the same result.

This package handles those cases for you, so each table only describes its own rules.

## What it does

- **Tokens:** a JWT endpoint for the PowerSync client and a JWKS endpoint for the PowerSync service.
  Uses your existing Laravel auth: Sanctum by default, or any other guard you set in the config.
- **Uploads:** one endpoint that applies a batch of `PUT` / `PATCH` / `DELETE` changes in order.
- **Bad data doesn't block the queue:** an invalid field is dropped and recorded as a sync error. The rest of
  the change is saved and the upload succeeds, so the device moves on.
- **Partial-update helpers** to check one field against another when only one of them was sent.
- **References are never nulled:** an invalid foreign key is dropped (absent means unchanged).
- **Safe retries:** `PUT` is an upsert, `DELETE` of a missing row does nothing.
- **Writes go through your policies:** every change is checked with Laravel's `create`, `update` and
  `delete` policies before it is applied.

## Requirements

- PHP 8.2+ and Laravel 11 or newer
- [Sanctum](https://laravel.com/docs/sanctum) (`php artisan install:api`), or another auth guard set in
  `config/powersync.php`
- PostgreSQL (the database PowerSync replicates from)
- PowerSync Cloud or a self-hosted PowerSync service

## Install

```bash
composer require ergialiko/laravel-powersync
php artisan powersync:install    # publishes config/powersync.php and the sync_errors migration
php artisan migrate
php artisan powersync:keys       # creates the RSA key used to sign tokens
```

`powersync:keys` writes `storage/powersync-private.key`. Keep it out of git. If your server has no persistent
disk, put the file's content in `POWERSYNC_PRIVATE_KEY` instead (line breaks can be written as `\n`).

In the PowerSync dashboard (or your self-hosted config), set the JWKS URI to:

```
https://your-app.test/api/powersync/jwks
```

and the audience to your PowerSync instance URL, which you also put in `.env`:

```dotenv
POWERSYNC_URL=https://your-instance.powersync.journeyapps.com
```

### Filter by user in your sync config

`auth.user_id()` is always text, but Laravel's user ids are integers by default. Cast the column, or the device gets no
rows and no error:

```sql
SELECT * FROM lists WHERE CAST(owner_id AS TEXT) = auth.user_id()
```

You don't need the cast if your user ids are UUIDs.

## Describe a table

Each table your app uploads to gets one class. It says which model it writes, which fields the device may
set, and how to validate them.

```php
namespace App\PowerSync;

use App\Models\Todo;
use Illuminate\Database\Eloquent\Model;
use ErgiAliko\PowerSync\PartialPayload;
use ErgiAliko\PowerSync\SyncTable;

class TodosTable extends SyncTable
{
    public string $model = Todo::class;

    // Only these fields can be written by the device. Everything else (owner, timestamps) is server-owned.
    public array $writable = ['description', 'completed', 'completed_at', 'list_id'];

    // Foreign keys: an invalid value is dropped, never set to null.
    public array $references = ['list_id'];

    public function rules(): array
    {
        return [
            'description' => ['string', 'max:500'],
            'completed' => ['boolean'],
            'completed_at' => ['nullable', 'date'],
            'list_id' => ['uuid', 'exists:lists,id'],
        ];
    }

    // Checks that need the stored row: the device may have sent only one of two related fields.
    public function validateWithExisting(PartialPayload $payload, ?Model $existing): void
    {
        $completed = $payload->valueOrStored('completed', $existing);

        if ($payload->has('completed_at') && $payload->get('completed_at') !== null && ! $completed) {
            $payload->reject('completed_at', 'A todo needs to be completed before it has a completion time.');
        }
    }
}
```

Register it in `config/powersync.php`:

```php
'tables' => [
    'todos' => App\PowerSync\TodosTable::class,
],
```

The key is the table name the device uses. A table that isn't listed is rejected and recorded.

### Owners and policies

The device never sets the owner of a row. Set it in your table class with `creating()`, which runs
only for new rows (import `Illuminate\Contracts\Auth\Authenticatable`):

```php
public function creating(Model $model, Authenticatable $user): void
{
    $model->owner_id = $user->getAuthIdentifier();
}
```

Every model in `tables` needs a [policy](https://laravel.com/docs/authorization#creating-policies). Without one the
app stops with an error, so you can't forget it.

- `create` gets the new row as an optional second argument, after `creating()` has run.
- `update` gets the row as it is stored now, **not** with the values the device sent.
- So `update` can't see that a todo is being moved to another user's list. Check that in the rule:
  `Rule::exists('lists', 'id')->where('owner_id', auth()->id())`.
- The message of `Response::deny('...')` is stored in the sync error.

## Connect the app

The package adds three routes. `token` and `upload` need a signed-in user; you can change the prefix and
middleware in `config/powersync.php`.

| Route | Does |
|---|---|
| `GET /api/powersync/token` | Returns `{ "token": "...", "powersync_url": "..." }` for the signed-in user |
| `POST /api/powersync/upload` | Applies `{ "batch": [ { "op", "table", "id", "data" } ] }` |
| `GET /api/powersync/jwks` | Public keys for the PowerSync service (no auth) |

In a JavaScript app, give PowerSync an authenticator (gets the token) and an upload function. This needs
`@powersync/web` 2.6+, `@powersync/react-native` 2.4+, `@powersync/node` 1.3+ or `@powersync/capacitor` 0.10+.

```js
const API_URL = 'https://your-app.test/api/powersync';
const POWERSYNC_URL = 'https://your-instance.powersync.journeyapps.com';

// `getApiToken()` is yours: it returns the user's Sanctum token.
const headers = async () => ({
  Accept: 'application/json',
  'Content-Type': 'application/json',
  Authorization: `Bearer ${await getApiToken()}`,
});

class LaravelAuthenticator {
  token = null;

  // PowerSync calls this often, so the token is kept until PowerSync says it's no longer valid.
  async resolveCredentials() {
    if (!this.token) {
      const res = await fetch(`${API_URL}/token`, { headers: await headers() });
      if (!res.ok) throw new Error(`Token request failed: ${res.status}`);
      this.token = (await res.json()).token;
    }
    return this.token;
  }

  invalidateCredentials() {
    this.token = null;
  }
}

async function uploadData({ database }) {
  const transaction = await database.getNextCrudTransaction();
  if (!transaction) return;

  const batch = transaction.crud.map((entry) => ({
    op: entry.op,
    table: entry.table,
    id: entry.id,
    data: entry.opData,
  }));

  const res = await fetch(`${API_URL}/upload`, {
    method: 'POST',
    headers: await headers(),
    body: JSON.stringify({ batch }),
  });
  // Throwing makes PowerSync retry. Data problems come back as 200, so they don't block the queue.
  if (!res.ok) throw new Error(`Upload failed: ${res.status}`);

  await transaction.complete();
}

// `db` is your PowerSyncDatabase.
await db.connect({
  powerSyncEndpoint: POWERSYNC_URL,
  authenticator: new LaravelAuthenticator(),
  upload: uploadData,
});
```

## How problems are handled

| Problem | What happens | Response |
|---|---|---|
| One field is invalid | Field dropped, sync error recorded, rest of the change saved | 200 |
| A reference (`*_id`) is invalid | Field dropped (not nulled), sync error recorded | 200 |
| Unknown table or missing `id` | Change skipped, sync error recorded | 200 |
| The database refuses the change (e.g. a required column is empty) | Change skipped, sync error recorded with all its data | 200 |
| Policy denies the change | Change skipped, sync error recorded | 200 |
| `PATCH` on a row that doesn't exist | Change skipped, sync error recorded | 200 |
| `DELETE` on a row that doesn't exist | Nothing to do | 200 |
| Database or server error | Nothing from that change is saved | 500, so the device retries |

The device always moves on unless the server itself failed. Sync errors are stored in the `sync_errors`
table (user, table, row id, operation, field, value, message), so you can show them to the user, for example
by syncing them back down with PowerSync, or review them yourself.

## Partial updates

`PartialPayload` tells apart the three states a field can be in:

| State | Meaning | Check |
|---|---|---|
| Sent (a value or `null`) | Being changed | `$payload->has('unit')` |
| Not sent | Unchanged: use the stored value | `$payload->valueOrStored('unit', $existing)` |
| Sent as `null` / empty | Being cleared | `$payload->isClearing('unit')` |

`get()` and `valueOrStored()` return values with your model's casts applied, so a date the device sent and a stored
date can be compared. A field that failed its rules counts as not sent.

`reject('field', 'message')` drops that field and records the message. Reject a field the device sent: if it wasn't
sent there is nothing to drop, so the message is recorded and the rest of the change is still saved.

Use `isPresentOrUnchanged('field', $existing)` to ask "does this value exist after the change?", instead of
presence rules like `required_with`, `required_without` or `required_if`. Those rules fail on partial updates.

## Events

| Event | Sent when | Has |
|---|---|---|
| `EntryApplied` | A change was saved | `$userId`, `$entry`, `$model` |
| `EntryRejected` | A sync error was recorded | `$error` (a `SyncError`) |

A retry that changes nothing sends no event. Events are sent after the change is saved, and only once: if a listener
fails, the device's retry does not send the event again. Queue listeners that must not be missed.

## Rules worth keeping

- **Store absolute values.** Never increment or decrement a synced field on the server. The device sends the
  new value, and two retries of "+1" become "+2".
- **Keep server-owned fields out of `$writable`:** owner, organization, created-by, totals the server works out.
- **Give every text field the `string` rule.** Without it, an empty string is treated as `null`.
- **Don't use the `unique` rule.** A retried upload would clash with its own row. Use a unique index instead.
- **Soft-delete the record, hard-delete its link rows.** A soft-deleted pivot row syncs back to devices and
  blocks re-linking.

## Testing

The package ships a test helper to send a batch as a device would. Add the trait to your test case:

```php
use ErgiAliko\PowerSync\Testing\InteractsWithPowerSync;

abstract class TestCase extends BaseTestCase
{
    use InteractsWithPowerSync;
}
```

```php
$this->actingAs($user)
    ->postPowerSyncBatch([
        ['op' => 'PATCH', 'table' => 'todos', 'id' => $todo->id, 'data' => ['completed' => true]],
    ])
    ->assertOk();
```

## Example app

[`examples/todo-app`](examples/todo-app): Laravel, Postgres and a self-hosted PowerSync service in Docker,
working with PowerSync's own demo client.

## Roadmap

- [x] Tokens and JWKS
- [x] Upload endpoint with `PUT` / `PATCH` / `DELETE`
- [x] Sync errors
- [x] `PartialPayload` helpers
- [x] Policies on every write
- [x] Example app in Docker
- [ ] Optional: tokens from a third-party JWT (Clerk, Auth0) instead of signing our own

## Contributing

Issues and pull requests are welcome. Please add a test for any bug you fix, and run the tests
with `composer test`.

## Need help?

I build and review offline-first Laravel backends. If your PowerSync app loses data, gets stuck syncing, or
you're planning one, get in touch:
[ergialiko.ergialiko.workers.dev](https://ergialiko.ergialiko.workers.dev) or
[LinkedIn](https://www.linkedin.com/in/ergi-aliko-611a5b1a1).

## License

MIT
