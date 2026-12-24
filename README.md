# Sales CRM

A CRM that fits any line of work: clients, a drag-and-drop pipeline, follow-ups, and quotes whose discounts go through an approval process. Stages, types and fields are set up on screen, not in code. Laravel REST API with a Vue.js single-page app, in English and Arabic.

Built by **Faisal Al-Atasi**, a software engineer who builds ERP and business systems that are accurate, fast and easy to use. All people, companies and figures in the demo are fictional.

**Stack:** PHP 8.4, Laravel, Sanctum, Vue.js + Vue Router + Tailwind CSS (Vite), mPDF, PHPUnit 12, SQLite or MySQL 8, Docker, GitHub Actions.

![Pipeline](docs/screenshots/pipeline.jpg)

| Dashboard | Quote waiting for approval |
|---|---|
| ![Dashboard](docs/screenshots/dashboard.jpg) | ![Quote](docs/screenshots/quote.jpg) |
| **A deal with its history** | **Follow-ups** |
| ![Deal](docs/screenshots/deal.jpg) | ![Activities](docs/screenshots/activities.jpg) |
| **Targets, person by person** | **Forecast against the target** |
| ![Targets](docs/screenshots/targets.jpg) | ![Forecast](docs/screenshots/forecast.jpg) |
| **Where deals get stuck** | **Why deals are lost** |
| ![Time per stage](docs/screenshots/stage-times.jpg) | ![Lost deals](docs/screenshots/losses.jpg) |
| **Best clients and products** | **Importing clients** |
| ![Best clients and products](docs/screenshots/best.jpg) | ![Client import](docs/screenshots/client-import.jpg) |

**Made to fit: start from a line of work, then change any detail**

![Customize](docs/screenshots/customize.jpg)

**The same board in Arabic, right to left**

![Pipeline in Arabic](docs/screenshots/pipeline-ar.jpg)

## Contents

