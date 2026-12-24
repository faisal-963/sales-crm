# Map of the code

Where everything is, and the few rules that hold it together. What the app does is in the [README](../README.md), every endpoint in [api-contract.md](api-contract.md).

## A request, from top to bottom

`routes/api.php` → a thin controller in `app/Http/Controllers/Api` → a Form Request that checks the input → a service that does the work → a Resource that shapes the JSON.

## Feature by feature

| Feature | Server | Screen (`resources/js/pages`) | Tests (`tests/Feature`) |
|---|---|---|---|
| Who sees what | `Models/Concerns/BelongsToCompany`, `Policies/RecordAccess`, `Rules/VisibleRecord` | | `RecordAccessTest` |
| Clients, handover | `Services/Companies/CompanyService` | `CompaniesPage`, `CompanyPage` | `CompanyTest` |
| Client import | `Services/Companies/CompanyImport` | `components/CompanyImportModal` | `CompanyImportTest` |
| Pipeline and deals | `Services/Deals/DealService` | `PipelinePage`, `DealPage`, `composables/useBoard` | `DealTest`, `DealBoardTest` |
| Quotes, approval, PDF | `Services/Quotes/` | `QuotesPage`, `QuotePage`, `QuoteEditorPage` | `QuoteTest`, `QuoteApprovalTest` |
| Price list | `ProductController` | `ProductsPage` | `ProductTest` |
| Targets | `Services/Targets/TargetService` | `TargetsPage` | `TargetTest` |
| Forecast, time per stage, losses, best | `Services/Reports/SalesAnalysis`, one method each | `ReportsPage`, `components/reports/` | `SalesAnalysisTest` |
| Dashboard, team report | `Services/Reports/ReportService` | `DashboardPage`, `TeamPage` | `ReportTest` |
| Stages, types, extra fields, templates | `Services/Setup/`, `config/templates.php` | `CustomizePage`, `components/setup/` | `SetupTest` |

## Rules

- **One ownership rule:** a record belongs to whoever owns its company. Every list starts with `visibleTo($user)`, every single record passes the `access` gate, every id in a form passes `VisibleRecord`. What you may not see answers `404`.
- **Only `DealService` changes a stage, only `QuoteService` changes a status.** The demo data goes through them too, so the history is always complete.
- **Stages and types are data.** Code may only name the two outcomes, `Stage::WON` and `Stage::LOST`.
- **Money** is an integer in cents and percentages are basis points. They become text only at the edge, in `Support/Money`.
- A quote keeps its own copy of the price. Closed deals and submitted quotes do not change.
- The server says what a user may do with a quote (`can`), and the screen only reads it.

## How to add a report

1. A public method in `SalesAnalysis` that starts from `visibleTo($viewer)`, a method in the controller and a route.
2. A component in `resources/js/components/reports/` that uses `useResource` and `ReportPanel`, and one line in `reportTabs.js`.
3. Texts in `resources/js/messages/en.js` and `ar.js`, and the answer in `api-contract.md`.
4. A test with figures worked out by hand.

## Screen

`api.js` talks to the server, `auth.js` holds the token and the user, `setup.js` the stages, types and currency, `labels.js` turns codes into words, `csv.js` makes the Excel files. `composables/` has the repeated work: `useList` for tables, `useResource` for one record or report, `useForm` for forms. `kit/` and `resources/css/kit.css` are shared with my other projects.
