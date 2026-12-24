# Sales CRM: API contract

Base `/api`, JSON only, Sanctum bearer token (except `POST /login`). Money is a decimal string (`"1250.00"`). Dates are `YYYY-MM-DD`, date-times ISO 8601. Paginated lists return Laravel's `{ data, links, meta }` (25 per page); everything else returns `{ data }`.

Errors: `401` no/expired token · `403` your role may not do this action · `404` missing **or outside what you may see** · `409 { message }` conflicts with the current state · `422 { message, errors: { field: [..] } }` invalid input.

Language: `Accept-Language: ar` gives validation errors, refusals and the quote PDF in Arabic; anything else is answered in English. Codes and stored data are never translated.

The interface calls a company a **client**: it can be a business or a person.

## Who sees what

Each user has one role and may have a manager (`manager_id`).

The limits for reps and managers are the defaults; an admin can change them (`PUT /setup/business`).

| Role | Sees | Discount limit |
|---|---|---|
| `rep` | companies they own | 10% |
| `manager` | their own companies and those of their direct reports | 25% |
| `admin` | everything | 100% |

Access is decided by **one thing: who owns the company**. Contacts, deals, activities and quotes inherit it. Only managers and admins may change a company's owner, and only to an active user they can see (themselves or a direct report; admins: anyone). When the owner changes, open deals and open activities move to the new owner; closed deals keep the old one, who earned the sale.

`UserRef = { id, name }`

## Auth

- `POST /login` `{ email, password }` → `{ token, token_type, expires_at }` (422 on wrong credentials or deactivated account)
- `GET /me` → `{ data: User & { discount_limit: 10, can: { manage_users: bool, assign_owner: bool, customize: bool } } }`
- `POST /logout`

## Users

- `GET /users/assignable` → `{ data: UserRef[] }` active users you may assign as owner (a rep gets only themselves)
- Admin only: `GET /users` → `{ data: User[] }` · `POST /users` `{ name, email, password (8+, letters+numbers), role, manager_id? }` → 201 · `PATCH /users/{id}` any of `{ name, password, role, manager_id, is_active }` · `DELETE /users/{id}` → 204; 409 for yourself, or when the user has companies or past work (deactivate instead)

`User = { id, name, email, role, manager: UserRef|null, is_active }`. `manager_id` must be an active manager, and only reps have one. Admins cannot deactivate or demote themselves (422). A new password signs the user out everywhere else. A user who still owns companies cannot be deactivated, and a manager who still has reports cannot be demoted or deactivated (409).

## Setup

What the business can change without code: sales stages, types, extra fields, currency and discount limits. Everything below uses these keys.

- `GET /setup` (everyone) → `{ data: { stages: Stage[], company_types: Type[], activity_types: Type[], fields: { company: Field[], contact: Field[], deal: Field[] }, currency } }`

`Name = { en, ar }` · `Stage = { id, key, name: Name, probability, on_quote_sent, open, deleted }` (deleted stages are listed so old history can still be named) · `Type = { id, key, name: Name, fixed }` · `Field = { id, key, name: Name, type: text|number|date|choice|yes_no, options: [{ key, name: Name }]|null, required }`

Admin only. Each of these answers with the full details, so a client never has to reload:

- `GET /setup/details` → the setup plus `usage` (how many records use each stage, type and field), `business` and `templates`
- `POST /setup/stages` `{ name, probability, on_quote_sent }` · `PUT` / `DELETE /setup/stages/{id}`. `won` and `lost` can be renamed, but not deleted or moved.
- `POST /setup/choices` `{ list: company_types|activity_types, name }` · `PUT` / `DELETE /setup/choices/{id}`. `lead` and `customer` can be renamed, but not deleted.
- `POST /setup/fields` `{ entity: company|contact|deal, name, type, options?, required }` · `PUT` / `DELETE /setup/fields/{id}`. The type cannot change; deleting a field deletes its values.
- `PUT /setup/{stages|choices|fields}/order` `{ ids: [..] }`
- `PUT /setup/business` `{ seller_name, seller_details, currency, discount_rep, discount_manager }`
- `POST /setup/templates/{key}` with `general`, `real_estate`, `clinic`, `contracting`, `training` or `agency`. Open deals move to the new stage that is about as far along; entered values stay.

Deleting a stage or type that is in use needs `?move_to={key}` for its records, otherwise 409. A `name` is one text and applies in both languages; the names that come with the app and its templates are translated.