- [Features](#features)
- [Fits any line of work](#fits-any-line-of-work)
- [Who sees what](#who-sees-what)
- [Quotes and discount approval](#quotes-and-discount-approval)
- [Data model](#data-model)
- [API](#api)
- [Getting started](#getting-started)
- [Tests](#tests)
- [Design decisions](#design-decisions)
- [Roadmap](#roadmap)

## Features

- **Customize** the sales stages, the types of clients and follow-ups, extra fields, currency and discount limits. Six templates give a quick start.
- **Pipeline** as a kanban board. Every move is written to the deal's history, a lost deal needs a reason, and a won deal turns a lead into a customer.
- **Quotes** with line items, discount, tax and a PDF. Discounts above your limit need a manager's approval.
- **Price list** to pick from while writing a quote. A quote keeps its own copy of the price, and an old quote can be copied into a new one for any deal.
- **Client import** from a CSV file, with a preview that explains every line and skips clients you already have.
- **Follow-ups** such as calls, meetings and tasks, sorted into overdue, today and upcoming.
- **Team visibility:** reps see their own clients, managers see their team, admins see everything.
- **Handover:** giving a client to another rep moves its open deals and open follow-ups with it. Closed deals stay credited to whoever closed them.
- **Targets** per person and month, with a line that shows how much of the month is over, so everybody sees whether they are on track.
- **Forecast** of the next six months against the target, **time per stage** with the deals that are slower than usual, **reasons for lost deals**, and the **best clients and products**. Each one can be exported to Excel.
- **Dashboard and team report:** weighted pipeline, win rate, sales by month and results per person, always limited to what the viewer may see.
- **Arabic and English**, with full right-to-left layout, light and dark themes, and a quick finder (Ctrl+K). The quote PDF comes in the language of the screen, with properly joined Arabic letters.

## Fits any line of work

An admin opens *Customize* and picks a template (general sales, real estate, clinic, contracting, training or agency), then changes whatever they like:

- **Stages:** add, rename, reorder and delete, each with its own chance to win. *Won* and *Lost* always exist, because the reports depend on them.
- **Types** of clients and follow-ups.
- **Extra fields** on clients, contacts and deals: text, number, date, choice or yes/no. They appear in the forms, on the record and in the search.
- **Business details:** the name on the quotes, the currency and the discount limits.

Nothing gets lost on the way. Deleting a stage or type that is in use first asks where its records should go, and a new template moves open deals to the stage at about the same distance from the sale.

Every section has full create, read, update and delete. The two exceptions are deliberate, and the screen says why: closed deals and submitted quotes stay as they are, because reports and agreements rest on them.

## Who sees what

| Role | Sees | May discount (default) |
|---|---|---|
| Rep | companies they own | up to 10% |
| Manager | their own companies and those of their direct reports | up to 25% |
| Admin | everything | any discount |

Everything hangs on **one rule: who owns the company** (a "client" on screen). Contacts, deals, activities and quotes inherit it.

- Lists use a `visibleTo($user)` query scope, defined once for companies and once (in the `BelongsToCompany` trait) for everything below them.
- Routes for a single record check the same scope through one `access` gate (`App\Policies\RecordAccess`).
- Ids in request bodies are checked by the `VisibleRecord` validation rule, so a rep cannot attach a deal to someone else's company by guessing its id.

A record you may not see answers `404`, not `403`, so the API never confirms that it exists.

## Quotes and discount approval

```mermaid
stateDiagram-v2
    [*] --> draft
    draft --> approved: submit, discount within your limit
    draft --> pending_approval: submit, discount above your limit
    pending_approval --> approved: approve
    pending_approval --> draft: reject, with a reason
    approved --> sent: send
    sent --> accepted: customer agrees
    sent --> declined: customer refuses
```

- The approver needs a limit that covers the discount and cannot be the person who submitted it. An 18% discount from a rep goes to the manager; 30% needs an admin.
- **Accepting** a quote sets the deal's value to the quoted net amount, wins the deal and declines its other open quotes.
- An action that does not fit the current status answers `409` and changes nothing. Each change locks the quote and re-reads it first, so a double click or two managers deciding at once cannot apply it twice.
- Every quote in the API carries a `can` object (`submit`, `approve`, `send`, …) computed for the current user. The UI shows buttons from that and never repeats the rules.

**Totals** are computed in integer cents, with percentages in basis points: `discount = subtotal × discount%`, `tax = (subtotal − discount) × tax%`, each rounded half a cent up. No floating point is involved.

## Data model

```mermaid
erDiagram
    users ||--o{ users : "manages"
    users ||--o{ companies : "owns"
    companies ||--o{ contacts : ""
    companies ||--o{ deals : ""
    companies ||--o{ activities : ""
    deals ||--o{ deal_stage_changes : "history"
    deals ||--o{ quotes : ""
    deals |o--o{ activities : ""
    contacts |o--o{ deals : ""
    quotes ||--|{ quote_items : ""
    stages ||--o{ deals : "key"
    choices ||--o{ companies : "type key"
    choices ||--o{ activities : "type key"
    users ||--o{ sales_targets : "per month"
```

The setup lives in `stages`, `choices`, `custom_fields` and `settings`. Values of extra fields are kept in a JSON column `custom` on companies, contacts and deals.

`deals.owner_id` is stored separately from `companies.owner_id`: it follows the company while the deal is open and freezes when it closes. That is what keeps past results correct after a handover.

## API

The complete contract, with every field, filter and error, is in [docs/api-contract.md](docs/api-contract.md), and the map of the code in [docs/architecture.md](docs/architecture.md). In short:

| Area | Endpoints |
|---|---|
| Auth | `POST /login`, `POST /logout`, `GET /me` |
| Companies, contacts | `GET`, `POST`, `PUT`, `DELETE` on `/companies` and `/contacts`, plus `POST /companies/import/preview` and `POST /companies/import` |
| Price list | `GET /products`; admins: `POST`, `PUT`, `DELETE` |
| Deals | the same on `/deals`, plus `GET /deals/board` and `POST /deals/{id}/move` |
| Activities | the same on `/activities`, plus `/counts`, `/{id}/complete` and `/{id}/reopen` |
| Quotes | the same on `/quotes`, plus `submit`, `approve`, `reject`, `send`, `accept`, `decline` and `pdf` |
| Reports | `GET /reports/dashboard`, `/reports/team`, `/reports/forecast`, `/reports/stage-times`, `/reports/losses`, `/reports/best` |
| Targets | `GET /targets?month=`; managers: `PUT /targets` |
| Users | `GET /users/assignable`; admins: `GET`, `POST /users`, `PATCH`, `DELETE /users/{id}` |
| Setup | `GET /setup`; admins: `POST`, `PUT`, `DELETE` on `/setup/stages`, `/setup/choices` and `/setup/fields`, plus `/setup/business` and `/setup/templates/{key}` |

**Language:** send `Accept-Language: ar` to get validation errors, refusals and the quote PDF in Arabic; anything else is answered in English. Codes and stored data are never translated.

```bash
TOKEN=$(curl -s http://localhost:8000/api/login -H "Accept: application/json" \
  -d email=rep@example.com -d password=password | sed -E 's/.*"token":"([^"]+)".*/\1/')

curl -s http://localhost:8000/api/deals/board -H "Accept: application/json" -H "Authorization: Bearer $TOKEN"
```

## Getting started

### Local (SQLite)

Requirements: PHP 8.4.1+ with `pdo_sqlite`, Composer 2, Node 22.

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
npm install && npm run build
php artisan serve
```

Open <http://localhost:8000> and pick a role on the login page. The password is `password` for all of them:

| Account | Role |
|---|---|
| `admin@example.com` | Admin |
| `manager@example.com` | Manager of the two reps |
| `rep@example.com`, `rep2@example.com` | Reps |

Try this: sign in as `manager@example.com`, open *Quotes → Awaiting my approval* and decide on the 18% discount.

To start again with fresh demo data at any time: `composer demo`. It empties the database first.

### Docker (MySQL 8)

```bash
npm install && npm run build   # the image has no Node.js; the project folder is mounted
docker compose up --build
```

The app runs on <http://localhost:8000> and MySQL on port 3308. Migrations and demo data are applied on the first start.

`APP_TIMEZONE` in `.env` decides when "today" and "this month" start.

## Tests

```bash
php artisan test
```

The suite runs on in-memory SQLite; GitHub Actions also runs it on MySQL 8. The most important parts are the access matrix (every role against every single-record endpoint), every quote action in every wrong status, and reports against hand-computed figures. `LocalizationTest` checks the Arabic answers and that both language files have the same keys; `npm run check:i18n` does the same for the interface.

## Design decisions

- **One ownership rule.** Visibility could have been stored on every record. Deriving it from the company means there is one place to get right, one place to test, and a handover is a single update.
- **Records store the key of a stage or type, not its id or name.** Renaming changes nothing in the records, and the two outcomes the rules depend on, `won` and `lost`, are simply keys that cannot be deleted.
- **Extra fields are a JSON column, not a table of values.** Reading a list of clients stays one query however many fields there are. The price is that searching them cannot use an index, which is fine at the size of a sales team.
- **A role column, not a permissions table.** Three fixed roles with clear meanings do not need configurable permissions. My [inventory project](https://github.com/faisal-963/inventory-accounting-api) shows the other approach: roles and wildcard permissions as data.
- **State changes live in services.** `DealService` and `QuoteService` are the only code that changes a stage or a status. The board, the deal page, an accepted quote and the demo seeder all go through them, so history and side effects cannot be skipped.
- **Quote numbers come from the row id** (`Q-2026-0042`). Counting existing quotes would hand out the same number twice when two people save at the same moment.
- **A win rate of "none yet" is not 0%.** With no closed deals the API returns `null`.
- **mPDF, not DomPDF,** draws the quotes: DomPDF cannot join Arabic letters or lay a page out from right to left.
- **Lazy loading is an error outside production**, so a missing eager load shows up in development and not as a slow page.

## Roadmap

- Notifications when a quote needs approval and when an activity is due.
- Import of contacts from CSV, next to the clients.
- An API token per integration, limited to reading.

## License

Copyright (c) 2026 Faisal Al-Atasi. [All rights reserved](LICENSE): the code is here to read, not to reuse. The IBM Plex fonts in `resources/fonts` have their own license, in the same folder.
