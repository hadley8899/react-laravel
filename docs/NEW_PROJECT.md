# Starting a new project

The shell holds what nearly every project needs: accounts, two-factor, roles, businesses, settings, notifications, API
keys, the public API and the AI assistant connector. There is only one thing to clear out later: **customers**, the
worked example. Copy it for your first feature, then remove it if your project has no customers.

## 1. Copy and rename

```bash
git clone git@github.com:hadley8899/react-laravel.git my-app
```

```bash
cd my-app && rm -rf .git && git init -b main
```

Set the name and addresses:

| Where | What |
|---|---|
| `backend/.env.example` | `APP_NAME`, `APP_URL`, `FRONTEND_URL`, `PUBLIC_API_URL`, `PUBLIC_API_SUPPORT_EMAIL`, mail sender |
| `frontend/.env.development`, `.env.staging`, `.env.production` | `VITE_APP_NAME`, `VITE_API_BASE_URL` |
| `frontend/index.html` | Page title and icon (`frontend/public/vite.svg`) |
| `frontend/src/config.ts` | The fallback name |
| `frontend/src/components/layout/AuthLeftLayoutContent.tsx` | The words beside the sign-in form |
| `frontend/src/theme/` | Colours |
| `backend/composer.json`, `frontend/package.json` | Package names |
| `README.md`, `AGENTS.md` | Describe the new project, and delete this guide |

Give the project ports of its own, so it can run beside the others. Take the next free set from [PORTS.md](PORTS.md), add it
to the list in the starter, and change it in all of these:

| Where | What |
|---|---|
| `docker-compose.yml` | The defaults of `WEB_PORT`, `DB_HOST_PORT` and `MAIL_UI_PORT`, and a `name:` for the project at the top |
| `backend/.env.example` | `APP_URL`, `FRONTEND_URL`, `PUBLIC_API_URL` |
| `backend/config/app.php`, `cors.php`, `public_api.php` | The same addresses, used when nothing is set |
| `frontend/.env.development`, `frontend/src/services/api.ts` | The API's address |
| `frontend/vite.config.ts` | The app's port |
| `README.md` | The table of addresses |

Commit now, so later changes are easy to check or undo.

## 2. Check it

```bash
docker compose exec -u www-data app sh -c 'composer dump-autoload && ./vendor/bin/pint && php artisan test'
```

```bash
cd frontend && npm run build && npm run lint
```

The lint shows some warnings from the shell. Errors are the ones to fix.

Then start it from an empty database, which proves the migrations and the made-up data still work. **This deletes the
project's local database:**

```bash
docker compose down -v && docker compose up -d --build
```

```bash
docker compose exec app php artisan db:seed
```

Sign in as `test-admin@example.com` with the password `password`, and open every page in the menu.

## 3. Your first feature

Follow how customers is made, in this order:

1. Migration and model, with a `company_id` and the `HasUuid` trait.
2. Policy, checking both the business and the permission. Add the permissions to `PermissionSeeder`.
3. Request, controller, resource and routes.
4. A line in `BusinessSeparationTest`, so another business can never open the records.
5. Page, service and interface in the frontend, then a route and a menu item with its permission.
6. If customers' own software needs it: `ApiRules`, `ApiShapes`, `ApiReference`, `routes/public.php`, and an ability in
   `config/public_api.php`. The reference test fails until the documentation matches.
7. If AI assistants need it: a read-only tool that extends `AppTool`, listed in `AppServer`.

## 4. Removing customers

Do this once you have a feature of your own, as the public API, the assistant tools and several tests use customers.
Swap yours in where they are the example. This lists every place:

```bash
grep -rli customer backend/{app,config,database,resources,routes,tests} frontend/src
```

Edit the original migrations rather than adding new ones, as long as nothing is live. Then run the checks in section 2.

## 5. Before it goes live

- `APP_ENV=production`, `APP_DEBUG=false`, and a new `APP_KEY`.
- Run `php artisan db:seed --class=PermissionSeeder`, **not** the full seeder: that adds sign-ins whose password is `password`.
- Run `php artisan passport:keys` once for the AI assistant connector. Keep both files private (`chmod 600`).
- Point `PUBLIC_API_URL` at its own address, such as `https://developers.example.com`.
- Add Cloudflare Turnstile keys to turn on the human check at sign-up (`TURNSTILE_SECRET`, `VITE_TURNSTILE_SITE_KEY`).
- Keep a queue worker and `php artisan schedule:work` (or cron) running, or no email goes out.

## Features from earlier projects

The shell used to include vehicles, appointments, invoices, email campaigns, a media library, tags, custom fields and
spreadsheet imports. They were taken out in December 2026, and commit `1e8e869` is the last one with them. To see how
something was done, look there:

```bash
git show 1e8e869 --stat
```

```bash
git show 1e8e869:backend/app/Http/Controllers/InvoiceController.php
```

## Adding to the shell

Put something in the shell only if nearly every project needs it. Anything else is more to clear out each time, so keep it
in the project it was built for and copy it across when a second project wants it.