**Extra fields on records.** Companies, contacts and deals carry `custom: { [key]: value|null }` and accept the same object on `POST` and `PUT` (errors come as `custom.{key}`). Text and number values are included in `search`.

## Companies

- `GET /companies?search=&type=&owner_id=&page=` (search: name, city, email, phone)
- `GET /companies/{id}` → Company plus `contacts: Contact[]`, `deals: Deal[]`
- `POST /companies` · `PUT /companies/{id}` `{ name, type, industry?, email?, phone?, website?, city?, notes?, owner_id? }` (owner defaults to you; omitted optional fields on PUT keep their value)
- `DELETE /companies/{id}` → 204; 409 if it has deals
- `POST /companies/import/preview` `{ csv }` (the text of the file) → `{ data: [{ line, data, problem: string|null }] }`, saves nothing. The first line names the columns in English or Arabic, only the name is required, up to 1000 clients. A client counts as known when one of yours has the same name, email or phone.
- `POST /companies/import` `{ csv }` → 201 `{ data: { added } }`: the lines without a problem, as leads owned by you

`Company = { id, name, type: key, industry, email, phone, website, city, notes, owner: UserRef, contacts_count, open_deals_count, open_deals_value, custom, created_at }`

A `lead` becomes a `customer` automatically when one of its deals is won.

## Contacts

- `GET /contacts?search=&company_id=&page=` (search: name, email, phone, company name)
- `POST /contacts` `{ company_id, name, job_title?, email?, phone? }` → 201 · `PUT /contacts/{id}` (company cannot change) · `DELETE /contacts/{id}` → 204 (deals keep existing, their contact becomes null)

`Contact = { id, name, job_title, email, phone, custom, company: { id, name } }`

## Deals (pipeline)

The stages come from the setup. A new installation starts with, in order and with win probability: `new` 10%, `qualified` 25%, `proposal` 50%, `negotiation` 75%, `won` 100%, `lost` 0%.

- `GET /deals/board?owner_id=&search=` → `{ data: Column[] }` for the kanban, one per stage in order. `Column = { key, probability, count, total_value, deals: Deal[] }`. Open stages contain every deal; `won` and `lost` only those closed in the last 30 days (count and total too).
- `GET /deals?search=&stage=&open=1&owner_id=&company_id=&page=` (`open=1`: neither won nor lost)
- `GET /deals/{id}` → Deal plus `history: [{ from: key|null, to: key, user: UserRef|null, at }]` (oldest first), `quotes: Quote[]`, `activities: Activity[]`
- `POST /deals` `{ company_id, title, value, contact_id?, expected_close_date? }` → 201 in the first stage
- `PUT /deals/{id}` `{ title, value, contact_id?, expected_close_date? }` (contact must belong to the company; 409 once closed)
- `POST /deals/{id}/move` `{ stage, lost_reason? }` → Deal. Any open stage to any stage. `lost` requires `lost_reason` (422). Closed deals can only be reopened to the last open stage, by a manager or admin (reps 403; other targets 409). Reopening a won deal turns its accepted quote into `declined`: the earlier agreement no longer stands.
- `DELETE /deals/{id}` → 204; 409 if it has quotes or is closed

`Deal = { id, title, value, stage: key, probability, weighted_value, expected_close_date, is_overdue (open and past the expected date), closed_at, lost_reason, owner: UserRef, company: {id,name}, contact: {id,name}|null, custom, created_at }`

## Activities

- `GET /activities?status=overdue|today|upcoming|open|done&type=&company_id=&deal_id=&user_id=&page=`. Open ones are ordered by due date, done ones newest first.
- `GET /activities/counts` → `{ data: { overdue, today, upcoming } }` for your visible scope
- `POST /activities` `{ company_id, type, subject, due_at, deal_id?, notes? }` → 201, assigned to the company's owner · `PUT /activities/{id}` `{ type, subject, due_at, deal_id?, notes? }` (409 once done) · `POST /activities/{id}/complete` `{ outcome? }` · `POST /activities/{id}/reopen` · `DELETE /activities/{id}` → 204

`Activity = { id, type: key, subject, notes, outcome, due_at, completed_at, status: overdue|today|upcoming|done, assignee: UserRef, company: {id,name}, deal: {id,title}|null }`

## Quotes

