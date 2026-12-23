# Example: todo app

Laravel, Postgres and a self-hosted PowerSync service, working with
[PowerSync's own demo client](https://github.com/powersync-ja/self-host-demo/tree/main/demos/nodejs/demo-app), unmodified.

Run it from this folder. You need Docker with Compose, and ports 8000 and 8080 free.

```bash
docker compose up --build
```

Open <http://localhost:8000> (not `127.0.0.1`: the client is built for `localhost`).

## Things to try

- **Offline:** add a todo with the browser's network set to offline, then go online again.
- **Two users:** open the app in a private window. It is a different user, with their own lists.
- **A change on the server:**

  ```bash
  docker compose exec postgres psql -U postgres app -c "update lists set name = 'Renamed on the server'"
  ```

- **Bad data:** in the browser's console, break one field and change another.

  ```js
  await db.execute("update todos set completed_at = 'not a date', description = 'Still saved'")
  ```

  The description is saved. The bad date is recorded, and the next change still syncs:

  ```bash
  docker compose exec postgres psql -U postgres app -c "select table_name, field, value, message from sync_errors"
  ```

## Where to look

| File | What it does |
|---|---|
| [`laravel/app/PowerSync`](laravel/app/PowerSync) | What the device may write, and the rules |
| [`laravel/app/Policies`](laravel/app/Policies) | Who may write it |
| [`laravel/routes/web.php`](laravel/routes/web.php) | The two paths that the demo client has built in |
| [`powersync/sync-config.yaml`](powersync/sync-config.yaml) | What each user downloads |

The image is a new Laravel app with the files in `laravel/` copied over it.

## Not for production

The demo client has no login screen, so `DemoTokenController` signs in anyone as the user id they send. It also uses
PHP's development server and simple passwords. In your own app, use your normal login and the package's
`/api/powersync/token` route.

## Stop

```bash
docker compose down      # keeps the data
docker compose down -v   # deletes the data too
```
