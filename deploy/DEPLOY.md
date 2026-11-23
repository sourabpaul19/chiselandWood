# Putting C&W OS live on chiselandwood.in (cPanel)

## What is wrong right now (checked 23 Nov 2026)

| What | Result | Meaning |
|---|---|---|
| `https://chiselandwood.in/portal/` | 403 Forbidden, page spins forever | `/portal/` is the project folder, which has no `index.php` (Laravel's front door is in `public/`). The host's 403 error page loads a domain-parking script (`cdn.jsinit.directfwd.com/sk-jspark_init.php`) that never finishes. |
| `https://chiselandwood.in/portal/public/` | 500, blank page, nothing logged | The app is reached but crashes before Laravel can log - see "Why the 500" below. |
| `/portal/storage/logs/laravel.log` | **publicly downloadable** (15 MB) | It is your *local* log - the whole local folder (and probably the local `.env`) was uploaded. |
| `/portal/composer.json`, `/portal/artisan`, `/portal/vendor/...`, `/portal/database/` | publicly readable | Project files should never be inside `public_html`. |

## Do this first (5 minutes) - close the leak

1. In cPanel → File Manager, open `public_html/portal/`.
2. Upload `deploy/portal.htaccess` and rename it to `.htaccess` (enable "Show hidden files").
3. Delete `public_html/portal/storage/logs/laravel.log` (it is your PC's log, not the server's).
4. Replace `public_html/portal/.env` with a server `.env` made from `deploy/.env.server.example`
   (cPanel database name / user / password, `APP_ENV=production`, `APP_DEBUG=false`, **same `APP_KEY` as your local .env**,
   `APP_URL=https://chiselandwood.in/portal/public` while using the stop-gap).
5. Check in a private browser window that `https://chiselandwood.in/portal/.env` and `.../storage/logs/laravel.log` now give 403 / 404.

### What the stop-gap does (tested on a local Apache copy at /portal)

| Address | Result |
|---|---|
| `/portal/` and `/portal/login` | 302 → `/portal/public/` and `/portal/public/login` |
| `/portal/public/login`, sign-in, dashboard, all sidebar pages | 200, styles and images load, sidebar highlights the current page |
| `/portal/.env`, `/portal/composer.json`, `/portal/storage/logs/laravel.log` | 403 |
| `/portal/vendor/...`, `/portal/app/...`, `/portal/database/...` | 404 |

The installable-app files (manifest, service worker, offline page) use relative paths, so they work under `/portal/public/` too.
Keep `SESSION_PATH=/portal` (or `/`) - never `/portal/public/x`.

## Why the 500 - check these in cPanel

1. **PHP version**: cPanel → *Select PHP Version* / *MultiPHP Manager* → set the domain to **PHP 8.2 or 8.3** (Laravel 12 needs ≥ 8.2).
   Extensions needed: `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `json`, `bcmath`, `fileinfo`, `gd`, `zip`, `intl`.
2. **Folder permissions**: `storage/` and `bootstrap/cache/` (and everything inside) must be writable - 755 for folders, 644 for files
   (775 if your host runs PHP as a different user).
3. **Old caches from your PC**: delete every file in `bootstrap/cache/` except `.gitignore`, and everything in `storage/framework/views/`.
4. **The `.env`**: your local one points at `root` with no password - the server database will refuse it.
5. Still blank? cPanel → *Errors* / *Metrics → Errors*, or the `error_log` file inside `public_html/portal/public/`, shows the exact message.

## The proper setup (recommended) - a subdomain

Keeps every project file out of the web folder and gives a clean address.

1. Upload the project (without `node_modules/`, `.git/`, `storage/logs/*`, `.env`) to a folder **outside** `public_html`, e.g. `/home/<user>/chiselwood-app/`.
2. cPanel → *Domains* → *Create a new domain*: `portal.chiselandwood.in`, **Document Root** = `/home/<user>/chiselwood-app/public`.
3. In `.env`: `APP_URL=https://portal.chiselandwood.in`, `SESSION_PATH=/`.
4. cPanel → *SSL/TLS Status* → issue a certificate for the subdomain.
5. cPanel → *Terminal* (or SSH), inside `chiselwood-app/`:
   ```
   php artisan storage:link
   php artisan migrate --force        # safe: only adds tables that are missing
   php artisan config:cache && php artisan route:cache && php artisan view:cache
   ```
6. Delete the old `public_html/portal/` folder (after the subdomain works), or keep only a redirect to the subdomain.
7. Cron (cPanel → Cron Jobs, every minute): `cd /home/<user>/chiselwood-app && php artisan schedule:run >> /dev/null 2>&1`

## The database

Import `storage/backups/chiselwood-for-server-*.sql` (made with `php artisan db:export-for-server`) into the **empty** server database.

## After it works

- Change every demo password (all demo accounts use `password`).
- If `.env` was downloadable before step 1 above, treat its secrets as exposed: change the database password in cPanel.
- The parking script on the 403 page is not part of this app. If it also appears on other error pages, ask your host about it, or search
  `public_html` for `directfwd` / `jspark` (it can also mean an injected file).
