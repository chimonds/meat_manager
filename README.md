# Butchery log

Receiving, slaughter, cold rooms, sales, payments, customers, expenses and profit and loss
for a goat butchery. A Laravel 13 app on MariaDB, migrated from the single-page Claude
artifact version (kept for reference in `butchery-log.html`).

## How it fits together

- **Screens**: the original single-page app, unchanged:
  `resources/views/app.blade.php` (markup), `public/css/butchery.css`, `public/js/butchery-app.js`.
- **Adapter**: `public/js/butchery-shim.js` gives the page the storage calls it was written for
  (`claude.use("db" | "user" | "downloads")`) and sends them to the Laravel API. Open screens
  check for changes every 4 seconds and reload only the lists that changed.
- **API**: `/api/db/{collection}` and `/api/db/{collection}/{id}` (`app/Http/Controllers/DbController.php`).
- **Tables**: one per record type; `app/Support/Collections.php` maps each screen field to its column.
- **Roles**: checked on the server for every change (`app/Support/Access.php`). Price lists, settings
  and roles can only be changed by administrators.
- **Accounts**: email and password. Administrators create staff accounts on the Users page.

## Setting up

```
composer install
cp .env.example .env        # then set DB_* for MariaDB
php artisan key:generate
php artisan migrate
php artisan butchery:admin you@example.com --name="Your Name"   # asks for a password
php artisan serve           # or open it through Herd
```

## Importing data from the Claude version

Export each collection to `storage/app/import/<collection>/<id>.json`, then:

```
php artisan butchery:import            # adds or updates records, keeping their ids
php artisan butchery:import --fresh    # empties the butchery tables first
```
