# Starting a new project

The shell has two parts:

- **Keep:** sign-in, two-factor, password reset, invitations, users, roles and permissions, businesses, set-up, settings,
  notifications, API keys, the public API and its documentation, and the AI assistant connector.
- **Clear out:** features left from earlier projects. A garage system (vehicles, appointments, invoices), an email
  marketing system (campaigns, templates, editor, media library) and customer extras (tags, custom fields, imports).

**Customers** stays as the one worked example. It shows a full feature: table, model, policy, screens, public API,
assistant tools and tests. Copy it for your first feature, then remove it.

Clearing everything takes the shell from 548 PHP and TypeScript files to 234, and from 152 routes to 77. The three
sections were each run in this order on a copy of the project, with all the tests and the frontend build passing after each.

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

Running another project at the same time? Put different ports in a `.env` file next to `docker-compose.yml`, and use the
same ports in `backend/.env.example` and `frontend/.env.development`:

```
COMPOSE_PROJECT_NAME=my-app
WEB_PORT=8081
DB_HOST_PORT=3308
MAIL_UI_PORT=8026
```

Commit now, so each section below is easy to check or undo.

## 2. Before you delete anything

- Do the sections **in order**. Email campaigns use tags and custom fields, so take out email before customer extras.
- Stop after any section to keep the rest.
- Run the commands in **bash** from the project root (`bash`, then paste). Commit after each section.
- Have it running first (`docker compose up -d`): PHP and Composer run inside Docker.
- Edit the original migrations rather than adding new ones to drop columns. Nothing is live yet.
- To find what you missed, search for the feature's name. TypeScript lists every broken import:

```bash
cd frontend && npx tsc -b
```

