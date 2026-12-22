# Package structure

What each file does, so the package can be built one piece at a time. Build order is at the end.

```
laravel-powersync/
├── composer.json                    package name, PSR-4 autoload, Laravel auto-discovery
├── config/powersync.php             url, token lifetime, keys, route prefix + middleware, tables map
├── database/migrations/
│   └── 2026_01_01_000000_create_sync_errors_table.php
├── routes/powersync.php             token, jwks, upload routes
├── src/
│   ├── PowerSyncServiceProvider.php registers config, routes, migration, commands
│   ├── SyncTable.php                base class each app table extends
│   ├── PartialPayload.php           present / unchanged / clearing helpers, reject()
│   ├── Auth/
│   │   ├── TokenIssuer.php          signs a JWT: sub = user id, aud = POWERSYNC_URL, kid header
│   │   ├── KeyStore.php             loads the RSA private key, builds the JWKS document
│   │   ├── TokenController.php      GET token → { token, powersync_url }
│   │   └── JwksController.php       GET jwks → public keys
│   ├── Upload/
│   │   ├── UploadController.php     validates the batch shape, hands it to the processor
│   │   ├── RejectedEntry.php        exception: this change can never be saved, skip and record it
│   │   ├── CrudEntry.php            one change: op, table, id, data (readonly value object)
│   │   ├── Operation.php            enum: Put, Patch, Delete
│   │   ├── UploadProcessor.php      applies entries in order, one DB transaction per entry
│   │   ├── TableRegistry.php        table name → SyncTable class, from config
│   │   └── EntryApplier.php         one entry: writable filter → rules → references →
│   │                                validateWithExisting → policy → save
│   ├── SyncErrors/
│   │   ├── SyncError.php            Eloquent model
│   │   └── SyncErrorRecorder.php    writes one row per rejected field or skipped change
│   ├── Events/
│   │   ├── EntryApplied.php
│   │   └── EntryRejected.php
│   ├── Console/
│   │   ├── InstallCommand.php       powersync:install, publishes config + migration
│   │   └── KeysCommand.php          powersync:keys, creates the private key
│   └── Testing/
│       └── InteractsWithPowerSync.php  postPowerSyncBatch() test helper
├── tests/
│   ├── Feature/
│   │   ├── TokenTest.php            claims, expiry, kid matches JWKS
│   │   ├── UploadPutTest.php        create, upsert, retry gives the same result
│   │   ├── UploadPatchTest.php      partial fields, missing row, unchanged siblings
│   │   ├── UploadDeleteTest.php     delete, missing row is a no-op
│   │   ├── InvalidDataTest.php      bad field dropped + recorded, rest saved, 200
│   │   ├── ReferencesTest.php       bad *_id dropped, never nulled
│   │   ├── ValidateWithExistingTest.php  checks that need the stored row
│   │   ├── EventsTest.php
│   │   ├── InstallTest.php
│   │   └── PolicyTest.php           denied change skipped + recorded
│   └── Unit/
│       └── PartialPayloadTest.php
├── examples/todo-app/               Laravel + Postgres + PowerSync in Docker Compose
├── README.md
├── STRUCTURE.md
└── LICENSE                          MIT
```

## Decisions

- **Response codes:** 200 for every data problem (the device must move on), 500 only when the server failed
  (the device should retry). Never 4xx for data inside a valid batch. A malformed batch (not JSON, no `batch`
  array) is the one 422: that is a bug in the app's connector, not user data.
- **One DB transaction per entry, not per batch.** One failing entry must not undo the others.
- **What counts as a data problem:** failed rules, a value a cast can't read, and database errors of SQLSTATE
  class 22 (bad value) or 23 (constraint). Every other exception is a server failure: 500.
- **A skipped change is kept whole** in `sync_errors.value`, so nothing the user typed is lost.
- **Order matters.** Entries are applied in the order sent: a todo can be created and then patched in one batch.
- **`PUT` is an upsert** by `id`. **`PATCH` never creates.** **`DELETE` of a missing row is a no-op.**
- **Writable allowlist, not `$fillable`.** The model's `$fillable` serves the web app; `$writable` on the
  `SyncTable` is what the device may set. Anything else in `data` is ignored silently.
- **`update` is checked on the stored row,** before the device's values are applied. Otherwise a device could send
  the values that make the check pass. An update that changes nothing is not checked, so a retried create is safe.
- **`SyncTable::creating()` sets the owner** of a new row, before the `create` policy.
- **Policies are required.** A table whose model has no policy is rejected at boot with a clear error (in the
  console only when something is uploaded, or `make:policy` could not run), so
  nobody ships an upload endpoint where any user can write any row.
- **Only the private key is stored.** The public key and the `kid` are worked out from it, so they can't mismatch.
- **PHP enums are fine** (`Operation`). Keep `declare(strict_types=1)` in every file.

## Build order

1. `composer.json`, service provider, config, routes (empty controllers). Install into a fresh Laravel app.
2. Tokens: `KeysCommand`, `KeyStore`, `TokenIssuer`, both controllers, `TokenTest`.
3. Upload skeleton: `CrudEntry`, `Operation`, `TableRegistry`, `UploadProcessor` with `PUT` only.
4. `SyncTable` + `EntryApplier`: writable filter, rules, sync errors, `InvalidDataTest`.
5. `PATCH`, `DELETE`, references, policies, their tests.
6. `PartialPayload` + `validateWithExisting`.
7. Test helper, `InstallCommand`, events.
8. Example app in Docker against PowerSync's demo client.
9. README check: every code sample in it runs.
