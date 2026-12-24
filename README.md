# React + Laravel starter

The shell our apps start from: a Laravel API with a React front end, and the accounts, security and API work already done.

**Starting a new project? Follow [docs/NEW_PROJECT.md](docs/NEW_PROJECT.md).** It says what to keep, what to clear out
and how to check nothing broke.

## What is in it

- **Accounts:** sign-up, email confirmation, password reset, invitations, and several businesses in one app
- **Security:** optional two-factor with recovery codes, sign-out everywhere on a password change, and roles and permissions
- **Public API:** keys with limited abilities, on its own address, with documentation that tests keep correct
- **AI assistants:** Claude and ChatGPT can connect, read-only, as the person who approved them
- **Screens:** dashboard, customers, users, settings, profile, API keys, first-time set-up, light and dark themes

It also still holds features from earlier projects: vehicles, appointments, invoices, email campaigns, media, tags and
imports. The guide shows how to clear them out.

Built with Laravel 13, PHP 8.4, MySQL 8.4, React 19, TypeScript, Material UI 9 and Vite 8.

## Run it

You need Docker, and Node 22 or later.

```bash
docker compose up -d
```

The first start takes a few minutes. It installs the PHP packages, makes `backend/.env` with its own keys, and creates the
database. Add made-up data once, to a new, empty database:

```bash
docker compose exec app php artisan db:seed
```

Then start the front end:

```bash
cd frontend && npm install && npm run dev
```

| | Address |
|---|---|
| App | http://localhost:5173 |
| API | http://localhost:8080 |
| Public API and its documentation | http://developers.localhost:8080 |
| Emails it sends | http://localhost:8025 |

Sign in with the password `password` as any of these:

| Email | Role |
|---|---|
| `test@example.com` | Super Admin |
| `test-admin@example.com` | Admin |
| `test-manager@example.com` | Manager |
| `test-user@example.com` | User |
| `other-admin@example.com` | Admin of a second business, to check nothing leaks between them |

To run two projects at once, put `COMPOSE_PROJECT_NAME`, `WEB_PORT`, `DB_HOST_PORT` and `MAIL_UI_PORT` in a `.env` file
next to `docker-compose.yml`, and use the same ports in `backend/.env` and `frontend/.env.development`.

## Check it

```bash
docker compose exec -u www-data app php artisan test
```

```bash
cd frontend && npm run build && npm run lint
```

After changing code the queue or scheduler runs, restart them, as they load it once:

```bash
docker compose restart worker scheduler
```

## Connect an AI assistant

```bash
claude mcp add --transport http starter http://localhost:8080/mcp
```

Run `/mcp` in Claude Code, sign in and choose Allow. Connected assistants are listed under Profile, where they can be
disconnected.

Rules for working on the code are in [AGENTS.md](AGENTS.md).