Life cycle: `draft → approved → sent → accepted | declined`, with `pending_approval` in between when the discount is above the submitter's limit.

- `GET /products?search=&page=` → `{ id, name, unit_price }`, the price list for quote items · admins: `POST /products`, `PUT /products/{id}` `{ name, unit_price }`, `DELETE /products/{id}`. Quotes copy the name and price, so they never change afterwards.
- `GET /quotes?status=&deal_id=&search=&awaiting_me=1&page=` (`awaiting_me`: pending quotes you may approve)
- `GET /quotes/{id}` → Quote with `items`
- `POST /quotes` `{ deal_id, discount_percent?, tax_percent?, valid_until?, notes?, items: [{ description, quantity (integer ≥ 1), unit_price }] }` → 201 draft (409 if the deal is closed)
- `PUT /quotes/{id}` same without `deal_id`; items are replaced. Drafts only (409).
- `DELETE /quotes/{id}` drafts only (409)
- `POST /quotes/{id}/submit` → `approved` if the discount is within your limit, otherwise `pending_approval`
- `POST /quotes/{id}/approve` → approved. 403 unless the discount is within **your** limit, or if you submitted it.
- `POST /quotes/{id}/reject` `{ reason }` → back to `draft`, reason kept in `rejection_reason` until the next submit. Same people as approve.
- `POST /quotes/{id}/send` → `sent` (approved only); a deal that has not come that far moves to the stage marked `on_quote_sent`
- `POST /quotes/{id}/accept` → `accepted` (sent only): the deal's value becomes the quote's pre-tax net and the deal is won; its other open quotes are declined
- `POST /quotes/{id}/decline` → `declined` (sent only)
- `GET /quotes/{id}/pdf` → `application/pdf` (needs the bearer header: fetch as blob). Drafts and pending quotes carry a "DRAFT" mark.

An action that does not fit the current status returns 409.

`Quote = { id, number: "Q-2026-0001", status, subtotal, discount_percent: "12.50", discount_amount, net, tax_percent, tax_amount, total, valid_until, is_expired, notes, rejection_reason, deal: {id,title}, company: {id,name}, created_by: UserRef, submitted_by: UserRef|null, approved_by: UserRef|null, approved_at, sent_at, created_at, can: { update, delete, submit, approve, send, close } }`; `items: [{ id, description, quantity, unit_price, line_total }]`. `can` says what **you** can do now, so the UI never guesses.

## Reports (scoped to what you see)

- `GET /reports/dashboard` → `{ data: { open_deals, open_value, weighted_value, won_this_month: { count, value }, win_rate: "62.5"|null, overdue_activities, quotes_awaiting_me, funnel: [{ key, count, value }] (open stages), won_by_month: [{ month: "2026-12", count, value }] (last 6 months, oldest first, zeros included) } }`. Win rate = won ÷ (won + lost) over the last 90 days, null with no closed deals.
- `GET /reports/team` (manager/admin, reps 403) → `{ data: [{ user: UserRef, open_deals, open_value, won_count, won_value, lost_count, win_rate, overdue_activities }] }`, won/lost over the last 90 days
- `GET /reports/forecast` → `{ data: { this_month: Progress, months: [{ month, count, value, weighted }] (six, this one first), late, later, undated: { count, value, weighted } } }`. Open deals by the month they should close; `weighted` is the value times the chance of the stage.
- `GET /reports/losses` → `{ data: { total: { count, value }, won_count, reasons: [{ reason, count, value }], stages: [{ key, count }] } }`, the last year. Reasons that differ only in capitals or a final full stop count as one.
- `GET /reports/stage-times` → `{ data: { stages: [{ key, average_days: number|null, open_deals }], slow: [{ id, title, company, stage, days, value }] } }`. Slow: more than 1.5 times the average, and more than a week.
- `GET /reports/best` → `{ data: { total, clients: [{ id, name, count, value }], products: [{ name, quantity, value }] } }`, the last year, ten each. Products come from accepted quotes.

## Targets

- `GET /targets?month=2026-12` → `{ data: { month, month_passed: 0–100, team: Progress, people: [{ user: { id, name }, ...Progress }] } }`, the people you may see
- `PUT /targets` (manager/admin) `{ month, targets: [{ user_id, amount: "9000.00"|null }] }` → the month again. No amount removes the target.

`Progress = { target: "9000.00"|null, won, percent: number|null }`