- After each section, run the checks in [section 6](#6-check-it).

## 3. Garage features

Vehicles, appointments, invoices and their PDFs.

```bash
cd backend
rm -r app/Http/Requests/{Appointment,Invoice,Vehicle} app/Services/{Appointment,Vehicle} \
  app/Mail resources/views/pdf resources/views/emails/invoice.blade.php \
  app/Models/{Appointment,Invoice,InvoiceItem,Vehicle,VehicleMake,VehicleModel}.php \
  app/Http/Controllers/{Appointment,Invoice,Vehicle,VehicleMakeModel}Controller.php \
  app/Http/Resources/{Appointment,Invoice,InvoiceItem,Vehicle}Resource.php \
  app/Http/Requests/Company/UpdateCompany{Billing,Settings}Request.php \
  app/Policies/{Appointment,Vehicle}Policy.php app/Notifications/AppointmentCreated.php \
  app/Console/Commands/PrepareVehicleMakesData.php \
  database/factories/{Appointment,Invoice,Vehicle}Factory.php \
  database/seeders/VehicleMakeModelSeeder.php database/data \
  database/migrations/*_create_{vehicles,vehicle_makes,invoice,appointments}_table.php
cd ../frontend/src
rm -r components/{appointments,invoices,vehicles} \
  components/settings/{AppointmentSettings,InvoiceAndPaymentSettings}.tsx \
  components/setup/{AppointmentSettings,InvoiceAndPaymentSettings}Wizard.tsx \
  interfaces/{Appointment,Invoice,InvoiceItem,Vehicle}.ts \
  services/{Appointment,Invoice,Vehicle,VehicleMakeModel}Service.ts \
  pages/{Appointment*,Invoice*,Vehicle*}.tsx
cd ../..
```

Backend edits:

| File | Change |
|---|---|
| `routes/api.php` | Remove the invoice, vehicle, vehicle make and appointment routes, and `companies/{company}/settings` and `/billing` |
| `Models/Company.php`, `CompanyResource.php`, `CompleteCompanySetupRequest.php` | Remove the appointment and invoice settings |
| `CompanyController.php` | Remove `updateSettings` and `updateBilling` |
| `Models/Customer.php` | Remove `vehicles()` and `appointments()` |
| `Models/User.php`, `UserResource.php`, `UpdateUserPreferencesRequest.php` | Remove `notify_new_booking` and `notify_job_complete`, or rename them to things your app emails about |
| `DashboardController.php` | Swap revenue, completed tasks, invoices and appointments for your own figures. Always go through `ours()`, which keeps businesses apart |
| Migrations `create_users_table`, `create_companies_table` | Remove the same columns |
| `PermissionSeeder.php`, `DatabaseSeeder.php` | Remove the appointment, invoice and vehicle lines |
| Tests: `BusinessSeparationTest`, `CompanyControllerTest`, `UserControllerTest` | Remove the matching tests, and change the dashboard one to your figures |

Frontend edits:

| File | Change |
|---|---|
| `routes/index.tsx`, `components/Sidebar.tsx`, `components/dashboard/QuickLinks.tsx` | Remove the pages and links |
| `pages/Settings.tsx` | Remove the appointment, invoice and notification panels |
| `pages/CompanySetupWizard.tsx` | Leave only the Company step |
| `pages/CustomerDetails.tsx` | Remove the vehicles table |
| `interfaces/Company.ts`, `interfaces/User.ts`, `services/CompanyService.ts`, `services/UserService.ts` | Remove the same fields, `updateCompanySettings` and `updateCompanyBilling` |
| `components/dashboard/*`, `services/DashboardService.ts` | Match your new dashboard figures |

If you removed the two `notify_` fields, delete `frontend/src/components/settings/NotificationPreferences.tsx` as well.

Then the packages nothing else uses, once the edits are done:

```bash
docker compose exec -u www-data app composer remove barryvdh/laravel-dompdf
```

## 4. Email marketing

Campaigns, templates, the editor, sending domains and the media library.

```bash
cd backend
rm -r app/Enums app/Console app/Services/{Campaign,Email,EmailTemplate} app/Http/Requests/Media resources/views/emails \
  app/Models/{Campaign,CampaignContact,CampaignEvent,CompanyVariable,EmailSectionTemplate,EmailTemplate,EmailTemplateRevision,FromAddress,MediaAsset,MediaDirectory,SendingDomain}.php \
  app/Http/Controllers/{Campaign,CompanyVariable,EmailSectionTemplate,EmailTemplate,EmailTemplateRevision,FromAddress,MediaLibrary,SendingDomain,TemplateVariable,Webhook}Controller.php \
  app/Http/Requests/{StoreCampaign,StoreCompanyVariable,UpdateCompanyVariable,StoreEmailTemplate,UpdateEmailTemplate,StoreFromAddress,StoreSendingDomain}Request.php \
  app/Http/Resources/{CampaignList,Campaign,CompanyVariable,EmailSectionTemplate,EmailTemplate,FromAddress,MediaAsset,MediaDirectory,SendingDomain,Variable}Resource.php \
  app/Jobs/SendCampaignJob.php app/Policies/EmailTemplatePolicy.php \
  database/factories/EmailTemplate{,Revision}Factory.php \
  database/seeders/{CompanyVariable,EmailSectionTemplate}Seeder.php \
  database/migrations/*_create_{media_directories_table,media_assets_table,email_templates_table,company_variables_table,email_section_templates,campaign_tables}.php \
  tests/Feature/{CampaignTest,UploadTest}.php package.json package-lock.json
cd ../frontend/src
rm -r components/{campaigns,email-editor,email-templates,media-library} components/TemplateVariableDrawer.tsx \
  components/settings/{company-variable-settings,CompanyVariablesSettings.tsx,FromAddressList.tsx,SendingDomainItem.tsx,SendingDomainRecords.tsx,SendingDomainsSettings.tsx} \
  helpers/editor mock \
  interfaces/{Campaign,CompanyVariable,DnsRecord,EmailSectionTemplate,EmailTemplate,EmailTemplateRevision,MediaAsset,MediaDirectory,SendingDomain}.ts \
  services/{Campaign,CompanyVariable,EmailTemplate,FromAddress,SendingDomain,VariableCatalogue}Service.ts services/mediaLibrary.ts \
  pages/{Campaign*,Editor,EmailTemplate*,MediaLibrary}.tsx
cd ../..
```

Backend edits:

| File | Change |
|---|---|
| `routes/api.php` | Remove the Mailgun webhook, `/customers/count-by-tags`, and everything from `/media` to the end of the group |
| `AuthController.php` | Remove `CompanyVariableSeeder` (the import, and the line in `register`) |
| `Models/Company.php` | Remove `variables`, `sendingDomains`, `fromAddresses`, `campaigns` and the two `specialVariable` functions |
| `Models/Customer.php` | Remove `emailable` and the two `specialVariable` functions |
| `CustomerController.php`, `CustomerListService.php` | Remove `countByTags` and `countCustomersByTags` |
| `bootstrap/app.php` | Remove `campaign:dispatch-due` from the schedule |
| `config/filesystems.php` | Remove the `media` disk |
| `.env.example`, `config/services.php` | Remove the Mailgun lines. Sign-in and invitation emails use the `MAIL_` ones, which work with any SMTP service, Mailgun included |
| `docker/Dockerfile` | Remove the block that installs Node and `mjml` |
| `PermissionSeeder.php`, `DatabaseSeeder.php` | Remove the media, template and campaign lines |
| Tests: `RegisterTest`, `BusinessSeparationTest` | Remove the lines about company variables, templates, campaigns and sending domains |

Frontend edits: remove the pages from `routes/index.tsx`, the Marketing and Media groups from `components/Sidebar.tsx`, and
the sending domain and company variable panels from `pages/Settings.tsx`.

Then the packages nothing else uses, once the edits are done:

```bash
docker compose exec -u www-data app composer remove html2text/html2text mailgun/mailgun-php tijsverkoyen/css-to-inline-styles
```

```bash
cd frontend && npm uninstall lodash @types/lodash @monaco-editor/react mui-color-input @mui/x-tree-view
```

Also remove the `monaco-editor` entry under `overrides` in `frontend/package.json`.

## 5. Customer extras

Tags, custom fields and spreadsheet imports. Many projects will want tags, so skip this if yours does.

```bash
cd backend
rm -r app/Exports app/Imports app/Jobs stubs \
  app/Models/{ContactCustomVariable,ContactCustomVariableValue,CustomerImport,CustomerImportFailure,CustomerTag,Tag}.php \
  app/Http/Controllers/{ContactCustomVariable,CustomerImport,CustomerTag,Tag}Controller.php \
  app/Http/Requests/{StoreContactCustomVariable,UpdateContactCustomVariable,StoreTag,UpdateTag}Request.php \
  app/Http/Resources/{ContactCustomVariable,CustomerImport,Tag}Resource.php \
  app/Policies/{CustomerImport,Tag}Policy.php \
  database/factories/{ContactCustomVariable,Tag}Factory.php \
  database/migrations/*_create_{tags,customer_tag,customer_variables,customer_imports,customer_import_failures}_table.php
cd ../frontend/src
rm -r components/{customVariable,filters,TagChip.tsx} \
  components/customer/{ColumnMapperTable,CustomerTagSelect,ImportCustomersDialog}.tsx \
  hooks/useContactFieldDefs.ts interfaces/{ContactCustomVariable,CustomerImport,Tag}.ts \
  services/{ContactCustomVariable,CustomerImport,Tag}Service.ts \
  pages/{ContactCustomVariables,ImportJobDetails,ImportJobs}.tsx pages/tags
```

Backend edits:

| File | Change |
|---|---|
| `routes/api.php` | Remove the tag, custom field and import routes |
| `Models/Company.php`, `Models/Customer.php` | Remove `contactCustomVariables`, `tags` and `customVariableValues` |
| `CustomerController.php`, `CustomerResource.php`, `Services/Customer/*`, `Store` and `UpdateCustomerRequest` | Remove tags and `custom_variables` |
| `Services/PublicApi/`: `CustomerWriter`, `ApiRules`, `ApiShapes`, `ApiReference` | Remove `tags`. All four must agree: a test compares them |
| `Mcp/Tools/ListCustomers.php`, `GetCustomer.php` | Remove tags |
| `DatabaseSeeder.php` | Remove tags |
| Tests: `BusinessSeparationTest`, `PublicApiReferenceTest` | Remove the tag, custom field and import lines, and `data.tags` |

Frontend edits: remove the pages from `routes/index.tsx` and `components/Sidebar.tsx`, then tags, custom fields and imports
from `pages/Customers.tsx`, `components/customer/*`, `interfaces/Customer.ts` and `services/CustomerService.ts`.

Then the packages nothing else uses, once the edits are done:

```bash
docker compose exec -u www-data app composer remove maatwebsite/excel
```

Then delete `backend/config/excel.php`.

## 6. Check it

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

## 7. Your first feature

Follow how customers is made, in this order:

1. Migration and model, with a `company_id` and the `HasUuid` trait.
2. Policy, checking both the business and the permission. Add the permissions to `PermissionSeeder`.
3. Request, controller, resource and routes.
4. A line in `BusinessSeparationTest`, so another business can never open the records.
5. Page, service and interface in the frontend, then a route and a menu item with its permission.
6. If customers' own software needs it: `ApiRules`, `ApiShapes`, `ApiReference`, `routes/public.php`, and an ability in
   `config/public_api.php`. The reference test fails until the documentation matches.
7. If AI assistants need it: a read-only tool that extends `AppTool`, listed in `AppServer`.

## 8. Before it goes live

- `APP_ENV=production`, `APP_DEBUG=false`, and a new `APP_KEY`.
- Run `php artisan db:seed --class=PermissionSeeder`, **not** the full seeder: that adds sign-ins whose password is `password`.
- Run `php artisan passport:keys` once for the AI assistant connector. Keep both files private (`chmod 600`).
- Point `PUBLIC_API_URL` at its own address, such as `https://developers.example.com`.
- Add Cloudflare Turnstile keys to turn on the human check at sign-up (`TURNSTILE_SECRET`, `VITE_TURNSTILE_SITE_KEY`).
- Keep a queue worker and `php artisan schedule:work` (or cron) running, or no email goes out.

## Adding to the shell

Put something in the shell only if nearly every project needs it. Anything else is more to clear out each time, so keep it
in the project it was built for and copy it across when a second project wants it.
