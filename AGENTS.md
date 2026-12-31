# Agent guide

The starter shell for new apps. `backend/` is a Laravel 13 API, `frontend/` is React, TypeScript and Material UI.
See `README.md` to run it and `docs/NEW_PROJECT.md` to turn it into a project.

Add something here only if nearly every project needs it. Customers is the one example feature: keep it complete, as new
features are copied from it.

## Rules to keep

- **Businesses stay apart.** Every query is limited to the signed-in person's company, and every id in a request is checked
  against it. Add new records to `BusinessSeparationTest`.
- **Signing in:** the rules (active user and company, trial, two-factor) live in `SignInService` and `AccountAccess`. Use
  them for any new way in. Authenticator codes work once and recovery codes are stored hashed.
- **Sessions:** a new sign-in leaves the others alone. Changing a password or two-factor ends the person's other sessions
  and disconnects their assistants. A reset or deactivation ends all of them. Go through `UserSessionService`.
- **Roles:** nobody can manage a Super Admin, or grant a role or permission above their own, unless they are one
  (`UserPolicy`, `GrantableRole`, `GrantablePermission`). Policies use `can()`.
- **Public API:** keys never work on the app's API, and sign-ins never work on the public API. A key needs the ability, and
  its owner needs the matching permission (`config/public_api.php`). Another company's record looks the same as a missing
  one. Describe every change in `ApiReference`; tests compare it with the routes, rules and error codes.
- **Feedback:** "Send feedback" in the menu stores a row and emails `SUPPORT_EMAIL` after the reply, if that is set. Read it with
  `php artisan feedback:list`. Each person can send 20 an hour, and the page is saved without anything after `?`.
- **AI connector (`/mcp`):** Passport is only for this. Its tokens resolve to `McpUser` and must not work anywhere else, so
  do not add Passport's trait to `User`. Tools are read-only and extend `AppTool`.

## Commands

- `docker compose exec -u www-data app php artisan test`
- `docker compose exec -u www-data app ./vendor/bin/pint`
- `cd frontend && npm run build && npm run lint`
- `docker compose restart worker scheduler` after changing queued or scheduled code
