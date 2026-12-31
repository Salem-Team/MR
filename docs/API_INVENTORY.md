# API inventory (Laravel routes at the start of the migration)

Moved to NestJS so far: `/api/v1/branches` (list, create, update, delete), `/login`, `/logout`, `/register`, `/two-factor-challenge`, everything under roles, permissions and user-access, and the `/branches`, `/hr/departments` and `/hr/employees` screens with `/hr/employees/{employee}/statement`, `/terminate` and `/reactivate` (not their exports, the Excel import or employee documents); under `/hr` also attendance, shifts, work sites, leaves, overtime, permission requests, short leaves, salaries, salary adjustments, salary advances, the overview, settings, reports, designations, award types, awards (not giving or deleting one, certificates or performance), penalties, leave types, insurance and its plans, salary templates, training and recruitment (not adding an applicant or CV files) (not their exports, downloads, statistics, calendars and pending lists, asking for an advance, or editing and deleting a permission or a short leave); `/crm/deals`, `/crm/dashboard` and the sales settings under `/system/settings`; and under `/leads`: the list, the file, create, edit, assign, qualify, follow-up, notes, the journey steps that take no file, the inspection card (reading), the portal password and `/leads/{client}/boq` with its columns; and under `/inventory`: every screen and form except exports, imports, templates, assets, receiving an order, and item forms sent as files; and under `/finance`: the overview, `/reports/*` for reading, `chart-of-accounts` with analyses and log, `journal-entries`, `fiscal-periods`, `fiscal-years`, `cost-centers` and `budgets` (not exports, imports, `journal-entries/from-transaction` or what is made from a bill of quantities). Also there: `invoices`, `payments`, `expenses`, `bank-accounts`, `treasury` and `treasury/transfers` (not their exports, files or printed copies). And `vouchers`, `suppliers`, `supplier-invoices`, `liabilities`, `cheques`, bank instruments, client and subcontractor claims, `credit-notes`, `price-quotes`, `price-quote-sections`, `estimates`, `proposals`, `workflow-queue`, `supply-orders/{id}/order`, `petty-cash` (not saving an edit), `government-invoices`, `reconciliations` (not importing a statement), `client-files` with their invoices, and `ai-cfo` (not its export). And under `/projects`: the list, a project, `overview`, `phases`, `execution`, `costs`, `reports`, `status`, `stages`, `design/{type}`, `boq/*` and deleting (not saving the form, files, chat, import or export); `/work/tasks` (not its export); and under `/api/tasks/{task}`: adding and finishing a subtask, finishing the task or a file, and comments without files. And `/work/contracts`: the list, a contract, `create` and `edit` (the pages), `activities`, `activate`, `open-project`, `payment-schedule`, `boq-document` with its `template`, and deleting (not saving the form, attachments, print, preview, PDF, mail or export); `/work/boq-contract/{client}`; and `/finance/price-quotes/{id}/convert-to-contract`. And `/work/timesheet` with a record, its `create` and `edit` pages, saving (not `PATCH`), deleting, `approve` and `reject` (not its export), and `/work/roadmap` with its `phases` and `tasks` (not `assign` and `unassign`). And under `/site`: `contact-infos`, `services`, `blog-settings`, `article-leads`, and `resource-articles` for reading with its `create` and `edit` pages (not saving or deleting an article); and under `/landing`: `content`, `contacts`, `footer`, `stats`, `about`, and `trust` with its heading and the pages of a partner (not saving or deleting one). And what visitors open and send: `/`, `/services`, `/locations`, `/resources`, `/sitemap.xml`, `/robots.txt`, `/landing/contact` and `/resources/{slug}/register`. And `/notifications`, `/tickets` (not its export), `/kpis` and `/custodies` (not adding or deleting an expense). And `/calendar` (not for partners and clients). And `/assets` (all but its Excel files), `/system-log`, `/audit-logs` and the list `/system/trash`. And `/technical-office` (all but its Excel files and `/{client}/complete`), and receiving an order from finance. And `/qr` (all but `/export`, `/{qr}/download` and a form with a logo file), with `/qr/{qr}/scan` for everyone. And everyone's own account with its password and second sign-in step, the errors and alerts of the system, and the health checks. And a client's journey with its files and money (`/leads/{id}/journey/…/complete`, documents, inspection card and its PDF), deleting, restoring and wiping clients, and `POST /system/trash/{type}/{id}/restore`. And `/system/settings`, `/system/settings/general`, `/system/settings/modules/{module}`, `/system/settings/project-stages` and `/system/settings/project-form`. And the general reports `/reports` with their nineteen pages; the files to download are still Laravel's. And `/dashboard` and `/dashboard/updates`. The rest is still Laravel's.

1182 routes, generated from `php artisan route:list --json`. Permission is the route-level one; many controllers check more inside.

## finance (275)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/finance` | finance.index | DashboardController@index | yes | finance.dashboard.view |
| GET | `/finance/ai-cfo` | finance.ai-cfo.index | AICfoController@index | yes |  |
| GET | `/finance/ai-cfo/alerts` | finance.ai-cfo.alerts | AICfoController@alerts | yes |  |
| POST | `/finance/ai-cfo/clear-cache` | finance.ai-cfo.clear-cache | AICfoController@clearCache | yes |  |
| GET | `/finance/ai-cfo/export` | finance.ai-cfo.export | AICfoController@export | yes | finance.reports.view |
| GET | `/finance/bank-accounts` | finance.bank-accounts.index | BankAccountController@index | yes | finance.dashboard.view, finance.bank_accounts.view |
| POST | `/finance/bank-accounts` | finance.bank-accounts.store | BankAccountController@store | yes | finance.dashboard.view, finance.bank_accounts.view |
| GET | `/finance/bank-accounts/create` | finance.bank-accounts.create | BankAccountController@create | yes | finance.dashboard.view, finance.bank_accounts.view |
| GET | `/finance/bank-accounts/{bank_account}` | finance.bank-accounts.show | BankAccountController@show | yes | finance.dashboard.view, finance.bank_accounts.view |
| PUT, PATCH | `/finance/bank-accounts/{bank_account}` | finance.bank-accounts.update | BankAccountController@update | yes | finance.dashboard.view, finance.bank_accounts.view |
| DELETE | `/finance/bank-accounts/{bank_account}` | finance.bank-accounts.destroy | BankAccountController@destroy | yes | finance.dashboard.view, finance.bank_accounts.view |
| GET | `/finance/bank-accounts/{bank_account}/edit` | finance.bank-accounts.edit | BankAccountController@edit | yes | finance.dashboard.view, finance.bank_accounts.view |
| DELETE | `/finance/bank-instrument-movements/{bankMovement}` | finance.bank-instruments.movements.destroy | BankInstrumentController@destroyMovement | yes | finance.bank_instruments.delete |
| POST | `/finance/bank-instrument-movements/{bankMovement}/post` | finance.bank-instruments.movements.post | BankInstrumentController@postMovement | yes | finance.bank_instruments.edit |
| GET | `/finance/bank-instruments/{instrument}` | finance.bank-instruments.show | BankInstrumentController@show | yes | finance.bank_instruments.view |
| PUT | `/finance/bank-instruments/{instrument}` | finance.bank-instruments.update | BankInstrumentController@update | yes | finance.bank_instruments.edit |
| DELETE | `/finance/bank-instruments/{instrument}` | finance.bank-instruments.destroy | BankInstrumentController@destroy | yes | finance.bank_instruments.delete |
| POST | `/finance/bank-instruments/{instrument}/movements` | finance.bank-instruments.movements.store | BankInstrumentController@storeMovement | yes | finance.bank_instruments.edit |
| GET | `/finance/budgets` | finance.budgets.index | BudgetController@index | yes | finance.dashboard.view, finance.budgets.view |
| POST | `/finance/budgets` | finance.budgets.store | BudgetController@store | yes | finance.dashboard.view, finance.budgets.view, finance.budgets.create |
| GET | `/finance/budgets/create` | finance.budgets.create | BudgetController@create | yes | finance.dashboard.view, finance.budgets.view, finance.budgets.create |
| GET | `/finance/budgets/export` | finance.budgets.export | BudgetController@export | yes | finance.dashboard.view, finance.budgets.view |
| POST | `/finance/budgets/import` | finance.budgets.import | BudgetController@import | yes | finance.dashboard.view, finance.budgets.create |
| GET | `/finance/budgets/import/template` | finance.budgets.import-template | BudgetController@importTemplate | yes | finance.dashboard.view, finance.budgets.create |
| GET | `/finance/budgets/{budget}` | finance.budgets.show | BudgetController@show | yes | finance.dashboard.view, finance.budgets.view |
| PUT, PATCH | `/finance/budgets/{budget}` | finance.budgets.update | BudgetController@update | yes | finance.dashboard.view, finance.budgets.view, finance.budgets.edit |
| DELETE | `/finance/budgets/{budget}` | finance.budgets.destroy | BudgetController@destroy | yes | finance.dashboard.view, finance.budgets.view, finance.budgets.delete |
| POST | `/finance/budgets/{budget}/approve` | finance.budgets.approve | BudgetController@approve | yes | finance.dashboard.view, finance.budgets.approve |
| GET | `/finance/budgets/{budget}/edit` | finance.budgets.edit | BudgetController@edit | yes | finance.dashboard.view, finance.budgets.view, finance.budgets.edit |
| GET | `/finance/chart-of-accounts` | finance.chart-of-accounts.index | ChartOfAccountController@index | yes | finance.dashboard.view, finance.chart_of_accounts.view |
| POST | `/finance/chart-of-accounts` | finance.chart-of-accounts.store | ChartOfAccountController@store | yes | finance.dashboard.view, finance.chart_of_accounts.view |
| POST | `/finance/chart-of-accounts/boq-accounts` | finance.chart-of-accounts.boq-accounts | AccountAnalysisController@createBoqAccounts | yes | finance.dashboard.view, finance.chart_of_accounts.create |
| GET | `/finance/chart-of-accounts/create` | finance.chart-of-accounts.create | ChartOfAccountController@create | yes | finance.dashboard.view, finance.chart_of_accounts.view |
| GET | `/finance/chart-of-accounts/export` | finance.chart-of-accounts.export | ChartOfAccountController@export | yes | finance.dashboard.view, finance.chart_of_accounts.view |
| POST | `/finance/chart-of-accounts/import` | finance.chart-of-accounts.import | ChartOfAccountController@import | yes | finance.dashboard.view, finance.chart_of_accounts.create |
| GET | `/finance/chart-of-accounts/import/template` | finance.chart-of-accounts.import-template | ChartOfAccountController@importTemplate | yes | finance.dashboard.view, finance.chart_of_accounts.create |
| GET | `/finance/chart-of-accounts/log` | finance.chart-of-accounts.log | ChartOfAccountController@log | yes | finance.dashboard.view, finance.chart_of_accounts.view |
| POST | `/finance/chart-of-accounts/{chartOfAccount}/analyses` | finance.chart-of-accounts.analyses.store | AccountAnalysisController@store | yes | finance.dashboard.view, finance.chart_of_accounts.edit |
| POST | `/finance/chart-of-accounts/{chartOfAccount}/analyses/from-boq` | finance.chart-of-accounts.analyses.from-boq | AccountAnalysisController@importFromBoq | yes | finance.dashboard.view, finance.chart_of_accounts.edit |
| PATCH | `/finance/chart-of-accounts/{chartOfAccount}/analyses/{analysis}` | finance.chart-of-accounts.analyses.update | AccountAnalysisController@update | yes | finance.dashboard.view, finance.chart_of_accounts.edit |
| DELETE | `/finance/chart-of-accounts/{chartOfAccount}/analyses/{analysis}` | finance.chart-of-accounts.analyses.destroy | AccountAnalysisController@destroy | yes | finance.dashboard.view, finance.chart_of_accounts.edit |
| PATCH | `/finance/chart-of-accounts/{chartOfAccount}/parent` | finance.chart-of-accounts.move | ChartOfAccountController@move | yes | finance.dashboard.view, finance.chart_of_accounts.edit |
| GET | `/finance/chart-of-accounts/{chart_of_account}` | finance.chart-of-accounts.show | ChartOfAccountController@show | yes | finance.dashboard.view, finance.chart_of_accounts.view |
| PUT, PATCH | `/finance/chart-of-accounts/{chart_of_account}` | finance.chart-of-accounts.update | ChartOfAccountController@update | yes | finance.dashboard.view, finance.chart_of_accounts.view |
| DELETE | `/finance/chart-of-accounts/{chart_of_account}` | finance.chart-of-accounts.destroy | ChartOfAccountController@destroy | yes | finance.dashboard.view, finance.chart_of_accounts.view |
| GET | `/finance/chart-of-accounts/{chart_of_account}/edit` | finance.chart-of-accounts.edit | ChartOfAccountController@edit | yes | finance.dashboard.view, finance.chart_of_accounts.view |
| GET | `/finance/cheques` | finance.cheques.index | ChequeController@index | yes | finance.cheques.view |
| POST | `/finance/cheques` | finance.cheques.store | ChequeController@store | yes | finance.cheques.create |
| GET | `/finance/cheques/export` | finance.cheques.export | ChequeController@export | yes | finance.cheques.view |
| PUT | `/finance/cheques/{cheque}` | finance.cheques.update | ChequeController@update | yes | finance.cheques.edit |
| DELETE | `/finance/cheques/{cheque}` | finance.cheques.destroy | ChequeController@destroy | yes | finance.cheques.delete |
| POST | `/finance/cheques/{cheque}/move` | finance.cheques.move | ChequeController@move | yes | finance.cheques.edit |
| GET | `/finance/client-claims` | finance.client-claims.index | ProgressClaimController@index | yes | finance.progress_claims.view |
| POST | `/finance/client-claims` | finance.client-claims.store | ProgressClaimController@store | yes | finance.progress_claims.create |
| GET | `/finance/client-claims/create` | finance.client-claims.create | ProgressClaimController@create | yes | finance.progress_claims.create |
| GET | `/finance/client-claims/export` | finance.client-claims.export | ProgressClaimController@export | yes | finance.progress_claims.view |
| GET | `/finance/client-files` | finance.client-files.index | ClientFileController@index | yes | finance.dashboard.view, finance.client_files.view |
| POST | `/finance/client-files` | finance.client-files.store | ClientFileController@store | yes | finance.dashboard.view, finance.client_files.view |
| GET | `/finance/client-files/create` | finance.client-files.create | ClientFileController@create | yes | finance.dashboard.view, finance.client_files.view |
| POST | `/finance/client-files/{clientFile}/entries` | finance.client-files.entries.add | ClientFileController@addEntry | yes | finance.dashboard.view, finance.client_files.edit |
| POST | `/finance/client-files/{clientFile}/honorarium` | finance.client-files.honorarium.update | ClientFileInvoiceController@updateHonorarium | yes | finance.dashboard.view |
| GET | `/finance/client-files/{clientFile}/invoices` | finance.client-files.invoices.index | ClientFileInvoiceController@index | yes | finance.dashboard.view, finance.client_files.view |
| POST | `/finance/client-files/{clientFile}/invoices` | finance.client-files.invoices.store | ClientFileInvoiceController@store | yes | finance.dashboard.view, finance.client_files.edit |
| GET | `/finance/client-files/{clientFile}/invoices/create` | finance.client-files.invoices.create | ClientFileInvoiceController@create | yes | finance.dashboard.view, finance.client_files.edit |
| PUT | `/finance/client-files/{clientFile}/invoices/{invoice}` | finance.client-files.invoices.update | ClientFileInvoiceController@update | yes | finance.dashboard.view, finance.client_files.edit |
| DELETE | `/finance/client-files/{clientFile}/invoices/{invoice}` | finance.client-files.invoices.destroy | ClientFileInvoiceController@destroy | yes | finance.dashboard.view, finance.client_files.delete |
| POST | `/finance/client-files/{clientFile}/invoices/{invoice}/payments` | finance.client-files.invoices.payments.store | ClientFileInvoiceController@storePayment | yes | finance.dashboard.view, finance.client_files.edit |
| DELETE | `/finance/client-files/{clientFile}/invoices/{invoice}/payments/{payment}` | finance.client-files.invoices.payments.destroy | ClientFileInvoiceController@destroyPayment | yes | finance.dashboard.view, finance.client_files.delete |
| POST | `/finance/client-files/{clientFile}/renewal` | finance.client-files.renewal.set | ClientFileController@setRenewal | yes | finance.dashboard.view, finance.client_files.edit |
| GET | `/finance/client-files/{client_file}` | finance.client-files.show | ClientFileController@show | yes | finance.dashboard.view, finance.client_files.view |
| PUT, PATCH | `/finance/client-files/{client_file}` | finance.client-files.update | ClientFileController@update | yes | finance.dashboard.view, finance.client_files.view |
| DELETE | `/finance/client-files/{client_file}` | finance.client-files.destroy | ClientFileController@destroy | yes | finance.dashboard.view, finance.client_files.view |
| GET | `/finance/client-files/{client_file}/edit` | finance.client-files.edit | ClientFileController@edit | yes | finance.dashboard.view, finance.client_files.view |
| GET | `/finance/cost-centers` | finance.cost-centers.index | CostCenterController@index | yes | finance.dashboard.view, finance.cost_centers.view |
| POST | `/finance/cost-centers` | finance.cost-centers.store | CostCenterController@store | yes | finance.dashboard.view, finance.cost_centers.view, finance.cost_centers.create |
| GET | `/finance/cost-centers/create` | finance.cost-centers.create | CostCenterController@create | yes | finance.dashboard.view, finance.cost_centers.view, finance.cost_centers.create |
| PUT, PATCH | `/finance/cost-centers/{cost_center}` | finance.cost-centers.update | CostCenterController@update | yes | finance.dashboard.view, finance.cost_centers.view, finance.cost_centers.edit |
| DELETE | `/finance/cost-centers/{cost_center}` | finance.cost-centers.destroy | CostCenterController@destroy | yes | finance.dashboard.view, finance.cost_centers.view, finance.cost_centers.delete |
| GET | `/finance/cost-centers/{cost_center}/edit` | finance.cost-centers.edit | CostCenterController@edit | yes | finance.dashboard.view, finance.cost_centers.view, finance.cost_centers.edit |
| GET | `/finance/credit-notes` | finance.credit-notes.index | CreditNoteController@index | yes | finance.dashboard.view, finance.credit_notes.view |
| POST | `/finance/credit-notes` | finance.credit-notes.store | CreditNoteController@store | yes | finance.dashboard.view, finance.credit_notes.view |
| GET | `/finance/credit-notes/create` | finance.credit-notes.create | CreditNoteController@create | yes | finance.dashboard.view, finance.credit_notes.view |
| POST | `/finance/credit-notes/{creditNote}/apply` | finance.credit-notes.apply | CreditNoteController@apply | yes | finance.dashboard.view, finance.credit_notes.edit |
| GET | `/finance/credit-notes/{creditNote}/export` | finance.credit-notes.export | CreditNoteController@export | yes | finance.dashboard.view, finance.credit_notes.view |
| POST | `/finance/credit-notes/{creditNote}/notify-client` | finance.credit-notes.notify-client | CreditNoteController@notifyClient | yes | finance.dashboard.view, finance.credit_notes.edit |
| GET | `/finance/credit-notes/{credit_note}` | finance.credit-notes.show | CreditNoteController@show | yes | finance.dashboard.view, finance.credit_notes.view |
| PUT, PATCH | `/finance/credit-notes/{credit_note}` | finance.credit-notes.update | CreditNoteController@update | yes | finance.dashboard.view, finance.credit_notes.view |
| DELETE | `/finance/credit-notes/{credit_note}` | finance.credit-notes.destroy | CreditNoteController@destroy | yes | finance.dashboard.view, finance.credit_notes.view |
| GET | `/finance/credit-notes/{credit_note}/edit` | finance.credit-notes.edit | CreditNoteController@edit | yes | finance.dashboard.view, finance.credit_notes.view |
| GET | `/finance/estimates` | finance.estimates.index | LegacyFinanceQuoteRedirectController@estimatesIndex | yes | finance.dashboard.view |
| GET | `/finance/estimates/create` | finance.estimates.create | LegacyFinanceQuoteRedirectController@estimatesCreate | yes | finance.dashboard.view |
| GET | `/finance/estimates/{estimate}` | finance.estimates.show | LegacyFinanceQuoteRedirectController@estimatesShow | yes | finance.dashboard.view |
| DELETE | `/finance/estimates/{estimate}` | finance.estimates.destroy | LegacyFinanceQuoteRedirectController@estimatesDestroy | yes | finance.dashboard.view |
| GET | `/finance/estimates/{estimate}/edit` | finance.estimates.edit | LegacyFinanceQuoteRedirectController@estimatesEdit | yes | finance.dashboard.view |
| GET | `/finance/expenses` | finance.expenses.index | ExpenseController@index | yes | finance.dashboard.view, finance.expenses.view |
| POST | `/finance/expenses` | finance.expenses.store | ExpenseController@store | yes | finance.dashboard.view, finance.expenses.view |
| GET | `/finance/expenses/create` | finance.expenses.create | ExpenseController@create | yes | finance.dashboard.view, finance.expenses.view |
| POST | `/finance/expenses/import` | finance.expenses.import | ExpenseController@import | yes | finance.dashboard.view, finance.expenses.create |
| GET | `/finance/expenses/import/template` | finance.expenses.import-template | ExpenseController@importTemplate | yes | finance.dashboard.view, finance.expenses.create |
| GET | `/finance/expenses/{expense}` | finance.expenses.show | ExpenseController@show | yes | finance.dashboard.view, finance.expenses.view |
| PUT, PATCH | `/finance/expenses/{expense}` | finance.expenses.update | ExpenseController@update | yes | finance.dashboard.view, finance.expenses.view |
| DELETE | `/finance/expenses/{expense}` | finance.expenses.destroy | ExpenseController@destroy | yes | finance.dashboard.view, finance.expenses.view |
| GET | `/finance/expenses/{expense}/edit` | finance.expenses.edit | ExpenseController@edit | yes | finance.dashboard.view, finance.expenses.view |
| GET | `/finance/facilities` | finance.facilities.index | BankInstrumentController@index | yes | finance.bank_instruments.view |
| POST | `/finance/facilities` | finance.facilities.store | BankInstrumentController@store | yes | finance.bank_instruments.create |
| GET | `/finance/facilities/export` | finance.facilities.export | BankInstrumentController@export | yes | finance.bank_instruments.view |
| GET | `/finance/fiscal-periods` | finance.fiscal-periods.index | FiscalPeriodController@index | yes | finance.dashboard.view, finance.fiscal_periods.view |
| POST | `/finance/fiscal-periods` | finance.fiscal-periods.store | FiscalPeriodController@store | yes | finance.dashboard.view, finance.fiscal_periods.view |
| GET | `/finance/fiscal-periods/create` | finance.fiscal-periods.create | FiscalPeriodController@create | yes | finance.dashboard.view, finance.fiscal_periods.view |
| POST | `/finance/fiscal-periods/{fiscalPeriod}/close` | finance.fiscal-periods.close | FiscalPeriodController@close | yes | finance.dashboard.view, finance.fiscal_periods.close |
| POST | `/finance/fiscal-periods/{fiscalPeriod}/reopen` | finance.fiscal-periods.reopen | FiscalPeriodController@reopen | yes | finance.dashboard.view, finance.fiscal_periods.post_closed |
| GET | `/finance/fiscal-periods/{fiscal_period}` | finance.fiscal-periods.show | FiscalPeriodController@show | yes | finance.dashboard.view, finance.fiscal_periods.view |
| PUT, PATCH | `/finance/fiscal-periods/{fiscal_period}` | finance.fiscal-periods.update | FiscalPeriodController@update | yes | finance.dashboard.view, finance.fiscal_periods.view |
| DELETE | `/finance/fiscal-periods/{fiscal_period}` | finance.fiscal-periods.destroy | FiscalPeriodController@destroy | yes | finance.dashboard.view, finance.fiscal_periods.view |
| GET | `/finance/fiscal-periods/{fiscal_period}/edit` | finance.fiscal-periods.edit | FiscalPeriodController@edit | yes | finance.dashboard.view, finance.fiscal_periods.view |
| POST | `/finance/fiscal-years/{year}/close` | finance.fiscal-years.close | FiscalPeriodController@closeYear | yes | finance.dashboard.view, finance.fiscal_periods.close |
| POST | `/finance/fiscal-years/{year}/undo-close` | finance.fiscal-years.undo-close | FiscalPeriodController@undoYearClose | yes | finance.dashboard.view, finance.fiscal_periods.post_closed |
| GET | `/finance/government-invoices` | finance.government-invoices.index | GovernmentInvoiceController@index | yes | finance.dashboard.view, finance.government_invoices.view |
| POST | `/finance/government-invoices` | finance.government-invoices.store | GovernmentInvoiceController@store | yes | finance.dashboard.view, finance.government_invoices.view |
| GET | `/finance/government-invoices/create` | finance.government-invoices.create | GovernmentInvoiceController@create | yes | finance.dashboard.view, finance.government_invoices.view |
| GET | `/finance/government-invoices/{government_invoice}` | finance.government-invoices.show | GovernmentInvoiceController@show | yes | finance.dashboard.view, finance.government_invoices.view |
| PUT, PATCH | `/finance/government-invoices/{government_invoice}` | finance.government-invoices.update | GovernmentInvoiceController@update | yes | finance.dashboard.view, finance.government_invoices.view |
| DELETE | `/finance/government-invoices/{government_invoice}` | finance.government-invoices.destroy | GovernmentInvoiceController@destroy | yes | finance.dashboard.view, finance.government_invoices.view |
| GET | `/finance/government-invoices/{government_invoice}/edit` | finance.government-invoices.edit | GovernmentInvoiceController@edit | yes | finance.dashboard.view, finance.government_invoices.view |
| GET | `/finance/guarantees` | finance.guarantees.index | BankInstrumentController@index | yes | finance.bank_instruments.view |
| POST | `/finance/guarantees` | finance.guarantees.store | BankInstrumentController@store | yes | finance.bank_instruments.create |
| GET | `/finance/guarantees/export` | finance.guarantees.export | BankInstrumentController@export | yes | finance.bank_instruments.view |
| GET | `/finance/invoices` | finance.invoices.index | InvoiceController@index | yes | finance.dashboard.view, finance.invoices.view |
| POST | `/finance/invoices` | finance.invoices.store | InvoiceController@store | yes | finance.dashboard.view, finance.invoices.view |
| GET | `/finance/invoices/create` | finance.invoices.create | InvoiceController@create | yes | finance.dashboard.view, finance.invoices.view |
| GET | `/finance/invoices/export` | finance.invoices.export-list | InvoiceController@exportList | yes | finance.dashboard.view, finance.invoices.export |
| GET | `/finance/invoices/{invoice}` | finance.invoices.show | InvoiceController@show | yes | finance.dashboard.view, finance.invoices.view |
| PUT, PATCH | `/finance/invoices/{invoice}` | finance.invoices.update | InvoiceController@update | yes | finance.dashboard.view, finance.invoices.view |
| DELETE | `/finance/invoices/{invoice}` | finance.invoices.destroy | InvoiceController@destroy | yes | finance.dashboard.view, finance.invoices.view |
| POST | `/finance/invoices/{invoice}/attachments` | finance.invoices.attachments.upload | InvoiceController@uploadAttachment | yes | finance.dashboard.view, finance.invoices.edit |
| DELETE | `/finance/invoices/{invoice}/attachments/{attachment}` | finance.invoices.attachments.delete | InvoiceController@deleteAttachment | yes | finance.dashboard.view, finance.invoices.edit |
| GET | `/finance/invoices/{invoice}/attachments/{attachment}/download` | finance.invoices.attachments.download | InvoiceController@downloadAttachment | yes | finance.dashboard.view, finance.invoices.view |
| GET | `/finance/invoices/{invoice}/attachments/{attachment}/view` | finance.invoices.attachments.view | InvoiceController@viewAttachment | yes | finance.dashboard.view, finance.invoices.view |
| GET | `/finance/invoices/{invoice}/edit` | finance.invoices.edit | InvoiceController@edit | yes | finance.dashboard.view, finance.invoices.view |
| GET | `/finance/invoices/{invoice}/export` | finance.invoices.export | InvoiceController@export | yes | finance.dashboard.view, finance.invoices.view |
| GET | `/finance/journal-entries` | finance.journal-entries.index | JournalEntryController@index | yes | finance.dashboard.view, finance.journal_entries.view |
| POST | `/finance/journal-entries` | finance.journal-entries.store | JournalEntryController@store | yes | finance.dashboard.view, finance.journal_entries.view |
| GET | `/finance/journal-entries/create` | finance.journal-entries.create | JournalEntryController@create | yes | finance.dashboard.view, finance.journal_entries.view |
| POST | `/finance/journal-entries/from-transaction` | finance.journal-entries.from-transaction | JournalEntryController@createFromFinanceTransaction | yes | finance.dashboard.view, finance.journal_entries.create |
| POST | `/finance/journal-entries/import` | finance.journal-entries.import | JournalEntryController@import | yes | finance.dashboard.view, finance.journal_entries.create |
| GET | `/finance/journal-entries/import/template` | finance.journal-entries.import-template | JournalEntryController@importTemplate | yes | finance.dashboard.view, finance.journal_entries.create |
| POST | `/finance/journal-entries/{journalEntry}/approve` | finance.journal-entries.approve | JournalEntryController@approve | yes | finance.dashboard.view, finance.journal_entries.edit |
| POST | `/finance/journal-entries/{journalEntry}/post` | finance.journal-entries.post | JournalEntryController@post | yes | finance.dashboard.view, finance.journal_entries.edit |
| POST | `/finance/journal-entries/{journalEntry}/reverse` | finance.journal-entries.reverse | JournalEntryController@reverse | yes | finance.dashboard.view, finance.journal_entries.edit |
| GET | `/finance/journal-entries/{journal_entry}` | finance.journal-entries.show | JournalEntryController@show | yes | finance.dashboard.view, finance.journal_entries.view |
| PUT, PATCH | `/finance/journal-entries/{journal_entry}` | finance.journal-entries.update | JournalEntryController@update | yes | finance.dashboard.view, finance.journal_entries.view |
| DELETE | `/finance/journal-entries/{journal_entry}` | finance.journal-entries.destroy | JournalEntryController@destroy | yes | finance.dashboard.view, finance.journal_entries.view |
| GET | `/finance/journal-entries/{journal_entry}/edit` | finance.journal-entries.edit | JournalEntryController@edit | yes | finance.dashboard.view, finance.journal_entries.view |
| GET | `/finance/letters-of-credit` | finance.letters-of-credit.index | BankInstrumentController@index | yes | finance.bank_instruments.view |
| POST | `/finance/letters-of-credit` | finance.letters-of-credit.store | BankInstrumentController@store | yes | finance.bank_instruments.create |
| GET | `/finance/letters-of-credit/export` | finance.letters-of-credit.export | BankInstrumentController@export | yes | finance.bank_instruments.view |
| GET | `/finance/liabilities` | finance.liabilities.index | LiabilityController@index | yes | finance.liabilities.view |
| POST | `/finance/liabilities` | finance.liabilities.store | LiabilityController@store | yes | finance.liabilities.create |
| GET | `/finance/liabilities/export` | finance.liabilities.export | LiabilityController@export | yes | finance.liabilities.view |
| DELETE | `/finance/liabilities/payments/{payment}` | finance.liabilities.payments.destroy | LiabilityController@destroyPayment | yes | finance.liabilities.delete |
| PUT | `/finance/liabilities/{liability}` | finance.liabilities.update | LiabilityController@update | yes | finance.liabilities.edit |
| DELETE | `/finance/liabilities/{liability}` | finance.liabilities.destroy | LiabilityController@destroy | yes | finance.liabilities.delete |
| POST | `/finance/liabilities/{liability}/pay` | finance.liabilities.pay | LiabilityController@pay | yes | finance.liabilities.pay |
| GET | `/finance/payments` | finance.payments.index | PaymentController@index | yes | finance.dashboard.view, finance.payments.view |
| POST | `/finance/payments` | finance.payments.store | PaymentController@store | yes | finance.dashboard.view, finance.payments.view |
| GET | `/finance/payments/create` | finance.payments.create | PaymentController@create | yes | finance.dashboard.view, finance.payments.view |
| GET | `/finance/payments/{payment}` | finance.payments.show | PaymentController@show | yes | finance.dashboard.view, finance.payments.view |
| PUT, PATCH | `/finance/payments/{payment}` | finance.payments.update | PaymentController@update | yes | finance.dashboard.view, finance.payments.view |
| DELETE | `/finance/payments/{payment}` | finance.payments.destroy | PaymentController@destroy | yes | finance.dashboard.view, finance.payments.view |
| GET | `/finance/payments/{payment}/edit` | finance.payments.edit | PaymentController@edit | yes | finance.dashboard.view, finance.payments.view |
| GET | `/finance/petty-cash` | finance.petty-cash.index | PettyCashController@index | yes | finance.dashboard.view, finance.petty_cash.view |
| POST | `/finance/petty-cash` | finance.petty-cash.store | PettyCashController@store | yes | finance.dashboard.view, finance.petty_cash.view |
| GET | `/finance/petty-cash/create` | finance.petty-cash.create | PettyCashController@create | yes | finance.dashboard.view, finance.petty_cash.view |
| POST | `/finance/petty-cash/{pettyCash}/approve` | finance.petty-cash.approve | PettyCashController@approve | yes | finance.dashboard.view, finance.petty_cash.approve |
| POST | `/finance/petty-cash/{pettyCash}/reimburse` | finance.petty-cash.reimburse | PettyCashController@reimburse | yes | finance.dashboard.view, finance.petty_cash.edit |
| POST | `/finance/petty-cash/{pettyCash}/reject` | finance.petty-cash.reject | PettyCashController@reject | yes | finance.dashboard.view, finance.petty_cash.approve |
| GET | `/finance/petty-cash/{petty_cash}` | finance.petty-cash.show | PettyCashController@show | yes | finance.dashboard.view, finance.petty_cash.view |
| PUT, PATCH | `/finance/petty-cash/{petty_cash}` | finance.petty-cash.update | PettyCashController@update | yes | finance.dashboard.view, finance.petty_cash.view |
| DELETE | `/finance/petty-cash/{petty_cash}` | finance.petty-cash.destroy | PettyCashController@destroy | yes | finance.dashboard.view, finance.petty_cash.view |
| GET | `/finance/petty-cash/{petty_cash}/edit` | finance.petty-cash.edit | PettyCashController@edit | yes | finance.dashboard.view, finance.petty_cash.view |
| PUT | `/finance/price-quote-sections` | finance.price-quote-sections | PriceQuoteController@sections | yes | finance.price_quotes.view |
| GET | `/finance/price-quotes` | finance.price-quotes.index | PriceQuoteController@index | yes | finance.price_quotes.view |
| POST | `/finance/price-quotes` | finance.price-quotes.store | PriceQuoteController@store | yes | finance.price_quotes.view |
| GET | `/finance/price-quotes/create` | finance.price-quotes.create | PriceQuoteController@create | yes | finance.price_quotes.view |
| GET | `/finance/price-quotes/{price_quote}` | finance.price-quotes.show | PriceQuoteController@show | yes | finance.price_quotes.view |
| PUT, PATCH | `/finance/price-quotes/{price_quote}` | finance.price-quotes.update | PriceQuoteController@update | yes | finance.price_quotes.view |
| DELETE | `/finance/price-quotes/{price_quote}` | finance.price-quotes.destroy | PriceQuoteController@destroy | yes | finance.price_quotes.view |
| POST | `/finance/price-quotes/{price_quote}/accept` | finance.price-quotes.accept | PriceQuoteController@accept | yes | finance.price_quotes.edit |
| POST | `/finance/price-quotes/{price_quote}/convert-to-contract` | finance.price-quotes.convert-to-contract | PriceQuoteController@convertToContract | yes | work.contracts.create |
| GET | `/finance/price-quotes/{price_quote}/edit` | finance.price-quotes.edit | PriceQuoteController@edit | yes | finance.price_quotes.view |
| GET | `/finance/price-quotes/{price_quote}/export` | finance.price-quotes.export | PriceQuoteController@export | yes | finance.price_quotes.view |
| GET | `/finance/progress-claims/{claim}` | finance.progress-claims.show | ProgressClaimController@show | yes | finance.progress_claims.view |
| PUT | `/finance/progress-claims/{claim}` | finance.progress-claims.update | ProgressClaimController@update | yes | finance.progress_claims.edit |
| DELETE | `/finance/progress-claims/{claim}` | finance.progress-claims.destroy | ProgressClaimController@destroy | yes | finance.progress_claims.delete |
| POST | `/finance/progress-claims/{claim}/approve` | finance.progress-claims.approve | ProgressClaimController@approve | yes | finance.progress_claims.approve |
| POST | `/finance/progress-claims/{claim}/cancel` | finance.progress-claims.cancel | ProgressClaimController@cancel | yes | finance.progress_claims.approve |
| GET | `/finance/progress-claims/{claim}/edit` | finance.progress-claims.edit | ProgressClaimController@edit | yes | finance.progress_claims.edit |
| GET | `/finance/progress-claims/{claim}/print` | finance.progress-claims.print | ProgressClaimController@print | yes | finance.progress_claims.view |
| POST | `/finance/progress-claims/{claim}/release-retention` | finance.progress-claims.release-retention | ProgressClaimController@releaseRetention | yes | finance.progress_claims.approve |
| POST | `/finance/progress-claims/{claim}/return` | finance.progress-claims.return | ProgressClaimController@returnToDraft | yes | finance.progress_claims.approve |
| POST | `/finance/progress-claims/{claim}/submit` | finance.progress-claims.submit | ProgressClaimController@submit | yes | finance.progress_claims.edit |
| GET | `/finance/proposals` | finance.proposals.index | LegacyFinanceQuoteRedirectController@proposalsIndex | yes | finance.dashboard.view |
| GET | `/finance/proposals/create` | finance.proposals.create | LegacyFinanceQuoteRedirectController@proposalsCreate | yes | finance.dashboard.view |
| GET | `/finance/proposals/{proposal}` | finance.proposals.show | LegacyFinanceQuoteRedirectController@proposalsShow | yes | finance.dashboard.view |
| DELETE | `/finance/proposals/{proposal}` | finance.proposals.destroy | LegacyFinanceQuoteRedirectController@proposalsDestroy | yes | finance.dashboard.view |
| GET | `/finance/proposals/{proposal}/edit` | finance.proposals.edit | LegacyFinanceQuoteRedirectController@proposalsEdit | yes | finance.dashboard.view |
| GET | `/finance/reconciliations` | finance.reconciliations.index | ReconciliationController@index | yes | finance.dashboard.view, finance.reconciliations.view |
| POST | `/finance/reconciliations` | finance.reconciliations.store | ReconciliationController@store | yes | finance.dashboard.view, finance.reconciliations.view |
| GET | `/finance/reconciliations/bank/{bankAccount}/statement` | finance.reconciliations.bank-statement | ReconciliationController@getBankStatement | yes | finance.dashboard.view, finance.reconciliations.view |
| GET | `/finance/reconciliations/create` | finance.reconciliations.create | ReconciliationController@create | yes | finance.dashboard.view, finance.reconciliations.view |
| GET | `/finance/reconciliations/{reconciliation}` | finance.reconciliations.show | ReconciliationController@show | yes | finance.dashboard.view, finance.reconciliations.view |
| PUT, PATCH | `/finance/reconciliations/{reconciliation}` | finance.reconciliations.update | ReconciliationController@update | yes | finance.dashboard.view, finance.reconciliations.view |
| DELETE | `/finance/reconciliations/{reconciliation}` | finance.reconciliations.destroy | ReconciliationController@destroy | yes | finance.dashboard.view, finance.reconciliations.view |
| POST | `/finance/reconciliations/{reconciliation}/auto-match` | finance.reconciliations.auto-match | BankStatementLineController@autoMatch | yes | finance.dashboard.view, finance.reconciliations.create |
| GET | `/finance/reconciliations/{reconciliation}/edit` | finance.reconciliations.edit | ReconciliationController@edit | yes | finance.dashboard.view, finance.reconciliations.view |
| POST | `/finance/reconciliations/{reconciliation}/lines` | finance.reconciliations.lines.store | BankStatementLineController@store | yes | finance.dashboard.view, finance.reconciliations.create |
| POST | `/finance/reconciliations/{reconciliation}/lines/import` | finance.reconciliations.lines.import | BankStatementLineController@import | yes | finance.dashboard.view, finance.reconciliations.create |
| DELETE | `/finance/reconciliations/{reconciliation}/lines/{line}` | finance.reconciliations.lines.destroy | BankStatementLineController@destroy | yes | finance.dashboard.view, finance.reconciliations.create |
| POST | `/finance/reconciliations/{reconciliation}/lines/{line}/match` | finance.reconciliations.lines.match | BankStatementLineController@match | yes | finance.dashboard.view, finance.reconciliations.create |
| POST | `/finance/reconciliations/{reconciliation}/lines/{line}/unmatch` | finance.reconciliations.lines.unmatch | BankStatementLineController@unmatch | yes | finance.dashboard.view, finance.reconciliations.create |
| POST | `/finance/reconciliations/{reconciliation}/reconcile` | finance.reconciliations.reconcile | ReconciliationController@reconcile | yes | finance.dashboard.view, finance.reconciliations.create |
| GET | `/finance/reports` | finance.reports.index | DashboardController@reports | yes | finance.dashboard.view, finance.reports.view |
| GET | `/finance/reports/accounts-payable` | finance.reports.accounts-payable | ReportController@accountsPayable | yes | finance.dashboard.view, finance.reports.view |
| GET | `/finance/reports/accounts-receivable` | finance.reports.accounts-receivable | ReportController@accountsReceivable | yes | finance.dashboard.view, finance.reports.view |
| GET | `/finance/reports/analyses` | finance.reports.analyses | AccountAnalysisController@report | yes | finance.dashboard.view, finance.reports.view |
| GET | `/finance/reports/analyses/export` | finance.reports.analyses.export | AccountAnalysisController@exportReport | yes | finance.dashboard.view, finance.reports.view |
| GET | `/finance/reports/balance-sheet` | finance.reports.balance-sheet | ReportController@balanceSheet | yes | finance.dashboard.view, finance.reports.view |
| GET | `/finance/reports/branches` | finance.reports.branches | ReportController@branches | yes | finance.dashboard.view, finance.reports.view |
| GET | `/finance/reports/branches/export` | finance.reports.branches.export | ReportController@exportBranches | yes | finance.dashboard.view, finance.reports.view |
| GET | `/finance/reports/cash-flow` | finance.reports.cash-flow | ReportController@cashFlow | yes | finance.dashboard.view, finance.reports.view |
| GET | `/finance/reports/client-statement` | finance.reports.client-statement | ReportController@clientStatement | yes | finance.dashboard.view, finance.reports.view |
| GET | `/finance/reports/cost-centers` | finance.reports.cost-centers | CostCenterController@report | yes | finance.dashboard.view, finance.reports.view |
| GET | `/finance/reports/custom` | finance.reports.custom | ReportController@customReport | yes | finance.dashboard.view, finance.reports.view |
| GET | `/finance/reports/expense-report` | finance.reports.expense-report | ReportController@expenseReport | yes | finance.dashboard.view, finance.reports.view |
| GET | `/finance/reports/export-download/{reportType}` | finance.reports.export.download | ReportController@exportDownload | yes | finance.dashboard.view, finance.reports.view |
| POST | `/finance/reports/export-queue/{reportType}` | finance.reports.export.queue | ReportController@exportQueue | yes | finance.dashboard.view, finance.reports.view |
| GET | `/finance/reports/export/{reportType}` | finance.reports.export | ReportController@export | yes | finance.dashboard.view, finance.reports.view |
| GET | `/finance/reports/general-ledger` | finance.reports.general-ledger | ReportController@generalLedger | yes | finance.dashboard.view, finance.reports.view |
| GET | `/finance/reports/income-statement` | finance.reports.income-statement | ReportController@incomeStatement | yes | finance.dashboard.view, finance.reports.view |
| GET | `/finance/reports/project-profitability` | finance.reports.project-profitability | ReportController@projectProfitability | yes | finance.dashboard.view, finance.reports.view |
| GET | `/finance/reports/revenue` | finance.reports.revenue | RevenueReportController@index | yes | finance.dashboard.view, finance.reports.view |
| GET | `/finance/reports/trial-balance` | finance.reports.trial-balance | ReportController@trialBalance | yes | finance.dashboard.view, finance.reports.view |
| POST | `/finance/stage-amounts/{assignment}/{field}/confirm` | finance.stage-amounts.confirm | WorkflowQueueController@confirmStageAmount | yes | finance.price_quotes.view |
| GET | `/finance/subcontractor-claims` | finance.subcontractor-claims.index | ProgressClaimController@index | yes | finance.progress_claims.view |
| POST | `/finance/subcontractor-claims` | finance.subcontractor-claims.store | ProgressClaimController@store | yes | finance.progress_claims.create |
| GET | `/finance/subcontractor-claims/create` | finance.subcontractor-claims.create | ProgressClaimController@create | yes | finance.progress_claims.create |
| GET | `/finance/subcontractor-claims/export` | finance.subcontractor-claims.export | ProgressClaimController@export | yes | finance.progress_claims.view |
| GET | `/finance/supplier-invoices` | finance.supplier-invoices.index | SupplierAccountController@invoices | yes | finance.suppliers.view |
| POST | `/finance/supplier-invoices` | finance.supplier-invoices.store | SupplierAccountController@storeInvoice | yes | finance.supplier_invoices.create |
| PUT | `/finance/supplier-invoices/{invoice}` | finance.supplier-invoices.update | SupplierAccountController@updateInvoice | yes | finance.supplier_invoices.create |
| DELETE | `/finance/supplier-invoices/{invoice}` | finance.supplier-invoices.destroy | SupplierAccountController@destroyInvoice | yes | finance.supplier_invoices.delete |
| GET | `/finance/supplier-payments` | finance.supplier-payments.index | SupplierPaymentController@index | yes | finance.supplier_payments.view |
| GET | `/finance/supplier-payments/create` | finance.supplier-payments.create | SupplierPaymentController@create | yes | finance.supplier_payments.create |
| POST | `/finance/supplier-payments/{supplier}` | finance.supplier-payments.store | SupplierPaymentController@store | yes | finance.supplier_payments.create |
| DELETE | `/finance/supplier-payments/{supplier}/{payment}` | finance.supplier-payments.destroy | SupplierPaymentController@destroy | yes | finance.supplier_payments.delete |
| GET | `/finance/suppliers` | finance.suppliers.index | SupplierAccountController@index | yes | finance.suppliers.view |
| POST | `/finance/suppliers` | finance.suppliers.store | SupplierAccountController@store | yes | finance.suppliers.create |
| GET | `/finance/suppliers/export` | finance.suppliers.export | SupplierAccountController@export | yes | finance.suppliers.view |
| GET | `/finance/suppliers/{supplier}` | finance.suppliers.show | SupplierAccountController@show | yes | finance.suppliers.view |
| PUT | `/finance/suppliers/{supplier}` | finance.suppliers.update | SupplierAccountController@update | yes | finance.suppliers.edit |
| GET | `/finance/suppliers/{supplier}/export` | finance.suppliers.statement.export | SupplierAccountController@exportStatement | yes | finance.suppliers.view |
| PATCH | `/finance/supply-orders/{order}/order` | finance.supply-orders.order | WorkflowQueueController@order | yes | finance.price_quotes.view |
| PATCH | `/finance/supply-orders/{order}/receive` | finance.supply-orders.receive | WorkflowQueueController@receive | yes | finance.price_quotes.view |
| GET | `/finance/treasury` | finance.treasury.index | TreasuryController@index | yes | finance.treasury.view |
| GET | `/finance/treasury/export` | finance.treasury.export | TreasuryController@export | yes | finance.treasury.view |
| POST | `/finance/treasury/transfers` | finance.treasury.transfers.store | TreasuryController@transfer | yes | finance.treasury.create |
| DELETE | `/finance/treasury/transfers/{transfer}` | finance.treasury.transfers.destroy | TreasuryController@destroyTransfer | yes | finance.treasury.delete |
| POST | `/finance/visit-fees/{assignment}/confirm` | finance.visit-fees.confirm | WorkflowQueueController@confirmVisitFee | yes | finance.price_quotes.view |
| GET | `/finance/vouchers` | finance.vouchers.index | VoucherController@index | yes | finance.vouchers.view |
| PUT | `/finance/vouchers/{voucher}` | finance.vouchers.update | VoucherController@update | yes | finance.vouchers.edit |
| POST | `/finance/vouchers/{voucher}/attachments` | finance.vouchers.attachments.store | VoucherController@storeAttachment | yes | finance.vouchers.edit |
| GET | `/finance/vouchers/{voucher}/attachments/{attachment}` | finance.vouchers.attachments.download | VoucherController@downloadAttachment | yes | finance.vouchers.view |
| DELETE | `/finance/vouchers/{voucher}/attachments/{attachment}` | finance.vouchers.attachments.destroy | VoucherController@destroyAttachment | yes | finance.vouchers.edit |
| GET | `/finance/vouchers/{voucher}/print` | finance.vouchers.print | VoucherController@print | yes | finance.vouchers.view |
| GET | `/finance/workflow-queue` | finance.workflow-queue | WorkflowQueueController@index | yes | finance.price_quotes.view |

## hr (256)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/hr` | hr.index | HRController@index | yes | hr.dashboard.view |
| GET | `/hr/appreciations` | hr.appreciations.index | AppreciationController@index | yes | hr.appreciations.view |
| POST | `/hr/appreciations` | hr.appreciations.store | AppreciationController@store | yes | hr.appreciations.view |
| GET | `/hr/appreciations-board` | hr.appreciations.board | AppreciationController@board | yes | hr.appreciations.view |
| POST | `/hr/appreciations/calculate-performance` | hr.appreciations.calculate-performance | AppreciationController@calculatePerformanceMetrics | yes | hr.performance.manage |
| GET | `/hr/appreciations/create` | hr.appreciations.create | AppreciationController@create | yes | hr.appreciations.view |
| GET | `/hr/appreciations/employee-context` | hr.appreciations.employee-context | AppreciationController@employeeContext | yes | hr.appreciations.create |
| GET | `/hr/appreciations/performance` | hr.appreciations.performance | AppreciationController@performance | yes | hr.performance.view |
| GET | `/hr/appreciations/statistics` | hr.appreciations.statistics | AppreciationController@statistics | yes | hr.appreciations.view |
| GET | `/hr/appreciations/top-performers` | hr.appreciations.top-performers | AppreciationController@topPerformers | yes | hr.appreciations.view |
| GET | `/hr/appreciations/{appreciation}` | hr.appreciations.show | AppreciationController@show | yes | hr.appreciations.view |
| PUT, PATCH | `/hr/appreciations/{appreciation}` | hr.appreciations.update | AppreciationController@update | yes | hr.appreciations.view |
| DELETE | `/hr/appreciations/{appreciation}` | hr.appreciations.destroy | AppreciationController@destroy | yes | hr.appreciations.view |
| GET | `/hr/appreciations/{appreciation}/download-certificate` | hr.appreciations.download-certificate | AppreciationController@downloadCertificate | yes | hr.appreciations.view |
| GET | `/hr/appreciations/{appreciation}/edit` | hr.appreciations.edit | AppreciationController@edit | yes | hr.appreciations.view |
| GET | `/hr/attendance` | hr.attendance.index | AttendanceController@index | yes | hr.attendance.view |
| POST | `/hr/attendance` | hr.attendance.store | AttendanceController@store | yes | hr.attendance.view |
| POST | `/hr/attendance/bulk-complete` | hr.attendance.bulk-complete | AttendanceController@bulkCompleteAttendance | yes | hr.attendance.edit |
| GET | `/hr/attendance/calendar` | hr.attendance.calendar | AttendanceController@calendar | yes | hr.attendance.view |
| POST | `/hr/attendance/check-in` | hr.attendance.check-in | AttendanceController@checkIn | yes |  |
| POST | `/hr/attendance/check-out` | hr.attendance.check-out | AttendanceController@checkOut | yes |  |
| POST | `/hr/attendance/correction-request` | hr.attendance.correction-request | AttendanceController@submitCorrectionRequest | yes |  |
| GET | `/hr/attendance/correction-requests` | hr.attendance.correction-requests | AttendanceController@correctionRequests | yes | hr.attendance.edit |
| POST | `/hr/attendance/correction-requests/bulk-approve` | hr.attendance.correction-requests.bulk-approve | AttendanceController@bulkApproveCorrectionRequests | yes | hr.attendance.edit |
| GET | `/hr/attendance/correction-requests/create` | hr.attendance.correction-requests.create | AttendanceController@createCorrectionRequest | yes |  |
| POST | `/hr/attendance/correction-requests/{attendanceRequest}/approve` | hr.attendance.correction-requests.approve | AttendanceController@approveCorrectionRequest | yes | hr.attendance.edit |
| POST | `/hr/attendance/correction-requests/{attendanceRequest}/reject` | hr.attendance.correction-requests.reject | AttendanceController@rejectCorrectionRequest | yes | hr.attendance.edit |
| GET | `/hr/attendance/create` | hr.attendance.create | AttendanceController@create | yes | hr.attendance.view |
| GET, POST, HEAD | `/hr/attendance/export` | hr.attendance.export | AttendanceController@export | yes | hr.attendance.view |
| GET | `/hr/attendance/incomplete` | hr.attendance.incomplete | AttendanceController@incomplete | yes | hr.attendance.view |
| GET | `/hr/attendance/live-map` | hr.attendance.live-map | AttendanceController@liveMap | yes | hr.attendance.view |
| GET | `/hr/attendance/live-map-data` | hr.attendance.live-map-data | AttendanceController@liveMapData | yes | hr.attendance.view |
| GET | `/hr/attendance/statistics` | hr.attendance.statistics | AttendanceController@statistics | yes | hr.attendance.view |
| GET | `/hr/attendance/today/status` | hr.attendance.today-status | AttendanceController@todayStatus | yes | hr.attendance.view |
| GET | `/hr/attendance/today/summary` | hr.attendance.today-summary | AttendanceController@todaySummary | yes | hr.attendance.view |
| GET | `/hr/attendance/{attendance}` | hr.attendance.show | AttendanceController@show | yes | hr.attendance.view |
| PUT, PATCH | `/hr/attendance/{attendance}` | hr.attendance.update | AttendanceController@update | yes | hr.attendance.view |
| DELETE | `/hr/attendance/{attendance}` | hr.attendance.destroy | AttendanceController@destroy | yes | hr.attendance.view |
| GET | `/hr/attendance/{attendance}/edit` | hr.attendance.edit | AttendanceController@edit | yes | hr.attendance.view |
| GET | `/hr/award-types` | hr.award-types.index | AwardTypeController@index | yes | hr.appreciations.view |
| POST | `/hr/award-types` | hr.award-types.store | AwardTypeController@store | yes | hr.appreciations.create |
| PUT | `/hr/award-types/{award_type}` | hr.award-types.update | AwardTypeController@update | yes | hr.appreciations.edit |
| DELETE | `/hr/award-types/{award_type}` | hr.award-types.destroy | AwardTypeController@destroy | yes | hr.appreciations.edit |
| GET | `/hr/dashboard-data` | hr.dashboard-data | HRController@getDashboardData | yes | hr.dashboard.view |
| GET | `/hr/departments` | hr.departments.index | DepartmentController@index | yes | hr.departments.view |
| POST | `/hr/departments` | hr.departments.store | DepartmentController@store | yes | hr.departments.view |
| GET | `/hr/departments/create` | hr.departments.create | DepartmentController@create | yes | hr.departments.view |
| GET | `/hr/departments/export` | hr.departments.export | DepartmentController@export | yes | hr.departments.view |
| GET | `/hr/departments/{department}` | hr.departments.show | DepartmentController@show | yes | hr.departments.view |
| PUT, PATCH | `/hr/departments/{department}` | hr.departments.update | DepartmentController@update | yes | hr.departments.view |
| DELETE | `/hr/departments/{department}` | hr.departments.destroy | DepartmentController@destroy | yes | hr.departments.view |
| GET | `/hr/departments/{department}/edit` | hr.departments.edit | DepartmentController@edit | yes | hr.departments.view |
| GET | `/hr/designations` | hr.designations.index | DesignationController@index | yes | hr.designations.view |
| POST | `/hr/designations` | hr.designations.store | DesignationController@store | yes | hr.designations.view |
| GET | `/hr/designations/create` | hr.designations.create | DesignationController@create | yes | hr.designations.view |
| GET | `/hr/designations/export` | hr.designations.export | DesignationController@export | yes | hr.designations.export |
| GET | `/hr/designations/{designation}` | hr.designations.show | DesignationController@show | yes | hr.designations.view |
| PUT, PATCH | `/hr/designations/{designation}` | hr.designations.update | DesignationController@update | yes | hr.designations.view |
| DELETE | `/hr/designations/{designation}` | hr.designations.destroy | DesignationController@destroy | yes | hr.designations.view |
| GET | `/hr/designations/{designation}/edit` | hr.designations.edit | DesignationController@edit | yes | hr.designations.view |
| GET | `/hr/employees` | hr.employees.index | EmployeeController@index | yes | hr.employees.view |
| POST | `/hr/employees` | hr.employees.store | EmployeeController@store | yes | hr.employees.view |
| GET | `/hr/employees/create` | hr.employees.create | EmployeeController@create | yes | hr.employees.view |
| GET | `/hr/employees/export` | hr.employees.export | EmployeeController@export | yes | hr.employees.export |
| POST | `/hr/employees/import` | hr.employees.import | EmployeeController@import | yes | hr.employees.create |
| GET | `/hr/employees/import/template` | hr.employees.import.template | EmployeeController@downloadTemplate | yes | hr.employees.view |
| GET | `/hr/employees/{employee}` | hr.employees.show | EmployeeController@show | yes | hr.employees.view |
| PUT, PATCH | `/hr/employees/{employee}` | hr.employees.update | EmployeeController@update | yes | hr.employees.view |
| DELETE | `/hr/employees/{employee}` | hr.employees.destroy | EmployeeController@destroy | yes | hr.employees.view, hr.employees.delete |
| POST | `/hr/employees/{employee}/documents` | hr.employees.documents.store | EmployeeDocumentController@store | yes | hr.employees.edit |
| DELETE | `/hr/employees/{employee}/documents/{document}` | hr.employees.documents.destroy | EmployeeDocumentController@destroy | yes | hr.employees.edit |
| GET | `/hr/employees/{employee}/documents/{document}/download` | hr.employees.documents.download | EmployeeDocumentController@download | yes | hr.employees.view |
| GET | `/hr/employees/{employee}/documents/{document}/view` | hr.employees.documents.view | EmployeeDocumentController@view | yes | hr.employees.view |
| GET | `/hr/employees/{employee}/edit` | hr.employees.edit | EmployeeController@edit | yes | hr.employees.view |
| POST | `/hr/employees/{employee}/reactivate` | hr.employees.reactivate | EmployeeController@reactivate | yes | hr.employees.edit |
| GET | `/hr/employees/{employee}/statement` | hr.employees.statement | EmployeeStatementController@show | yes |  |
| POST | `/hr/employees/{employee}/terminate` | hr.employees.terminate | EmployeeController@terminate | yes | hr.employees.delete |
| POST | `/hr/export-report` | hr.export-report | HRController@exportReport | yes | hr.reports.view |
| POST | `/hr/files/cleanup` | hr.files.cleanup | FileController@cleanup | yes | hr.employees.delete |
| GET | `/hr/files/download/{filePath}` | hr.files.download | FileController@download | yes |  |
| GET | `/hr/files/info/{filePath}` | hr.files.info | FileController@info | yes |  |
| GET | `/hr/files/statistics` | hr.files.statistics | FileController@statistics | yes | hr.employees.view |
| POST | `/hr/files/upload` | hr.files.upload | FileController@upload | yes |  |
| DELETE | `/hr/files/{filePath}` | hr.files.delete | FileController@delete | yes | hr.employees.delete |
| GET | `/hr/health-check` | hr.health-check | HRController@healthCheck | yes | hr.dashboard.view |
| GET | `/hr/insurance` | hr.insurance.index | InsuranceController@index | yes | hr.employees.view |
| GET | `/hr/insurance-plans` | hr.insurance-plans.index | InsuranceController@plans | yes | settings.system.view |
| POST | `/hr/insurance-plans` | hr.insurance-plans.store | InsuranceController@storePlan | yes | settings.system.view, settings.system.edit |
| PUT | `/hr/insurance-plans/{plan}` | hr.insurance-plans.update | InsuranceController@updatePlan | yes | settings.system.view, settings.system.edit |
| DELETE | `/hr/insurance-plans/{plan}` | hr.insurance-plans.destroy | InsuranceController@destroyPlan | yes | settings.system.view, settings.system.edit |
| GET | `/hr/language/current` | hr.language.current | Closure | yes |  |
| POST | `/hr/language/set` | hr.language.set | Closure | yes |  |
| GET | `/hr/leave-types` | hr.leave-types.index | LeaveTypeController@index | yes | settings.system.view |
| POST | `/hr/leave-types` | hr.leave-types.store | LeaveTypeController@store | yes | settings.system.view, settings.system.edit |
| PUT | `/hr/leave-types/{leaveType}` | hr.leave-types.update | LeaveTypeController@update | yes | settings.system.view, settings.system.edit |
| GET | `/hr/leaves` | hr.leaves.index | LeaveController@index | yes | hr.leaves.view |
| POST | `/hr/leaves` | hr.leaves.store | LeaveController@store | yes | hr.leaves.view |
| GET | `/hr/leaves/balance` | hr.leaves.balance | LeaveController@getBalance | yes | hr.leaves.view |
| POST | `/hr/leaves/bulk-approve` | hr.leaves.bulk-approve | LeaveController@bulkApprove | yes | hr.leaves.view |
| GET | `/hr/leaves/calendar` | hr.leaves.calendar | LeaveController@calendar | yes | hr.leaves.view |
| POST | `/hr/leaves/carry-forward` | hr.leaves.carry-forward | LeaveController@carryForward | yes | hr.leaves.create |
| GET | `/hr/leaves/create` | hr.leaves.create | LeaveController@create | yes | hr.leaves.view |
| GET | `/hr/leaves/export` | hr.leaves.export | LeaveController@export | yes | hr.leaves.export |
| POST | `/hr/leaves/initialize-balances` | hr.leaves.initialize-balances | LeaveController@initializeBalances | yes | hr.leaves.create |
| GET | `/hr/leaves/statistics` | hr.leaves.statistics | LeaveController@statistics | yes | hr.leaves.view |
| GET | `/hr/leaves/{leave}` | hr.leaves.show | LeaveController@show | yes | hr.leaves.view |
| PUT, PATCH | `/hr/leaves/{leave}` | hr.leaves.update | LeaveController@update | yes | hr.leaves.view |
| DELETE | `/hr/leaves/{leave}` | hr.leaves.destroy | LeaveController@destroy | yes | hr.leaves.view |
| POST | `/hr/leaves/{leave}/approve` | hr.leaves.approve | LeaveController@approve | yes | hr.leaves.approve |
| POST | `/hr/leaves/{leave}/cancel` | hr.leaves.cancel | LeaveController@cancel | yes | hr.leaves.edit |
| GET | `/hr/leaves/{leave}/download-attachment` | hr.leaves.download-attachment | LeaveController@downloadAttachment | yes | hr.leaves.view |
| GET | `/hr/leaves/{leave}/edit` | hr.leaves.edit | LeaveController@edit | yes | hr.leaves.view |
| POST | `/hr/leaves/{leave}/manager-approve` | hr.leaves.manager-approve | LeaveController@managerApprove | yes | hr.leaves.view |
| POST | `/hr/leaves/{leave}/manager-reject` | hr.leaves.manager-reject | LeaveController@managerReject | yes | hr.leaves.view |
| POST | `/hr/leaves/{leave}/reject` | hr.leaves.reject | LeaveController@reject | yes | hr.leaves.approve |
| GET | `/hr/overtime` | hr.overtime.index | OvertimeController@index | yes | hr.overtime.view |
| POST | `/hr/overtime/bulk-approve` | hr.overtime.bulk-approve | OvertimeController@bulkApprove | yes | hr.overtime.view |
| POST | `/hr/overtime/generate` | hr.overtime.generate | OvertimeController@generate | yes | hr.overtime.view, hr.overtime.approve |
| POST | `/hr/overtime/{overtime}/approve` | hr.overtime.approve | OvertimeController@approve | yes | hr.overtime.view, hr.overtime.approve |
| POST | `/hr/overtime/{overtime}/manager-approve` | hr.overtime.manager-approve | OvertimeController@managerApprove | yes | hr.overtime.view |
| POST | `/hr/overtime/{overtime}/manager-reject` | hr.overtime.manager-reject | OvertimeController@managerReject | yes | hr.overtime.view |
| POST | `/hr/overtime/{overtime}/reject` | hr.overtime.reject | OvertimeController@reject | yes | hr.overtime.view, hr.overtime.approve |
| GET | `/hr/payroll-schema` | hr.payroll-schema.index | PayrollSchemaController@index | yes | hr.salaries.view_all |
| POST | `/hr/payroll-schema` | hr.payroll-schema.store | PayrollSchemaController@store | yes | hr.salaries.view_all |
| PUT | `/hr/payroll-schema/{payrollSchema}` | hr.payroll-schema.update | PayrollSchemaController@update | yes | hr.salaries.view_all |
| DELETE | `/hr/payroll-schema/{payrollSchema}` | hr.payroll-schema.destroy | PayrollSchemaController@destroy | yes | hr.salaries.view_all |
| POST | `/hr/payroll-schema/{payrollSchema}/set-default` | hr.payroll-schema.set-default | PayrollSchemaController@setDefault | yes | hr.salaries.view_all |
| GET | `/hr/penalties` | hr.penalties.index | PenaltyController@index | yes | hr.penalties.view |
| POST | `/hr/penalties` | hr.penalties.store | PenaltyController@store | yes | hr.penalties.view, hr.penalties.manage |
| POST | `/hr/penalties/types` | hr.penalties.types.store | PenaltyController@storeType | yes | hr.penalties.view, hr.penalties.manage |
| PUT | `/hr/penalties/types/{type}` | hr.penalties.types.update | PenaltyController@updateType | yes | hr.penalties.view, hr.penalties.manage |
| DELETE | `/hr/penalties/types/{type}` | hr.penalties.types.destroy | PenaltyController@destroyType | yes | hr.penalties.view, hr.penalties.manage |
| DELETE | `/hr/penalties/{penalty}` | hr.penalties.destroy | PenaltyController@destroy | yes | hr.penalties.view, hr.penalties.manage |
| GET | `/hr/permission-request-types` | hr.permission-request-types | PermissionRequestController@types | yes | hr.permission_requests.view |
| GET | `/hr/permission-requests` | hr.permission-requests.index | PermissionRequestController@index | yes | hr.permission_requests.view |
| POST | `/hr/permission-requests` | hr.permission-requests.store | PermissionRequestController@store | yes | hr.permission_requests.view |
| POST | `/hr/permission-requests/bulk-approve` | hr.permission-requests.bulk-approve | PermissionRequestController@bulkApprove | yes | hr.permission_requests.approve |
| GET | `/hr/permission-requests/create` | hr.permission-requests.create | PermissionRequestController@create | yes | hr.permission_requests.view |
| GET | `/hr/permission-requests/pending` | hr.permission-requests.pending | PermissionRequestController@pending | yes | hr.permission_requests.approve |
| GET | `/hr/permission-requests/statistics` | hr.permission-requests.statistics | PermissionRequestController@statistics | yes | hr.permission_requests.view |
| POST | `/hr/permission-requests/{permissionRequest}/approve` | hr.permission-requests.approve | PermissionRequestController@approve | yes | hr.permission_requests.approve |
| POST | `/hr/permission-requests/{permissionRequest}/cancel` | hr.permission-requests.cancel | PermissionRequestController@cancel | yes | hr.permission_requests.view |
| GET | `/hr/permission-requests/{permissionRequest}/download-attachment` | hr.permission-requests.download-attachment | PermissionRequestController@downloadAttachment | yes | hr.permission_requests.view |
| POST | `/hr/permission-requests/{permissionRequest}/reject` | hr.permission-requests.reject | PermissionRequestController@reject | yes | hr.permission_requests.approve |
| GET | `/hr/permission-requests/{permission_request}` | hr.permission-requests.show | PermissionRequestController@show | yes | hr.permission_requests.view |
| PUT, PATCH | `/hr/permission-requests/{permission_request}` | hr.permission-requests.update | PermissionRequestController@update | yes | hr.permission_requests.view |
| DELETE | `/hr/permission-requests/{permission_request}` | hr.permission-requests.destroy | PermissionRequestController@destroy | yes | hr.permission_requests.view |
| GET | `/hr/permission-requests/{permission_request}/edit` | hr.permission-requests.edit | PermissionRequestController@edit | yes | hr.permission_requests.view |
| GET | `/hr/recent-activities` | hr.recent-activities | HRController@getRecentActivities | yes | hr.dashboard.view |
| GET | `/hr/recruitment/applicants` | hr.recruitment.applicants.index | JobApplicantController@index | yes | hr.recruitment.view |
| POST | `/hr/recruitment/applicants` | hr.recruitment.applicants.store | JobApplicantController@store | yes | hr.recruitment.view, hr.recruitment.manage |
| POST | `/hr/recruitment/applicants/parse-cv` | hr.recruitment.applicants.parse-cv | JobApplicantController@parseCv | yes | hr.recruitment.view, hr.recruitment.manage |
| GET | `/hr/recruitment/applicants/{applicant}` | hr.recruitment.applicants.show | JobApplicantController@show | yes | hr.recruitment.view |
| GET | `/hr/recruitment/applicants/{applicant}/cv` | hr.recruitment.applicants.cv | JobApplicantController@downloadCv | yes | hr.recruitment.view |
| PUT | `/hr/recruitment/applicants/{applicant}/status` | hr.recruitment.applicants.status | JobApplicantController@updateStatus | yes | hr.recruitment.view, hr.recruitment.manage |
| GET | `/hr/recruitment/openings` | hr.recruitment.openings.index | JobOpeningController@index | yes | hr.recruitment.view |
| POST | `/hr/recruitment/openings` | hr.recruitment.openings.store | JobOpeningController@store | yes | hr.recruitment.view, hr.recruitment.manage |
| PUT | `/hr/recruitment/openings/{opening}` | hr.recruitment.openings.update | JobOpeningController@update | yes | hr.recruitment.view, hr.recruitment.manage |
| GET | `/hr/reports` | hr.reports.index | HrReportController@index | yes | hr.reports.view |
| GET | `/hr/reports/export` | hr.reports.export | HrReportController@export | yes | hr.reports.view |
| GET | `/hr/salaries` | hr.salaries.index | SalaryController@index | yes | hr.salaries.view |
| POST | `/hr/salaries` | hr.salaries.store | SalaryController@store | yes | hr.salaries.view |
| POST | `/hr/salaries/bulk-approve` | hr.salaries.bulk-approve | SalaryController@bulkApprove | yes | hr.salaries.approve |
| POST | `/hr/salaries/bulk-calculate` | hr.salaries.bulk-calculate | SalaryController@bulkCalculate | yes | hr.salaries.create |
| POST | `/hr/salaries/bulk-mark-as-paid` | hr.salaries.bulk-mark-as-paid | SalaryController@bulkMarkAsPaid | yes | hr.salaries.approve |
| POST | `/hr/salaries/calculate` | hr.salaries.calculate | SalaryController@calculate | yes | hr.salaries.create |
| POST | `/hr/salaries/calculate-preview` | hr.salaries.calculate-preview | SalaryController@calculatePreview | yes | hr.salaries.create |
| GET | `/hr/salaries/create` | hr.salaries.create | SalaryController@create | yes | hr.salaries.view |
| GET | `/hr/salaries/department/{department}/summary` | hr.salaries.department-summary | SalaryController@departmentSummary | yes | hr.salaries.view_all |
| GET | `/hr/salaries/export` | hr.salaries.export | SalaryController@export | yes | hr.salaries.export |
| POST | `/hr/salaries/generate` | hr.salaries.generate | SalaryController@generateMissing | yes | hr.salaries.create |
| GET | `/hr/salaries/inventory` | hr.salaries.inventory | SalaryController@inventory | yes | hr.salaries.view |
| GET | `/hr/salaries/inventory/export` | hr.salaries.inventory.export | SalaryController@exportInventory | yes | hr.salaries.export |
| GET | `/hr/salaries/user/{user}/history` | hr.salaries.user-history | SalaryController@userHistory | yes | hr.salaries.view |
| GET | `/hr/salaries/{salary}` | hr.salaries.show | SalaryController@show | yes | hr.salaries.view |
| PUT, PATCH | `/hr/salaries/{salary}` | hr.salaries.update | SalaryController@update | yes | hr.salaries.view |
| DELETE | `/hr/salaries/{salary}` | hr.salaries.destroy | SalaryController@destroy | yes | hr.salaries.view |
| POST | `/hr/salaries/{salary}/approve` | hr.salaries.approve | SalaryController@approve | yes | hr.salaries.approve |
| POST | `/hr/salaries/{salary}/cancel` | hr.salaries.cancel | SalaryController@cancel | yes | hr.salaries.delete |
| GET | `/hr/salaries/{salary}/edit` | hr.salaries.edit | SalaryController@edit | yes | hr.salaries.view |
| POST | `/hr/salaries/{salary}/mark-as-paid` | hr.salaries.mark-as-paid | SalaryController@markAsPaid | yes | hr.salaries.approve |
| GET | `/hr/salary-adjustments` | hr.salary-adjustments.index | SalaryAdjustmentController@index | yes | hr.salary_adjustment.view |
| POST | `/hr/salary-adjustments` | hr.salary-adjustments.store | SalaryAdjustmentController@store | yes | hr.salary_adjustment.view, hr.salary_adjustment.create |
| POST | `/hr/salary-adjustments/bulk-approve` | hr.salary-adjustments.bulk-approve | SalaryAdjustmentController@bulkApprove | yes | hr.salary_adjustment.view |
| POST | `/hr/salary-adjustments/{adjustment}/approve` | hr.salary-adjustments.approve | SalaryAdjustmentController@approve | yes | hr.salary_adjustment.view, hr.salary_adjustment.approve |
| POST | `/hr/salary-adjustments/{adjustment}/manager-approve` | hr.salary-adjustments.manager-approve | SalaryAdjustmentController@managerApprove | yes | hr.salary_adjustment.view |
| POST | `/hr/salary-adjustments/{adjustment}/manager-reject` | hr.salary-adjustments.manager-reject | SalaryAdjustmentController@managerReject | yes | hr.salary_adjustment.view |
| POST | `/hr/salary-adjustments/{adjustment}/postpone` | hr.salary-adjustments.postpone | SalaryAdjustmentController@postpone | yes | hr.salary_adjustment.view, hr.salary_adjustment.approve |
| POST | `/hr/salary-adjustments/{adjustment}/reject` | hr.salary-adjustments.reject | SalaryAdjustmentController@reject | yes | hr.salary_adjustment.view, hr.salary_adjustment.approve |
| GET | `/hr/salary-advance-requests` | hr.salary-advance-requests.index | SalaryAdvanceRequestController@index | yes | hr.salary_advance.view |
| POST | `/hr/salary-advance-requests` | hr.salary-advance-requests.store | SalaryAdvanceRequestController@store | yes | hr.salary_advance.view |
| POST | `/hr/salary-advance-requests/bulk-approve` | hr.salary-advance-requests.bulk-approve | SalaryAdvanceRequestController@bulkApprove | yes | hr.salary_advance.approve |
| GET | `/hr/salary-advance-requests/create` | hr.salary-advance-requests.create | SalaryAdvanceRequestController@create | yes | hr.salary_advance.view |
| GET | `/hr/salary-advance-requests/disbursed/tracking` | hr.salary-advance-requests.disbursed | SalaryAdvanceRequestController@disbursedRequests | yes | hr.salary_advance.approve |
| GET | `/hr/salary-advance-requests/pending/admin-review` | hr.salary-advance-requests.pending-admin | SalaryAdvanceRequestController@pendingAdminReview | yes | hr.salary_advance.approve |
| GET | `/hr/salary-advance-requests/pending/hr-review` | hr.salary-advance-requests.pending-hr | SalaryAdvanceRequestController@pendingHRReview | yes | hr.salary_advance.approve |
| POST | `/hr/salary-advance-requests/{salaryAdvanceRequest}/approve-admin` | hr.salary-advance-requests.approve-admin | SalaryAdvanceRequestController@approveByAdmin | yes | hr.salary_advance.approve |
| POST | `/hr/salary-advance-requests/{salaryAdvanceRequest}/approve-hr` | hr.salary-advance-requests.approve-hr | SalaryAdvanceRequestController@approveByHR | yes | hr.salary_advance.approve |
| POST | `/hr/salary-advance-requests/{salaryAdvanceRequest}/disburse` | hr.salary-advance-requests.disburse | SalaryAdvanceRequestController@markAsDisbursed | yes | hr.salary_advance.approve |
| POST | `/hr/salary-advance-requests/{salaryAdvanceRequest}/postpone` | hr.salary-advance-requests.postpone | SalaryAdvanceRequestController@postpone | yes | hr.salary_advance.approve |
| DELETE | `/hr/salary-advance-requests/{salaryAdvanceRequest}/postpone` | hr.salary-advance-requests.unpostpone | SalaryAdvanceRequestController@unpostpone | yes | hr.salary_advance.approve |
| POST | `/hr/salary-advance-requests/{salaryAdvanceRequest}/reject-admin` | hr.salary-advance-requests.reject-admin | SalaryAdvanceRequestController@rejectByAdmin | yes | hr.salary_advance.approve |
| POST | `/hr/salary-advance-requests/{salaryAdvanceRequest}/reject-hr` | hr.salary-advance-requests.reject-hr | SalaryAdvanceRequestController@rejectByHR | yes | hr.salary_advance.approve |
| POST | `/hr/salary-advance-requests/{salaryAdvanceRequest}/repayment` | hr.salary-advance-requests.repayment | SalaryAdvanceRequestController@processRepayment | yes | hr.salary_advance.approve |
| GET | `/hr/salary-advance-requests/{salary_advance_request}` | hr.salary-advance-requests.show | SalaryAdvanceRequestController@show | yes | hr.salary_advance.view |
| PUT, PATCH | `/hr/salary-advance-requests/{salary_advance_request}` | hr.salary-advance-requests.update | SalaryAdvanceRequestController@update | yes | hr.salary_advance.view |
| DELETE | `/hr/salary-advance-requests/{salary_advance_request}` | hr.salary-advance-requests.destroy | SalaryAdvanceRequestController@destroy | yes | hr.salary_advance.view |
| GET | `/hr/salary-advance-requests/{salary_advance_request}/edit` | hr.salary-advance-requests.edit | SalaryAdvanceRequestController@edit | yes | hr.salary_advance.view |
| GET | `/hr/settings` | hr.settings | HrSettingsController@index | yes |  |
| GET | `/hr/shifts` | hr.shifts.index | ShiftController@index | yes | hr.shifts.view |
| POST | `/hr/shifts` | hr.shifts.store | ShiftController@store | yes | hr.shifts.view |
| GET | `/hr/shifts/create` | hr.shifts.create | ShiftController@create | yes | hr.shifts.view |
| GET | `/hr/shifts/export` | hr.shifts.export | ShiftController@export | yes | hr.shifts.view |
| GET | `/hr/shifts/{shift}` | hr.shifts.show | ShiftController@show | yes | hr.shifts.view |
| PUT, PATCH | `/hr/shifts/{shift}` | hr.shifts.update | ShiftController@update | yes | hr.shifts.view |
| DELETE | `/hr/shifts/{shift}` | hr.shifts.destroy | ShiftController@destroy | yes | hr.shifts.view |
| POST | `/hr/shifts/{shift}/assign-employee` | hr.shifts.assign-employee | ShiftController@assignEmployee | yes | hr.shifts.edit |
| GET | `/hr/shifts/{shift}/assignments` | hr.shifts.assignments | ShiftController@getAssignments | yes | hr.shifts.view |
| PUT | `/hr/shifts/{shift}/assignments/{assignment}` | hr.shifts.update-assignment | ShiftController@updateAssignment | yes | hr.shifts.edit |
| GET | `/hr/shifts/{shift}/available-employees` | hr.shifts.available-employees | ShiftController@getAvailableEmployees | yes | hr.shifts.view |
| GET | `/hr/shifts/{shift}/edit` | hr.shifts.edit | ShiftController@edit | yes | hr.shifts.view |
| POST | `/hr/shifts/{shift}/remove-employee` | hr.shifts.remove-employee | ShiftController@removeEmployee | yes | hr.shifts.edit |
| GET | `/hr/shifts/{shift}/statistics` | hr.shifts.statistics | ShiftController@getStatistics | yes | hr.shifts.view |
| GET | `/hr/short-leave-requests` | hr.short-leave-requests.index | ShortLeaveRequestController@index | yes | hr.short_leave.view |
| POST | `/hr/short-leave-requests` | hr.short-leave-requests.store | ShortLeaveRequestController@store | yes | hr.short_leave.view |
| POST | `/hr/short-leave-requests/bulk-approve` | hr.short-leave-requests.bulk-approve | ShortLeaveRequestController@bulkApprove | yes | hr.short_leave.approve |
| GET | `/hr/short-leave-requests/create` | hr.short-leave-requests.create | ShortLeaveRequestController@create | yes | hr.short_leave.view |
| GET | `/hr/short-leave-requests/pending/admin-review` | hr.short-leave-requests.pending-admin | ShortLeaveRequestController@pendingAdminReview | yes | hr.short_leave.approve |
| GET | `/hr/short-leave-requests/pending/hr-review` | hr.short-leave-requests.pending-hr | ShortLeaveRequestController@pendingHRReview | yes | hr.short_leave.approve |
| POST | `/hr/short-leave-requests/{shortLeaveRequest}/approve-admin` | hr.short-leave-requests.approve-admin | ShortLeaveRequestController@approveByAdmin | yes | hr.short_leave.approve |
| POST | `/hr/short-leave-requests/{shortLeaveRequest}/approve-hr` | hr.short-leave-requests.approve-hr | ShortLeaveRequestController@approveByHR | yes | hr.short_leave.approve |
| POST | `/hr/short-leave-requests/{shortLeaveRequest}/reject-admin` | hr.short-leave-requests.reject-admin | ShortLeaveRequestController@rejectByAdmin | yes | hr.short_leave.approve |
| POST | `/hr/short-leave-requests/{shortLeaveRequest}/reject-hr` | hr.short-leave-requests.reject-hr | ShortLeaveRequestController@rejectByHR | yes | hr.short_leave.approve |
| GET | `/hr/short-leave-requests/{short_leave_request}` | hr.short-leave-requests.show | ShortLeaveRequestController@show | yes | hr.short_leave.view |
| PUT, PATCH | `/hr/short-leave-requests/{short_leave_request}` | hr.short-leave-requests.update | ShortLeaveRequestController@update | yes | hr.short_leave.view |
| DELETE | `/hr/short-leave-requests/{short_leave_request}` | hr.short-leave-requests.destroy | ShortLeaveRequestController@destroy | yes | hr.short_leave.view |
| GET | `/hr/short-leave-requests/{short_leave_request}/edit` | hr.short-leave-requests.edit | ShortLeaveRequestController@edit | yes | hr.short_leave.view |
| GET | `/hr/statistics` | hr.statistics | HRController@getStatistics | yes | hr.dashboard.view |
| GET | `/hr/top-performers` | hr.top-performers | HRController@getTopPerformers | yes | hr.dashboard.view |
| GET | `/hr/training` | hr.training.index | TrainingController@index | yes |  |
| POST | `/hr/training` | hr.training.store | TrainingController@store | yes | hr.training.manage |
| POST | `/hr/training/nominations/bulk-approve` | hr.training.bulk-approve | TrainingController@bulkApprove | yes | hr.training.manage |
| DELETE | `/hr/training/nominations/{nomination}` | hr.training.withdraw | TrainingController@withdraw | yes |  |
| POST | `/hr/training/nominations/{nomination}/approve` | hr.training.approve | TrainingController@approve | yes | hr.training.manage |
| POST | `/hr/training/nominations/{nomination}/reject` | hr.training.reject | TrainingController@reject | yes | hr.training.manage |
| GET | `/hr/training/{course}` | hr.training.show | TrainingController@show | yes |  |
| PUT | `/hr/training/{course}` | hr.training.update | TrainingController@update | yes | hr.training.manage |
| DELETE | `/hr/training/{course}` | hr.training.destroy | TrainingController@destroy | yes | hr.training.manage |
| POST | `/hr/training/{course}/nominations` | hr.training.nominate | TrainingController@nominate | yes |  |
| PUT | `/hr/user-access/{user}` | hr.user-access.update | UserAccessController@update | yes | settings.roles.edit |
| GET | `/hr/user-access/{user}/edit` | hr.user-access.edit | UserAccessController@edit | yes | settings.roles.edit |
| GET | `/hr/user/{userId}/data` | hr.user-data | HRController@getUserData | yes | hr.employees.view |
| GET | `/hr/work-sites` | hr.work-sites.index | WorkSiteController@index | yes | hr.employees.edit |
| POST | `/hr/work-sites` | hr.work-sites.store | WorkSiteController@store | yes | hr.employees.edit |
| PUT, PATCH | `/hr/work-sites/{work_site}` | hr.work-sites.update | WorkSiteController@update | yes | hr.employees.edit |
| DELETE | `/hr/work-sites/{work_site}` | hr.work-sites.destroy | WorkSiteController@destroy | yes | hr.employees.edit |

## api (83)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| POST | `/api/auth/login` |  | AuthController@login | no |  |
| POST | `/api/auth/logout` |  | AuthController@logout | yes |  |
| POST | `/api/auth/refresh` |  | AuthController@refresh | no |  |
| POST | `/api/auth/register` |  | AuthController@register | no |  |
| POST | `/api/auth/two-factor-challenge` |  | AuthController@twoFactorChallenge | no |  |
| GET | `/api/auth/user` |  | AuthController@user | yes |  |
| GET | `/api/crm/activity-timeline` |  | CrmDashboardController@activityTimeline | yes | finance.dashboard.view |
| GET | `/api/crm/dashboard` |  | CrmDashboardController@index | yes | finance.dashboard.view |
| GET | `/api/crm/recent-transactions` |  | CrmDashboardController@recentTransactions | yes | finance.dashboard.view |
| GET | `/api/crm/statistics` |  | CrmDashboardController@statistics | yes | finance.dashboard.view |
| GET | `/api/deployment/manifest` |  | DeploymentInfoController@manifest | no |  |
| GET | `/api/health` |  | HealthController@index | no |  |
| GET | `/api/health/api-health` |  | HealthController@apiHealth | no |  |
| GET | `/api/health/detailed` |  | HealthController@detailed | no |  |
| GET | `/api/health/metrics` |  | HealthController@metrics | no |  |
| GET | `/api/health/system-status` |  | HealthController@systemStatus | no |  |
| POST | `/api/internal/sync` | api.internal.sync | InternalSyncController | no |  |
| POST | `/api/tasks/{task}/attachments` | api.tasks.attachments.upload | TaskController@uploadAttachment | yes | work.tasks.edit |
| DELETE | `/api/tasks/{task}/attachments/{attachment}` | api.tasks.attachments.delete | TaskController@deleteAttachment | yes | work.tasks.edit |
| GET | `/api/tasks/{task}/attachments/{attachment}/download` | api.tasks.attachments.download | TaskController@downloadAttachment | yes | work.tasks.view |
| POST | `/api/tasks/{task}/attachments/{attachment}/toggle-completion` | api.tasks.attachments.toggle-completion | TaskController@toggleAttachmentCompletion | yes | work.tasks.edit |
| GET | `/api/tasks/{task}/attachments/{attachment}/view` | api.tasks.attachments.view | TaskController@viewAttachment | yes | work.tasks.view |
| POST | `/api/tasks/{task}/comments` | api.tasks.comments.store | TaskController@storeComment | yes | work.tasks.view |
| PUT | `/api/tasks/{task}/comments/{comment}` | api.tasks.comments.update | TaskController@updateComment | yes | work.tasks.view |
| DELETE | `/api/tasks/{task}/comments/{comment}` | api.tasks.comments.delete | TaskController@deleteComment | yes | work.tasks.view |
| GET | `/api/tasks/{task}/comments/{comment}/attachments/{commentAttachment}/download` | api.tasks.comments.attachments.download | TaskController@downloadCommentAttachment | yes | work.tasks.view |
| GET | `/api/tasks/{task}/comments/{comment}/attachments/{commentAttachment}/view` | api.tasks.comments.attachments.view | TaskController@viewCommentAttachment | yes | work.tasks.view |
| POST | `/api/tasks/{task}/dependencies` | api.tasks.dependencies.add | TaskController@addDependency | yes | work.tasks.edit |
| DELETE | `/api/tasks/{task}/dependencies/{dependency}` | api.tasks.dependencies.remove | TaskController@removeDependency | yes | work.tasks.edit |
| POST | `/api/tasks/{task}/subtasks` | api.tasks.subtasks.store | TaskController@storeSubtask | yes | work.tasks.create |
| PUT | `/api/tasks/{task}/subtasks/{subtask}` | api.tasks.subtasks.update | TaskController@updateSubtask | yes | work.tasks.edit |
| DELETE | `/api/tasks/{task}/subtasks/{subtask}` | api.tasks.subtasks.delete | TaskController@deleteSubtask | yes | work.tasks.delete |
| POST | `/api/tasks/{task}/subtasks/{subtask}/attachments` | api.tasks.subtasks.attachments.upload | TaskController@uploadSubtaskAttachment | yes | work.tasks.edit |
| DELETE | `/api/tasks/{task}/subtasks/{subtask}/attachments/{attachment}` | api.tasks.subtasks.attachments.delete | TaskController@deleteSubtaskAttachment | yes | work.tasks.edit |
| GET | `/api/tasks/{task}/subtasks/{subtask}/attachments/{attachment}/download` | api.tasks.subtasks.attachments.download | TaskController@downloadSubtaskAttachment | yes | work.tasks.view |
| GET | `/api/tasks/{task}/subtasks/{subtask}/attachments/{attachment}/view` | api.tasks.subtasks.attachments.view | TaskController@viewSubtaskAttachment | yes | work.tasks.view |
| POST | `/api/tasks/{task}/subtasks/{subtask}/toggle` | api.tasks.subtasks.toggle | TaskController@toggleSubtask | yes | work.tasks.edit |
| POST | `/api/tasks/{task}/tags` | api.tasks.tags.attach | TaskController@attachTag | yes | work.tasks.edit |
| DELETE | `/api/tasks/{task}/tags/{tag}` | api.tasks.tags.detach | TaskController@detachTag | yes | work.tasks.edit |
| POST | `/api/tasks/{task}/toggle-completion` | api.tasks.toggle-completion | TaskController@toggleTaskCompletion | yes | work.tasks.edit |
| POST | `/api/v1/auth/login` |  | AuthController@login | no |  |
| POST | `/api/v1/auth/logout` |  | AuthController@logout | yes |  |
| POST | `/api/v1/auth/refresh` |  | AuthController@refresh | no |  |
| POST | `/api/v1/auth/register` |  | AuthController@register | no |  |
| GET | `/api/v1/auth/sessions` |  | AuthSessionController@index | yes |  |
| DELETE | `/api/v1/auth/sessions/{userSession}` |  | AuthSessionController@destroy | yes |  |
| POST | `/api/v1/auth/two-factor-challenge` |  | AuthController@twoFactorChallenge | no |  |
| GET | `/api/v1/auth/user` |  | AuthController@user | yes |  |
| GET | `/api/v1/branches` | api.branches.index | BranchApiController@index | yes | branches |
| POST | `/api/v1/branches` | api.branches.store | BranchApiController@store | yes | branches |
| GET | `/api/v1/branches/{branch}` | api.branches.show | BranchApiController@show | yes | branches |
| PUT, PATCH | `/api/v1/branches/{branch}` | api.branches.update | BranchApiController@update | yes | branches |
| DELETE | `/api/v1/branches/{branch}` | api.branches.destroy | BranchApiController@destroy | yes | branches |
| GET | `/api/v1/clients` | api.clients.index | ClientApiController@index | yes | clients |
| POST | `/api/v1/clients` | api.clients.store | ClientApiController@store | yes | clients |
| GET | `/api/v1/clients/{client}` | api.clients.show | ClientApiController@show | yes | clients |
| PUT, PATCH | `/api/v1/clients/{client}` | api.clients.update | ClientApiController@update | yes | clients |
| DELETE | `/api/v1/clients/{client}` | api.clients.destroy | ClientApiController@destroy | yes | clients |
| GET | `/api/v1/contracts` | api.contracts.index | ContractApiController@index | yes | work.contracts |
| POST | `/api/v1/contracts` | api.contracts.store | ContractApiController@store | yes | work.contracts |
| GET | `/api/v1/contracts/{contract}` | api.contracts.show | ContractApiController@show | yes | work.contracts |
| PUT, PATCH | `/api/v1/contracts/{contract}` | api.contracts.update | ContractApiController@update | yes | work.contracts |
| DELETE | `/api/v1/contracts/{contract}` | api.contracts.destroy | ContractApiController@destroy | yes | work.contracts |
| GET | `/api/v1/crm/activity-timeline` |  | CrmDashboardController@activityTimeline | yes | finance.dashboard.view |
| GET | `/api/v1/crm/dashboard` |  | CrmDashboardController@index | yes | finance.dashboard.view |
| GET | `/api/v1/crm/recent-transactions` |  | CrmDashboardController@recentTransactions | yes | finance.dashboard.view |
| GET | `/api/v1/crm/statistics` |  | CrmDashboardController@statistics | yes | finance.dashboard.view |
| GET | `/api/v1/employees` | api.employees.index | EmployeeApiController@index | yes | hr.employees |
| POST | `/api/v1/employees` | api.employees.store | EmployeeApiController@store | yes | hr.employees |
| GET | `/api/v1/employees/{employee}` | api.employees.show | EmployeeApiController@show | yes | hr.employees |
| PUT, PATCH | `/api/v1/employees/{employee}` | api.employees.update | EmployeeApiController@update | yes | hr.employees |
| DELETE | `/api/v1/employees/{employee}` | api.employees.destroy | EmployeeApiController@destroy | yes | hr.employees |
| GET | `/api/v1/projects` | api.projects.index | ProjectApiController@index | yes | work.projects |
| POST | `/api/v1/projects` | api.projects.store | ProjectApiController@store | yes | work.projects |
| GET | `/api/v1/projects/{project}` | api.projects.show | ProjectApiController@show | yes | work.projects |
| PUT, PATCH | `/api/v1/projects/{project}` | api.projects.update | ProjectApiController@update | yes | work.projects |
| DELETE | `/api/v1/projects/{project}` | api.projects.destroy | ProjectApiController@destroy | yes | work.projects |
| GET | `/api/v1/projects/{project}/attachments/{attachment}/download-url` | api.projects.attachments.download-url | ProjectApiController@attachmentDownloadUrl | yes |  |
| GET | `/api/v1/tasks` | api.tasks.index | TaskApiController@index | yes | work.tasks |
| POST | `/api/v1/tasks` | api.tasks.store | TaskApiController@store | yes | work.tasks |
| GET | `/api/v1/tasks/{task}` | api.tasks.show | TaskApiController@show | yes | work.tasks |
| PUT, PATCH | `/api/v1/tasks/{task}` | api.tasks.update | TaskApiController@update | yes | work.tasks |
| DELETE | `/api/v1/tasks/{task}` | api.tasks.destroy | TaskApiController@destroy | yes | work.tasks |

## inventory (66)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/inventory` | inventory.index | InventoryDashboardController@index | yes | warehouses.main.view |
| GET | `/inventory/assets/create` | inventory.assets.create | Closure | yes |  |
| GET | `/inventory/assets/{asset}` | inventory.assets.show | Closure | yes |  |
| GET | `/inventory/assets/{asset}/edit` | inventory.assets.edit | Closure | yes |  |
| GET | `/inventory/counts` | inventory.counts.index | StockCountController@index | yes | warehouses.count.view |
| POST | `/inventory/counts` | inventory.counts.store | StockCountController@store | yes | warehouses.count.view, warehouses.count.create |
| GET | `/inventory/counts/{stockCount}` | inventory.counts.show | StockCountController@show | yes | warehouses.count.view |
| PUT | `/inventory/counts/{stockCount}` | inventory.counts.update | StockCountController@update | yes | warehouses.count.view, warehouses.count.create |
| POST | `/inventory/counts/{stockCount}/approve` | inventory.counts.approve | StockCountController@approve | yes | warehouses.count.view, warehouses.count.approve |
| GET | `/inventory/items` | inventory.items.index | InventoryController@index | yes | warehouses.main.view, warehouses.items.view |
| POST | `/inventory/items` | inventory.items.store | InventoryController@store | yes | warehouses.main.view, warehouses.items.create |
| GET | `/inventory/items/create` | inventory.items.create | InventoryController@create | yes | warehouses.main.view, warehouses.items.create |
| GET | `/inventory/items/export` | inventory.items.export | SheetController@itemsExport | yes | warehouses.main.view, warehouses.items.view |
| POST | `/inventory/items/import` | inventory.items.import | SheetController@itemsImport | yes | warehouses.main.view, warehouses.items.create |
| GET | `/inventory/items/template` | inventory.items.template | SheetController@itemsTemplate | yes | warehouses.main.view, warehouses.items.create |
| GET | `/inventory/items/{inventory}` | inventory.items.show | InventoryController@show | yes | warehouses.main.view, warehouses.items.view |
| PUT | `/inventory/items/{inventory}` | inventory.items.update | InventoryController@update | yes | warehouses.main.view, warehouses.items.edit |
| DELETE | `/inventory/items/{inventory}` | inventory.items.destroy | InventoryController@destroy | yes | warehouses.main.view, warehouses.items.delete |
| POST | `/inventory/items/{inventory}/adjust-stock` | inventory.items.adjust-stock | InventoryController@adjustStock | yes | warehouses.main.view, warehouses.movements.create |
| POST | `/inventory/items/{inventory}/distribute` | inventory.items.distribute | InventoryController@distribute | yes | warehouses.main.view, warehouses.transfers.create |
| GET | `/inventory/items/{inventory}/edit` | inventory.items.edit | InventoryController@edit | yes | warehouses.main.view, warehouses.items.edit |
| GET | `/inventory/reports` | inventory.reports.index | InventoryReportController@index | yes | warehouses.reports.view |
| GET | `/inventory/reports/export` | inventory.reports.export | InventoryReportController@export | yes | warehouses.reports.export |
| GET | `/inventory/returns` | inventory.returns | MaterialReturnController@index | yes | workflow.materials.manage,workflow.materials.view |
| POST | `/inventory/returns` | inventory.returns.store | MaterialReturnController@store | yes | workflow.materials.manage,workflow.materials.add |
| GET | `/inventory/returns/export` | inventory.returns.export | SheetController@returnsExport | yes | workflow.materials.manage,workflow.materials.view |
| POST | `/inventory/returns/import` | inventory.returns.import | SheetController@returnsImport | yes | workflow.materials.manage,workflow.materials.add |
| GET | `/inventory/returns/template` | inventory.returns.template | SheetController@returnsTemplate | yes | workflow.materials.manage,workflow.materials.add |
| PUT | `/inventory/returns/{materialReturn}` | inventory.returns.update | MaterialReturnController@update | yes | workflow.materials.manage,workflow.materials.add |
| GET | `/inventory/shortages` | inventory.shortages | TechnicalOfficeController@shortages | yes | workflow.materials.manage,workflow.materials.view |
| GET | `/inventory/supply` | inventory.supply.index | SupplyOrderController@index | yes | warehouses.supply_orders.view,warehouses.suppliers.view |
| PUT | `/inventory/supply/orders/{supplyOrder}` | inventory.supply.orders.update | SupplyOrderController@update | yes | warehouses.supply_orders.edit |
| DELETE | `/inventory/supply/orders/{supplyOrder}` | inventory.supply.orders.destroy | SupplyOrderController@destroy | yes | warehouses.supply_orders.delete |
| POST | `/inventory/supply/orders/{supplyOrder}/cancel` | inventory.supply.orders.cancel | SupplyOrderController@cancel | yes | warehouses.supply_orders.edit |
| POST | `/inventory/supply/suppliers` | inventory.supply.suppliers.store | SupplierController@store | yes | warehouses.suppliers.create |
| GET | `/inventory/supply/suppliers/export` | inventory.supply.suppliers.export | SheetController@suppliersExport | yes | warehouses.suppliers.view |
| POST | `/inventory/supply/suppliers/import` | inventory.supply.suppliers.import | SheetController@suppliersImport | yes | warehouses.suppliers.create |
| GET | `/inventory/supply/suppliers/template` | inventory.supply.suppliers.template | SheetController@suppliersTemplate | yes | warehouses.suppliers.create |
| PUT | `/inventory/supply/suppliers/{supplier}` | inventory.supply.suppliers.update | SupplierController@update | yes | warehouses.suppliers.edit |
| DELETE | `/inventory/supply/suppliers/{supplier}` | inventory.supply.suppliers.destroy | SupplierController@destroy | yes | warehouses.suppliers.delete |
| POST | `/inventory/supply/suppliers/{supplier}/payments` | inventory.supply.suppliers.payments.store | SupplierPaymentController@store | yes | warehouses.suppliers.edit |
| DELETE | `/inventory/supply/suppliers/{supplier}/payments/{payment}` | inventory.supply.suppliers.payments.destroy | SupplierPaymentController@destroy | yes | warehouses.suppliers.edit |
| GET | `/inventory/warehouses` | warehouses.index | WarehouseController@index | yes | warehouses.main.view |
| POST | `/inventory/warehouses` | warehouses.store | WarehouseController@store | yes | warehouses.main.view, warehouses.main.create |
| GET | `/inventory/warehouses/create` | warehouses.create | WarehouseController@create | yes | warehouses.main.view, warehouses.main.create |
| GET | `/inventory/warehouses/damage` | warehouses.damage.index | DamageRecordController@index | yes | warehouses.main.view, warehouses.damage.view |
| POST | `/inventory/warehouses/damage` | warehouses.damage.store | DamageRecordController@store | yes | warehouses.main.view, warehouses.damage.create |
| GET | `/inventory/warehouses/damage/create` | warehouses.damage.create | DamageRecordController@create | yes | warehouses.main.view, warehouses.damage.create |
| POST | `/inventory/warehouses/damage/{damage}/approve` | warehouses.damage.approve | DamageRecordController@approve | yes | warehouses.main.view, warehouses.damage.approve |
| GET | `/inventory/warehouses/export` | warehouses.export | SheetController@warehousesExport | yes | warehouses.main.view |
| POST | `/inventory/warehouses/import` | warehouses.import | SheetController@warehousesImport | yes | warehouses.main.view, warehouses.main.create |
| GET | `/inventory/warehouses/movements` | warehouses.movements.index | StockMovementController@index | yes | warehouses.main.view, warehouses.movements.view |
| POST | `/inventory/warehouses/movements` | warehouses.movements.store | StockMovementController@store | yes | warehouses.main.view, warehouses.movements.create |
| GET | `/inventory/warehouses/movements/create` | warehouses.movements.create | StockMovementController@create | yes | warehouses.main.view, warehouses.movements.create |
| GET | `/inventory/warehouses/movements/export` | warehouses.movements.export | SheetController@movementsExport | yes | warehouses.main.view, warehouses.movements.view |
| POST | `/inventory/warehouses/movements/import` | warehouses.movements.import | SheetController@movementsImport | yes | warehouses.main.view, warehouses.movements.create |
| GET | `/inventory/warehouses/movements/template` | warehouses.movements.template | SheetController@movementsTemplate | yes | warehouses.main.view, warehouses.movements.create |
| POST | `/inventory/warehouses/movements/{movement}/reverse` | warehouses.movements.reverse | StockMovementController@reverse | yes | warehouses.main.view, warehouses.movements.create |
| GET | `/inventory/warehouses/template` | warehouses.template | SheetController@warehousesTemplate | yes | warehouses.main.view, warehouses.main.create |
| GET | `/inventory/warehouses/transfers` | warehouses.transfers.index | StockTransferController@index | yes | warehouses.main.view, warehouses.transfers.view |
| POST | `/inventory/warehouses/transfers` | warehouses.transfers.store | StockTransferController@store | yes | warehouses.main.view, warehouses.transfers.create |
| GET | `/inventory/warehouses/transfers/create` | warehouses.transfers.create | StockTransferController@create | yes | warehouses.main.view, warehouses.transfers.create |
| GET | `/inventory/warehouses/{warehouse}` | warehouses.show | WarehouseController@show | yes | warehouses.main.view |
| PUT | `/inventory/warehouses/{warehouse}` | warehouses.update | WarehouseController@update | yes | warehouses.main.view, warehouses.main.edit |
| DELETE | `/inventory/warehouses/{warehouse}` | warehouses.destroy | WarehouseController@destroy | yes | warehouses.main.view, warehouses.main.delete |
| GET | `/inventory/warehouses/{warehouse}/edit` | warehouses.edit | WarehouseController@edit | yes | warehouses.main.view, warehouses.main.edit |

## work (62)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| POST | `/work/boq-contract/{client}` | work.boq-contract.start | BoqContractController@start | yes | work.contracts.view |
| GET | `/work/contracts` | work.contracts.index | ContractController@index | yes | work.contracts.view |
| POST | `/work/contracts` | work.contracts.store | ContractController@store | yes | work.contracts.view |
| GET | `/work/contracts/create` | work.contracts.create | ContractController@create | yes | work.contracts.view |
| GET | `/work/contracts/export` | work.contracts.export | ContractController@export | yes | work.contracts.export |
| GET | `/work/contracts/{contract}` | work.contracts.show | ContractController@show | yes | work.contracts.view |
| PUT, PATCH | `/work/contracts/{contract}` | work.contracts.update | ContractController@update | yes | work.contracts.view |
| DELETE | `/work/contracts/{contract}` | work.contracts.destroy | ContractController@destroy | yes | work.contracts.view |
| POST | `/work/contracts/{contract}/activate` | work.contracts.activate | ContractController@activate | yes | work.contracts.edit |
| GET | `/work/contracts/{contract}/activities` | work.contracts.activities | ContractController@activities | yes | work.contracts.view |
| POST | `/work/contracts/{contract}/attachments` | work.contracts.attachments.upload | ContractController@uploadAttachment | yes | work.contracts.edit |
| DELETE | `/work/contracts/{contract}/attachments/{attachment}` | work.contracts.attachments.delete | ContractController@deleteAttachment | yes | work.contracts.edit |
| GET | `/work/contracts/{contract}/attachments/{attachment}/download` | work.contracts.attachments.download | ContractController@downloadAttachment | yes | work.contracts.view |
| GET | `/work/contracts/{contract}/attachments/{attachment}/view` | work.contracts.attachments.view | ContractController@viewAttachment | yes | work.contracts.view |
| GET | `/work/contracts/{contract}/boq-document` | work.contracts.boq-document.show | BoqContractController@show | yes | work.contracts.view |
| PUT | `/work/contracts/{contract}/boq-document` | work.contracts.boq-document.update | BoqContractController@update | yes | work.contracts.edit |
| POST | `/work/contracts/{contract}/boq-document/client-document` | work.contracts.boq-document.client-document | BoqContractController@storeClientDocument | yes | work.contracts.edit |
| GET | `/work/contracts/{contract}/boq-document/pdf` | work.contracts.boq-document.pdf | BoqContractController@pdf | yes | work.contracts.view |
| GET | `/work/contracts/{contract}/boq-document/preview` | work.contracts.boq-document.preview | BoqContractController@preview | yes | work.contracts.view |
| POST | `/work/contracts/{contract}/boq-document/render` | work.contracts.boq-document.render | BoqContractController@render | yes | work.contracts.edit |
| PUT | `/work/contracts/{contract}/boq-document/template` | work.contracts.boq-document.template | BoqContractController@template | yes | work.contracts.edit, settings.system.edit |
| GET | `/work/contracts/{contract}/edit` | work.contracts.edit | ContractController@edit | yes | work.contracts.view |
| POST | `/work/contracts/{contract}/open-project` | work.contracts.open-project | ContractController@openProject | yes | work.projects.create, work.contracts.view |
| PUT | `/work/contracts/{contract}/payment-schedule` | work.contracts.payment-schedule.replace | ContractController@replacePaymentSchedule | yes | work.contracts.edit |
| GET | `/work/contracts/{contract}/print` | work.contracts.print | ContractController@print | yes | work.contracts.view |
| POST | `/work/contracts/{contract}/send-email` | work.contracts.send-email | ContractController@sendEmail | yes | work.contracts.edit |
| GET | `/work/roadmap` | work.roadmap.index | RoadmapController@index | yes | work.roadmap.view |
| POST | `/work/roadmap` | work.roadmap.store | RoadmapController@store | yes | work.roadmap.create |
| GET | `/work/roadmap/create` | work.roadmap.create | RoadmapController@create | yes | work.roadmap.create |
| GET | `/work/roadmap/{roadmap}` | work.roadmap.show | RoadmapController@show | yes | work.roadmap.view |
| PUT | `/work/roadmap/{roadmap}` | work.roadmap.update | RoadmapController@update | yes | work.roadmap.edit |
| DELETE | `/work/roadmap/{roadmap}` | work.roadmap.destroy | RoadmapController@destroy | yes | work.roadmap.delete |
| GET | `/work/roadmap/{roadmap}/edit` | work.roadmap.edit | RoadmapController@edit | yes | work.roadmap.edit |
| POST | `/work/roadmap/{roadmap}/phases` | work.roadmap.phases.store | RoadmapPhaseController@store | yes | work.roadmap.edit |
| PUT | `/work/roadmap/{roadmap}/phases/{phase}` | work.roadmap.phases.update | RoadmapPhaseController@update | yes | work.roadmap.edit |
| DELETE | `/work/roadmap/{roadmap}/phases/{phase}` | work.roadmap.phases.destroy | RoadmapPhaseController@destroy | yes | work.roadmap.edit |
| POST | `/work/roadmap/{roadmap}/tasks` | work.roadmap.tasks.store | RoadmapTaskController@store | yes | work.roadmap.edit |
| PUT | `/work/roadmap/{roadmap}/tasks/{task}` | work.roadmap.tasks.update | RoadmapTaskController@update | yes | work.roadmap.edit |
| DELETE | `/work/roadmap/{roadmap}/tasks/{task}` | work.roadmap.tasks.destroy | RoadmapTaskController@destroy | yes | work.roadmap.delete |
| POST | `/work/roadmap/{roadmap}/tasks/{task}/assign` | work.roadmap.tasks.assign | RoadmapTaskController@assign | yes | work.roadmap.edit |
| DELETE | `/work/roadmap/{roadmap}/tasks/{task}/unassign/{user}` | work.roadmap.tasks.unassign | RoadmapTaskController@unassign | yes | work.roadmap.edit |
| GET | `/work/tasks` | work.tasks.index | TaskController@index | yes | work.tasks.view |
| POST | `/work/tasks` | work.tasks.store | TaskController@store | yes | work.tasks.view |
| POST | `/work/tasks/complete-all` | work.tasks.complete-all | TaskController@completeAll | yes | work.tasks.edit |
| GET | `/work/tasks/create` | work.tasks.create | TaskController@create | yes | work.tasks.view |
| GET | `/work/tasks/export` | work.tasks.export | TaskController@export | yes | work.tasks.export |
| GET | `/work/tasks/kanban` | work.tasks.kanban | TaskController@kanban | yes | work.tasks.view |
| GET | `/work/tasks/{task}` | work.tasks.show | TaskController@show | yes | work.tasks.view |
| PUT, PATCH | `/work/tasks/{task}` | work.tasks.update | TaskController@update | yes | work.tasks.view |
| DELETE | `/work/tasks/{task}` | work.tasks.destroy | TaskController@destroy | yes | work.tasks.delete |
| GET | `/work/tasks/{task}/edit` | work.tasks.edit | TaskController@edit | yes | work.tasks.view |
| GET | `/work/timesheet` | work.timesheet.index | TimesheetController@index | yes | work.timesheets.view |
| POST | `/work/timesheet` | work.timesheet.store | TimesheetController@store | yes | work.timesheets.view |
| GET | `/work/timesheet/create` | work.timesheet.create | TimesheetController@create | yes | work.timesheets.view |
| GET | `/work/timesheet/export` | work.timesheet.export | TimesheetController@export | yes | work.timesheets.export |
| GET | `/work/timesheet/{timesheet}` | work.timesheet.show | TimesheetController@show | yes | work.timesheets.view |
| PUT, PATCH | `/work/timesheet/{timesheet}` | work.timesheet.update | TimesheetController@update | yes | work.timesheets.view |
| DELETE | `/work/timesheet/{timesheet}` | work.timesheet.destroy | TimesheetController@destroy | yes | work.timesheets.delete |
| POST | `/work/timesheet/{timesheet}/approve` | work.timesheet.approve | TimesheetController@approve | yes | work.timesheets.view |
| GET | `/work/timesheet/{timesheet}/edit` | work.timesheet.edit | TimesheetController@edit | yes | work.timesheets.view |
| POST | `/work/timesheet/{timesheet}/reject` | work.timesheet.reject | TimesheetController@reject | yes | work.timesheets.view |
| GET | `/work/{legacy}` |  | Closure | yes |  |

## leads (57)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/leads` | clients.index | ClientController@index | yes | viewAny,App\Models\Client |
| POST | `/leads` | clients.store | ClientController@store | yes | viewAny,App\Models\Client, clients.create |
| DELETE | `/leads/bulk` | clients.bulk-destroy | ClientController@bulkDestroy | yes | viewAny,App\Models\Client, clients.delete |
| PATCH | `/leads/bulk/assign` | clients.bulk-assign | ClientController@bulkAssign | yes | viewAny,App\Models\Client, clients.edit |
| GET | `/leads/create` | clients.create | ClientController@create | yes | viewAny,App\Models\Client, clients.create |
| GET | `/leads/export` | clients.export | ClientController@export | yes | viewAny,App\Models\Client, clients.export |
| POST | `/leads/import` | clients.import | ClientController@import | yes | viewAny,App\Models\Client, clients.create |
| GET | `/leads/import/template` | clients.import.template | ClientController@downloadTemplate | yes | viewAny,App\Models\Client |
| POST | `/leads/lead-statuses` | clients.lead-statuses.store | LeadStatusController@store | yes | viewAny,App\Models\Client, clients.manage_lead_statuses |
| PUT | `/leads/lead-statuses/{leadStatus}` | clients.lead-statuses.update | LeadStatusController@update | yes | viewAny,App\Models\Client, clients.manage_lead_statuses |
| DELETE | `/leads/lead-statuses/{leadStatus}` | clients.lead-statuses.destroy | LeadStatusController@destroy | yes | viewAny,App\Models\Client, clients.manage_lead_statuses |
| GET | `/leads/{client}` | clients.show | ClientController@show | yes | viewAny,App\Models\Client |
| PUT | `/leads/{client}` | clients.update | ClientController@update | yes | viewAny,App\Models\Client, clients.edit |
| DELETE | `/leads/{client}` | clients.destroy | ClientController@destroy | yes | viewAny,App\Models\Client, clients.delete |
| POST | `/leads/{client}/activities` | clients.activities.store | ClientController@storeActivity | yes | viewAny,App\Models\Client, clients.edit |
| PATCH | `/leads/{client}/assign` | clients.assign | ClientController@assign | yes | viewAny,App\Models\Client, clients.edit |
| GET | `/leads/{client}/boq` | clients.boq.show | ClientBoqController@show | yes | viewAny,App\Models\Client |
| PUT | `/leads/{client}/boq` | clients.boq.update | ClientBoqController@update | yes | viewAny,App\Models\Client |
| PUT | `/leads/{client}/boq/columns` | clients.boq.columns | ClientBoqController@columns | yes | viewAny,App\Models\Client |
| GET | `/leads/{client}/boq/export` | clients.boq.export | ClientBoqController@export | yes | viewAny,App\Models\Client |
| GET | `/leads/{client}/boq/guide` | clients.boq.guide | ClientBoqController@guide | yes | viewAny,App\Models\Client |
| PATCH | `/leads/{client}/classification` | clients.classification | ClientController@updateClassification | yes | viewAny,App\Models\Client, clients.edit |
| POST | `/leads/{client}/documents` | clients.documents.upload | ClientController@uploadDocument | yes | viewAny,App\Models\Client, uploadDocuments,client |
| PATCH | `/leads/{client}/documents/{document}` | clients.documents.update | ClientController@updateDocument | yes | viewAny,App\Models\Client, clients.edit |
| DELETE | `/leads/{client}/documents/{document}` | clients.documents.delete | ClientController@deleteDocument | yes | viewAny,App\Models\Client, clients.edit |
| POST | `/leads/{client}/documents/{document}/review` | clients.documents.review | ClientController@reviewDocument | yes | viewAny,App\Models\Client |
| GET | `/leads/{client}/edit` | clients.edit | ClientController@edit | yes | viewAny,App\Models\Client, clients.edit |
| GET | `/leads/{client}/export` | clients.export-client | ClientController@exportClient | yes | viewAny,App\Models\Client, clients.export |
| GET | `/leads/{client}/inspection-card` | clients.inspection-card.show | InspectionCardController@show | yes | viewAny,App\Models\Client |
| POST | `/leads/{client}/inspection-card` | clients.inspection-card.save | InspectionCardController@save | yes | viewAny,App\Models\Client |
| GET | `/leads/{client}/inspection-card/pdf` | clients.inspection-card.pdf | InspectionCardController@pdf | yes | viewAny,App\Models\Client |
| PUT | `/leads/{client}/journey/{stage}` | clients.journey.update | ClientController@updateJourneyStage | yes | viewAny,App\Models\Client, clients.edit |
| PATCH | `/leads/{client}/lead-status` | clients.lead-status | ClientController@updateLeadStatus | yes | viewAny,App\Models\Client, clients.edit |
| POST | `/leads/{client}/notes` | clients.notes.store | ClientController@storeNote | yes | viewAny,App\Models\Client, clients.edit |
| GET | `/leads/{client}/portal-password` | clients.portal-password | ClientController@portalPassword | yes | viewAny,App\Models\Client, clients.copy_portal_credentials |
| POST | `/leads/{client}/qualify` | clients.qualify | ClientController@qualify | yes | viewAny,App\Models\Client, clients.edit |
| DELETE | `/leads/{client}/qualify` | clients.unqualify | ClientController@unqualify | yes | viewAny,App\Models\Client, clients.edit |
| POST | `/leads/{client}/workflow/complete` | clients.workflow.complete | ClientController@completeStage | yes | viewAny,App\Models\Client |
| POST | `/leads/{client}/workflow/entry` | clients.workflow.entry | ClientController@enterJourney | yes | viewAny,App\Models\Client |
| POST | `/leads/{client}/workflow/fields` | clients.workflow.fields | ClientController@saveStageFields | yes | viewAny,App\Models\Client |
| POST | `/leads/{client}/workflow/meeting` | clients.workflow.meeting | ClientController@recordMeeting | yes | viewAny,App\Models\Client |
| POST | `/leads/{client}/workflow/note` | clients.workflow.note | ClientController@storeStageNote | yes | viewAny,App\Models\Client |
| POST | `/leads/{client}/workflow/offer-sent` | clients.workflow.offer-sent | ClientController@offerSent | yes | viewAny,App\Models\Client |
| POST | `/leads/{client}/workflow/price3d` | clients.workflow.price3d | ClientController@recordPrice3d | yes | viewAny,App\Models\Client |
| POST | `/leads/{client}/workflow/price3d-paid` | clients.workflow.price3d-paid | ClientController@payPrice3d | yes | viewAny,App\Models\Client |
| POST | `/leads/{client}/workflow/reassign` | clients.workflow.reassign | ClientController@reassignStage | yes | viewAny,App\Models\Client |
| POST | `/leads/{client}/workflow/rewind` | clients.workflow.rewind | ClientController@rewindStage | yes | viewAny,App\Models\Client |
| POST | `/leads/{client}/workflow/stages` | clients.workflow.stages.store | WorkflowStageController@store | yes | viewAny,App\Models\Client |
| POST | `/leads/{client}/workflow/stages/order` | clients.workflow.stages.order | WorkflowStageController@reorder | yes | viewAny,App\Models\Client |
| PUT | `/leads/{client}/workflow/stages/{key}` | clients.workflow.stages.update | WorkflowStageController@update | yes | viewAny,App\Models\Client |
| DELETE | `/leads/{client}/workflow/stages/{key}` | clients.workflow.stages.destroy | WorkflowStageController@destroy | yes | viewAny,App\Models\Client |
| POST | `/leads/{client}/workflow/start` | clients.workflow.start | ClientController@startJourney | yes | viewAny,App\Models\Client |
| POST | `/leads/{client}/workflow/visit-fee` | clients.workflow.visit-fee | ClientController@recordVisitFee | yes | viewAny,App\Models\Client |
| POST | `/leads/{client}/workflow/visit-free` | clients.workflow.visit-free | ClientController@waiveVisitFee | yes | viewAny,App\Models\Client |
| POST | `/leads/{client}/workflow/visit-location` | clients.workflow.visit-location | ClientController@updateVisitLocation | yes | viewAny,App\Models\Client |
| DELETE | `/leads/{id}/force-delete` | clients.force-delete | ClientController@forceDelete | yes | viewAny,App\Models\Client, clients.delete |
| POST | `/leads/{id}/restore` | clients.restore | ClientController@restore | yes | viewAny,App\Models\Client, clients.delete |

## landing (35)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/landing/about` | landing.about.index | LandingAboutController@index | yes | landing.about.view |
| POST | `/landing/about/features` | landing.about.features.store | LandingAboutController@store | yes | landing.about.create |
| GET | `/landing/about/features/create` | landing.about.features.create | LandingAboutController@create | yes | landing.about.create |
| PUT | `/landing/about/features/{feature}` | landing.about.features.update | LandingAboutController@update | yes | landing.about.edit |
| DELETE | `/landing/about/features/{feature}` | landing.about.features.destroy | LandingAboutController@destroy | yes | landing.about.delete |
| GET | `/landing/about/features/{feature}/edit` | landing.about.features.edit | LandingAboutController@edit | yes | landing.about.edit |
| POST | `/landing/about/process` | landing.about.process.store | LandingAboutController@storeProcess | yes | landing.about.create |
| GET | `/landing/about/process/create` | landing.about.process.create | LandingAboutController@createProcess | yes | landing.about.create |
| PUT | `/landing/about/process/{step}` | landing.about.process.update | LandingAboutController@updateProcess | yes | landing.about.edit |
| DELETE | `/landing/about/process/{step}` | landing.about.process.destroy | LandingAboutController@destroyProcess | yes | landing.about.delete |
| GET | `/landing/about/process/{step}/edit` | landing.about.process.edit | LandingAboutController@editProcess | yes | landing.about.edit |
| PUT | `/landing/about/section` | landing.about.section.update | LandingAboutController@updateSection | yes | landing.about.edit |
| POST | `/landing/contact` | landing.contact | LandingContactController@store | no |  |
| GET | `/landing/contacts` | landing.contacts.index | LandingContactController@index | yes | landing.contacts.view |
| GET | `/landing/contacts/{contact}` | landing.contacts.show | LandingContactController@show | yes | landing.contacts.view |
| PUT | `/landing/contacts/{contact}` | landing.contacts.update | LandingContactController@update | yes | landing.contacts.edit |
| DELETE | `/landing/contacts/{contact}` | landing.contacts.destroy | LandingContactController@destroy | yes | landing.contacts.delete |
| GET | `/landing/contacts/{contact}/edit` | landing.contacts.edit | LandingContactController@edit | yes | landing.contacts.edit |
| GET | `/landing/content` | landing.content.index | LandingContentHubController@index | yes | landing.content.hub |
| GET | `/landing/footer` | landing.footer.index | LandingFooterSettingController@index | yes | landing.footer.view |
| PUT | `/landing/footer` | landing.footer.update | LandingFooterSettingController@update | yes | landing.footer.edit |
| GET | `/landing/stats` | landing.stats.index | LandingStatsController@index | yes | landing.stats.view |
| POST | `/landing/stats/items` | landing.stats.items.store | LandingStatsController@store | yes | landing.stats.create |
| GET | `/landing/stats/items/create` | landing.stats.items.create | LandingStatsController@create | yes | landing.stats.create |
| PUT | `/landing/stats/items/{stat}` | landing.stats.items.update | LandingStatsController@update | yes | landing.stats.edit |
| DELETE | `/landing/stats/items/{stat}` | landing.stats.items.destroy | LandingStatsController@destroy | yes | landing.stats.delete |
| GET | `/landing/stats/items/{stat}/edit` | landing.stats.items.edit | LandingStatsController@edit | yes | landing.stats.edit |
| PUT | `/landing/stats/section` | landing.stats.section.update | LandingStatsController@updateSection | yes | landing.stats.edit |
| GET | `/landing/trust` | landing.trust.index | LandingTrustController@index | yes | landing.trusted.view |
| PUT | `/landing/trust/heading` | landing.trust.heading.update | LandingTrustController@updateHeading | yes | landing.trusted.edit |
| POST | `/landing/trust/partners` | landing.trust.partners.store | LandingTrustController@store | yes | landing.trusted.create |
| GET | `/landing/trust/partners/create` | landing.trust.partners.create | LandingTrustController@create | yes | landing.trusted.create |
| PUT | `/landing/trust/partners/{partner}` | landing.trust.partners.update | LandingTrustController@update | yes | landing.trusted.edit |
| DELETE | `/landing/trust/partners/{partner}` | landing.trust.partners.destroy | LandingTrustController@destroy | yes | landing.trusted.delete |
| GET | `/landing/trust/partners/{partner}/edit` | landing.trust.partners.edit | LandingTrustController@edit | yes | landing.trusted.edit |

## system (35)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/system/settings` | system.settings.edit | SystemSettingController@hub | yes | settings.system.view |
| PUT | `/system/settings` | system.settings.update | SystemSettingController@update | yes | settings.system.edit |
| GET | `/system/settings/crm-assignment` | system.settings.crm-assignment.edit | CrmAutoAssignmentController@edit | yes | settings.system.view |
| PUT | `/system/settings/crm-assignment` | system.settings.crm-assignment.update | CrmAutoAssignmentController@update | yes | settings.system.edit |
| GET | `/system/settings/crm-options/{type}` | system.settings.crm-options.index | CrmOptionController@index | yes |  |
| POST | `/system/settings/crm-options/{type}` | system.settings.crm-options.store | CrmOptionController@store | yes |  |
| POST | `/system/settings/crm-options/{type}/restore-defaults` | system.settings.crm-options.restore-defaults | CrmOptionController@restoreDefaults | yes |  |
| PUT | `/system/settings/crm-options/{type}/{crmOption}` | system.settings.crm-options.update | CrmOptionController@update | yes |  |
| DELETE | `/system/settings/crm-options/{type}/{crmOption}` | system.settings.crm-options.destroy | CrmOptionController@destroy | yes |  |
| GET | `/system/settings/crm-stages` | system.settings.crm-stages.index | LeadStatusController@index | yes | clients.manage_lead_statuses |
| POST | `/system/settings/crm-stages/pipelines` | system.settings.crm-stages.pipelines.store | LeadStatusController@storePipeline | yes | clients.manage_lead_statuses |
| PUT | `/system/settings/crm-stages/pipelines/{leadPipeline}` | system.settings.crm-stages.pipelines.update | LeadStatusController@updatePipeline | yes | clients.manage_lead_statuses |
| DELETE | `/system/settings/crm-stages/pipelines/{leadPipeline}` | system.settings.crm-stages.pipelines.destroy | LeadStatusController@destroyPipeline | yes | clients.manage_lead_statuses |
| POST | `/system/settings/crm-stages/reorder` | system.settings.crm-stages.reorder | LeadStatusController@reorder | yes | clients.manage_lead_statuses |
| PUT | `/system/settings/crm-stages/sub-statuses/{leadSubStatus}` | system.settings.crm-stages.sub-statuses.update | LeadStatusController@updateSubStatus | yes | clients.manage_lead_statuses |
| DELETE | `/system/settings/crm-stages/sub-statuses/{leadSubStatus}` | system.settings.crm-stages.sub-statuses.destroy | LeadStatusController@destroySubStatus | yes | clients.manage_lead_statuses |
| POST | `/system/settings/crm-stages/{leadStatus}/sub-statuses` | system.settings.crm-stages.sub-statuses.store | LeadStatusController@storeSubStatus | yes | clients.manage_lead_statuses |
| GET | `/system/settings/crm-teams` | system.settings.crm-teams.index | CrmTeamController@index | yes | settings.system.view |
| POST | `/system/settings/crm-teams` | system.settings.crm-teams.store | CrmTeamController@store | yes | settings.system.edit |
| PUT | `/system/settings/crm-teams/{crmTeam}` | system.settings.crm-teams.update | CrmTeamController@update | yes | settings.system.edit |
| DELETE | `/system/settings/crm-teams/{crmTeam}` | system.settings.crm-teams.destroy | CrmTeamController@destroy | yes | settings.system.edit |
| GET | `/system/settings/general` | system.settings.general | SystemSettingController@edit | yes | settings.system.view |
| GET | `/system/settings/modules/{module}` | system.settings.module | SystemSettingController@module | yes | settings.system.view |
| PUT | `/system/settings/modules/{module}` | system.settings.module.update | SystemSettingController@updateModule | yes | settings.system.edit |
| GET | `/system/settings/project-stages` | system.settings.project-stages.edit | ProjectStageController@edit | yes | settings.system.view |
| PUT | `/system/settings/project-stages` | system.settings.project-stages.update | ProjectStageController@update | yes | settings.system.edit |
| GET | `/system/settings/stage-fields` | system.settings.stage-fields.index | WorkflowStageController@fields | yes |  |
| POST | `/system/settings/stage-fields-order` | system.settings.stage-fields.order | WorkflowStageController@reorderDefault | yes |  |
| PUT | `/system/settings/stage-fields/{key}` | system.settings.stage-fields.update | WorkflowStageController@saveFields | yes |  |
| DELETE | `/system/settings/stage-fields/{key}` | system.settings.stage-fields.destroy | WorkflowStageController@destroyDefault | yes |  |
| PUT | `/system/settings/stage-fields/{key}/name` | system.settings.stage-fields.name | WorkflowStageController@renameDefault | yes |  |
| GET | `/system/settings/{form}-form` | system.settings.forms.edit | CrmClientFormController@edit | yes | settings.system.view |
| PUT | `/system/settings/{form}-form` | system.settings.forms.update | CrmClientFormController@update | yes | settings.system.edit |
| GET | `/system/trash` | system.trash.index | TrashController@index | yes | settings.trash.restore |
| POST | `/system/trash/{type}/{id}/restore` | system.trash.restore | TrashController@restore | yes | settings.trash.restore |

## projects (32)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/projects` | work.projects.index | ProjectController@index | yes | work.projects.view |
| POST | `/projects` | work.projects.store | ProjectController@store | yes | work.projects.view |
| GET | `/projects/costs` | work.pm.costs | ProjectManagementController@costs | yes | work.projects.view |
| GET | `/projects/create` | work.projects.create | ProjectController@create | yes | work.projects.view |
| GET | `/projects/execution` | work.pm.execution | ProjectManagementController@execution | yes | work.projects.view |
| GET | `/projects/export` | work.projects.export | ProjectController@export | yes | work.projects.export |
| POST | `/projects/import` | work.projects.import | ProjectImportController@import | yes | work.projects.create |
| GET | `/projects/import-template` | work.projects.import-template | ProjectImportController@template | yes | work.projects.create |
| GET | `/projects/overview` | work.pm.overview | ProjectManagementController@overview | yes | work.projects.view |
| GET | `/projects/phases` | work.pm.projects | ProjectManagementController@board | yes | work.projects.view |
| GET | `/projects/reports` | work.pm.reports | ProjectManagementController@reports | yes | work.projects.view |
| GET | `/projects/{project}` | work.projects.show | ProjectController@show | yes | work.projects.view |
| PUT, PATCH | `/projects/{project}` | work.projects.update | ProjectController@update | yes | work.projects.view |
| DELETE | `/projects/{project}` | work.projects.destroy | ProjectController@destroy | yes | work.projects.delete |
| POST | `/projects/{project}/attachments` | work.projects.attachments.upload | ProjectController@uploadAttachment | yes | work.projects.edit |
| DELETE | `/projects/{project}/attachments/{attachment}` | work.projects.attachments.destroy | ProjectController@destroyAttachment | yes | work.projects.edit |
| GET | `/projects/{project}/attachments/{attachment}/download` | work.projects.attachments.download | ProjectController@downloadAttachment | yes | work.projects.view |
| GET | `/projects/{project}/attachments/{attachment}/view` | work.projects.attachments.view | ProjectController@viewAttachment | yes | work.projects.view |
| PATCH | `/projects/{project}/boq/estimated-cost` | work.projects.boq.estimated-cost | ProjectController@updateBoqCost | yes | work.projects.boq_freeze |
| POST | `/projects/{project}/boq/freeze` | work.projects.boq.freeze | ProjectController@freezeBoq | yes | work.projects.boq_freeze |
| GET | `/projects/{project}/chat/messages` | work.projects.chat.messages.index | ProjectChatController@index | yes | work.projects.view |
| POST | `/projects/{project}/chat/messages` | work.projects.chat.messages.store | ProjectChatController@store | yes | work.projects.view |
| PATCH | `/projects/{project}/chat/messages/{chatMessage}` | work.projects.chat.messages.update | ProjectChatController@update | yes | work.projects.view |
| DELETE | `/projects/{project}/chat/messages/{chatMessage}` | work.projects.chat.messages.destroy | ProjectChatController@destroy | yes | work.projects.view |
| POST | `/projects/{project}/chat/state` | work.projects.chat.state | ProjectChatController@state | yes | work.projects.view |
| POST | `/projects/{project}/chat/typing` | work.projects.chat.typing | ProjectChatController@typing | yes | work.projects.view |
| POST | `/projects/{project}/chat/upload` | work.projects.chat.upload | ProjectChatController@upload | yes | work.projects.view |
| PUT | `/projects/{project}/design/{type}` | work.projects.design.update | ProjectDesignController@update | yes | work.projects.edit |
| POST | `/projects/{project}/design/{type}/files` | work.projects.design.files | ProjectDesignController@upload | yes | work.projects.edit |
| GET | `/projects/{project}/edit` | work.projects.edit | ProjectController@edit | yes | work.projects.view |
| PATCH | `/projects/{project}/stages` | work.projects.stages.update | ProjectStageController@setState | yes | work.projects.edit |
| PATCH | `/projects/{project}/status` | work.projects.status.update | ProjectController@updateStatus | yes | work.projects.edit |

## technical-office (24)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/technical-office` | technical-office.index | TechnicalOfficeController@index | yes | workflow.materials.manage,workflow.materials.view |
| POST | `/technical-office` | technical-office.store | TechnicalOfficeController@storeRequest | yes | workflow.materials.manage,workflow.materials.add |
| GET | `/technical-office/export` | technical-office.export | TechnicalOfficeController@exportRequests | yes | workflow.materials.manage,workflow.materials.export |
| POST | `/technical-office/import` | technical-office.import | TechnicalOfficeController@importRequests | yes | workflow.materials.manage,workflow.materials.import |
| GET | `/technical-office/overview` | technical-office.overview | TechnicalOfficeController@overview | yes | workflow.materials.manage,workflow.materials.view |
| GET | `/technical-office/shortages` | technical-office.shortages | TechnicalOfficeController@shortages | yes | workflow.materials.manage,workflow.materials.view |
| POST | `/technical-office/shortages` | technical-office.shortages.store | TechnicalOfficeController@storeShortage | yes | workflow.materials.manage,workflow.materials.add |
| GET | `/technical-office/shortages/export` | technical-office.shortages.export | TechnicalOfficeController@exportShortages | yes | workflow.materials.manage,workflow.materials.export |
| POST | `/technical-office/shortages/import` | technical-office.shortages.import | TechnicalOfficeController@importShortages | yes | workflow.materials.manage,workflow.materials.import |
| GET | `/technical-office/shortages/template` | technical-office.shortages.template | TechnicalOfficeController@shortagesTemplate | yes | workflow.materials.manage,workflow.materials.import |
| GET | `/technical-office/supply-orders/export` | technical-office.supply-orders.export | TechnicalOfficeController@exportSupplyOrders | yes | workflow.materials.manage,workflow.materials.export |
| POST | `/technical-office/supply-orders/import` | technical-office.supply-orders.import | TechnicalOfficeController@importSupplyOrders | yes | workflow.materials.manage,workflow.materials.import |
| GET | `/technical-office/supply-orders/template` | technical-office.supply-orders.template | TechnicalOfficeController@supplyOrdersTemplate | yes | workflow.materials.manage,workflow.materials.import |
| PATCH | `/technical-office/supply-orders/{order}` | technical-office.supply-orders.update | TechnicalOfficeController@updateSupplyOrder | yes | workflow.materials.manage,workflow.materials.add |
| PUT | `/technical-office/supply-orders/{order}` | technical-office.supply-orders.edit | TechnicalOfficeController@editSupplyOrder | yes | workflow.materials.manage,workflow.materials.add |
| GET | `/technical-office/template` | technical-office.template | TechnicalOfficeController@requestsTemplate | yes | workflow.materials.manage,workflow.materials.import |
| GET | `/technical-office/{client}` | technical-office.show | TechnicalOfficeController@show | yes | workflow.materials.manage,workflow.materials.view |
| POST | `/technical-office/{client}/complete` | technical-office.complete | TechnicalOfficeController@complete | yes | workflow.materials.manage,workflow.materials.complete |
| GET | `/technical-office/{client}/export` | technical-office.review.export | TechnicalOfficeController@exportReview | yes | workflow.materials.manage,workflow.materials.export |
| POST | `/technical-office/{client}/import` | technical-office.review.import | TechnicalOfficeController@importReview | yes | workflow.materials.manage,workflow.materials.import |
| POST | `/technical-office/{client}/materials` | technical-office.materials.store | TechnicalOfficeController@storeMaterial | yes | workflow.materials.manage,workflow.materials.add |
| PATCH | `/technical-office/{client}/materials/{material}` | technical-office.materials.update | TechnicalOfficeController@updateMaterial | yes | workflow.materials.manage,workflow.materials.add |
| POST | `/technical-office/{client}/supply-order` | technical-office.supply-order | TechnicalOfficeController@supplyOrder | yes | workflow.materials.manage,workflow.materials.add |
| GET | `/technical-office/{client}/template` | technical-office.review.template | TechnicalOfficeController@reviewTemplate | yes | workflow.materials.manage,workflow.materials.import |

## custodies (23)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/custodies` | custodies.index | CustodyController@index | yes | finance.custodies.view |
| POST | `/custodies` | custodies.store | CustodyController@store | yes | finance.custodies.view, finance.custodies.create |
| GET | `/custodies/create` | custodies.create | CustodyController@create | yes | finance.custodies.view, finance.custodies.create |
| GET | `/custodies/mine` | custodies.mine | CustodyController@mine | yes |  |
| GET | `/custodies/reports/employee-file` | custodies.reports.employee-file | CustodyController@employeeCustodyFile | yes | finance.custodies.view |
| GET | `/custodies/reports/employee-file/{user}` | custodies.reports.employee-file.show | CustodyController@employeeCustodyFileShow | yes | finance.custodies.view |
| PUT | `/custodies/{custody}` | custodies.update | CustodyController@update | yes | finance.custodies.view, finance.custodies.edit |
| DELETE | `/custodies/{custody}` | custodies.destroy | CustodyController@destroy | yes | finance.custodies.view, finance.custodies.delete |
| GET | `/custodies/{custody}` | custodies.show | CustodyController@show | yes |  |
| POST | `/custodies/{custody}/add-expense` | custodies.add-expense | CustodyController@addExpense | yes |  |
| POST | `/custodies/{custody}/approve-accountant` | custodies.approve-accountant | CustodyController@approveByAccountant | yes | finance.custodies.view |
| POST | `/custodies/{custody}/approve-admin` | custodies.approve-admin | CustodyController@approveByAdmin | yes | finance.custodies.view |
| POST | `/custodies/{custody}/close` | custodies.close | CustodyController@close | yes | finance.custodies.view |
| GET | `/custodies/{custody}/edit` | custodies.edit | CustodyController@edit | yes | finance.custodies.view, finance.custodies.edit |
| PUT | `/custodies/{custody}/expenses/{expense}` | custodies.expenses.update | CustodyController@updateExpense | yes |  |
| DELETE | `/custodies/{custody}/expenses/{expense}` | custodies.expenses.destroy | CustodyController@destroyExpense | yes |  |
| POST | `/custodies/{custody}/expenses/{expense}/approve` | custodies.expenses.approve | CustodyController@approveExpense | yes |  |
| POST | `/custodies/{custody}/expenses/{expense}/reject` | custodies.expenses.reject | CustodyController@rejectExpense | yes |  |
| POST | `/custodies/{custody}/expenses/{expense}/void` | custodies.expenses.void | CustodyController@voidExpense | yes |  |
| POST | `/custodies/{custody}/reject-accountant` | custodies.reject-accountant | CustodyController@rejectByAccountant | yes | finance.custodies.view |
| POST | `/custodies/{custody}/reject-admin` | custodies.reject-admin | CustodyController@rejectByAdmin | yes | finance.custodies.view |
| POST | `/custodies/{custody}/renew` | custodies.renew | CustodyController@renew | yes | finance.custodies.view, finance.custodies.edit |
| POST | `/custodies/{custody}/settle` | custodies.settle | CustodyController@settle | yes | finance.custodies.view |

## reports (22)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/reports` | reports.index | ComprehensiveReportController@index | yes | reports.view |
| GET | `/reports/branches/performance` | reports.branches.performance | ComprehensiveReportController@branchPerformance | yes | reports.view |
| GET | `/reports/custodies/export` | reports.custodies.export | ComprehensiveReportController@custodyReportExport | yes | reports.view |
| GET | `/reports/custodies/report` | reports.custodies.report | ComprehensiveReportController@custodyReport | yes | reports.view |
| GET | `/reports/finance/accounts-payable` | reports.finance.accounts-payable | ComprehensiveReportController@accountsPayable | yes | reports.view |
| GET | `/reports/finance/accounts-receivable` | reports.finance.accounts-receivable | ComprehensiveReportController@accountsReceivable | yes | reports.view |
| GET | `/reports/finance/balance-sheet` | reports.finance.balance-sheet | ComprehensiveReportController@balanceSheet | yes | reports.view |
| GET | `/reports/finance/cash-flow` | reports.finance.cash-flow | ComprehensiveReportController@cashFlow | yes | reports.view |
| GET | `/reports/finance/expense-report` | reports.finance.expense-report | ComprehensiveReportController@expenseReport | yes | reports.view |
| GET | `/reports/finance/financial-summary` | reports.finance.financial-summary | ComprehensiveReportController@financialSummary | yes | reports.view |
| GET | `/reports/finance/income-statement` | reports.finance.income-statement | ComprehensiveReportController@incomeStatement | yes | reports.view |
| GET | `/reports/finance/project-profitability` | reports.finance.project-profitability | ComprehensiveReportController@projectProfitability | yes | reports.view |
| GET | `/reports/finance/trial-balance` | reports.finance.trial-balance | ComprehensiveReportController@trialBalance | yes | reports.view |
| GET | `/reports/hr/attendance` | reports.hr.attendance | ComprehensiveReportController@attendanceReport | yes | reports.view |
| GET | `/reports/hr/employee-summary` | reports.hr.employee-summary | ComprehensiveReportController@employeeSummary | yes | reports.view |
| GET | `/reports/hr/employee-summary/export` | reports.hr.employee-summary.export | ComprehensiveReportController@employeeSummaryExport | yes | reports.view |
| GET | `/reports/hr/leaves` | reports.hr.leaves | ComprehensiveReportController@leaveReport | yes | reports.view |
| GET | `/reports/hr/salary` | reports.hr.salary | ComprehensiveReportController@salaryReport | yes | reports.view, hr.salaries.view_all |
| GET | `/reports/inventory/asset-utilization` | reports.inventory.asset-utilization | ComprehensiveReportController@assetUtilization | yes | reports.view |
| GET | `/reports/inventory/summary` | reports.inventory.summary | ComprehensiveReportController@inventorySummary | yes | reports.view |
| GET | `/reports/projects/performance` | reports.projects.performance | ComprehensiveReportController@projectPerformance | yes | reports.view |
| GET | `/reports/projects/tasks` | reports.projects.tasks | ComprehensiveReportController@taskReport | yes | reports.view |

## site (22)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/site/article-leads` | site.article-leads.index | ArticleLeadController@index | yes | site.article_leads.view |
| DELETE | `/site/article-leads/{lead}` | site.article-leads.destroy | ArticleLeadController@destroy | yes | site.article_leads.delete |
| GET | `/site/blog-settings` | site.blog-settings.edit | BlogSectionSettingController@edit | yes | site.blog_settings.edit |
| PUT | `/site/blog-settings` | site.blog-settings.update | BlogSectionSettingController@update | yes | site.blog_settings.edit |
| GET | `/site/contact-infos` | site.contact-infos.index | SiteContactInfoController@index | yes | site.contact_infos.view |
| POST | `/site/contact-infos` | site.contact-infos.store | SiteContactInfoController@store | yes | site.contact_infos.create |
| GET | `/site/contact-infos/create` | site.contact-infos.create | SiteContactInfoController@create | yes | site.contact_infos.create |
| PUT | `/site/contact-infos/{site_contact_info}` | site.contact-infos.update | SiteContactInfoController@update | yes | site.contact_infos.edit |
| DELETE | `/site/contact-infos/{site_contact_info}` | site.contact-infos.destroy | SiteContactInfoController@destroy | yes | site.contact_infos.delete |
| GET | `/site/contact-infos/{site_contact_info}/edit` | site.contact-infos.edit | SiteContactInfoController@edit | yes | site.contact_infos.edit |
| GET | `/site/resource-articles` | site.resource-articles.index | SiteResourceArticleController@index | yes | site.resource_articles.view |
| POST | `/site/resource-articles` | site.resource-articles.store | SiteResourceArticleController@store | yes | site.resource_articles.create |
| GET | `/site/resource-articles/create` | site.resource-articles.create | SiteResourceArticleController@create | yes | site.resource_articles.create |
| PUT | `/site/resource-articles/{article}` | site.resource-articles.update | SiteResourceArticleController@update | yes | site.resource_articles.edit |
| DELETE | `/site/resource-articles/{article}` | site.resource-articles.destroy | SiteResourceArticleController@destroy | yes | site.resource_articles.delete |
| GET | `/site/resource-articles/{article}/edit` | site.resource-articles.edit | SiteResourceArticleController@edit | yes | site.resource_articles.edit |
| GET | `/site/services` | site.services.index | SiteServiceController@index | yes | site.services.view |
| POST | `/site/services` | site.services.store | SiteServiceController@store | yes | site.services.create |
| GET | `/site/services/create` | site.services.create | SiteServiceController@create | yes | site.services.create |
| PUT | `/site/services/{service}` | site.services.update | SiteServiceController@update | yes | site.services.edit |
| DELETE | `/site/services/{service}` | site.services.destroy | SiteServiceController@destroy | yes | site.services.delete |
| GET | `/site/services/{service}/edit` | site.services.edit | SiteServiceController@edit | yes | site.services.edit |

## assets (18)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/assets` | assets.index | AssetController@index | yes | assets.main.view |
| POST | `/assets` | assets.store | AssetController@store | yes | assets.main.view, assets.main.create |
| GET | `/assets/create` | assets.create | AssetController@create | yes | assets.main.view, assets.main.create |
| POST | `/assets/depreciate` | assets.depreciate | AssetDepreciationController@run | yes | assets.main.view, assets.main.depreciate |
| GET | `/assets/export` | assets.export | SheetController@assetsExport | yes | assets.main.view |
| POST | `/assets/generate-serial` | assets.generate-serial | AssetController@generateSerial | yes | assets.main.view |
| POST | `/assets/generate-tag` | assets.generate-tag | AssetController@generateTag | yes | assets.main.view |
| POST | `/assets/import` | assets.import | SheetController@assetsImport | yes | assets.main.view, assets.main.create |
| GET | `/assets/template` | assets.template | SheetController@assetsTemplate | yes | assets.main.view, assets.main.create |
| GET | `/assets/{asset}` | assets.show | AssetController@show | yes | assets.main.view |
| PUT | `/assets/{asset}` | assets.update | AssetController@update | yes | assets.main.view, assets.main.edit |
| DELETE | `/assets/{asset}` | assets.destroy | AssetController@destroy | yes | assets.main.view, assets.main.delete |
| POST | `/assets/{asset}/additions` | assets.additions.store | AssetDepreciationController@addition | yes | assets.main.view, assets.main.depreciate |
| POST | `/assets/{asset}/assign` | assets.assign | AssetController@assign | yes | assets.main.view, assets.main.assign |
| PUT | `/assets/{asset}/depreciation` | assets.depreciation.update | AssetDepreciationController@update | yes | assets.main.view, assets.main.depreciate |
| GET | `/assets/{asset}/edit` | assets.edit | AssetController@edit | yes | assets.main.view, assets.main.edit |
| POST | `/assets/{asset}/transfer` | assets.transfer | AssetController@transfer | yes | assets.main.view, assets.main.assign |
| POST | `/assets/{asset}/unassign` | assets.unassign | AssetController@unassign | yes | assets.main.view, assets.main.assign |

## kpis (14)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/kpis` | kpis.index | KPIController@index | yes | kpis.view |
| POST | `/kpis` | kpis.store | KPIController@store | yes | kpis.view, kpis.create |
| GET | `/kpis/create` | kpis.create | KPIController@create | yes | kpis.view, kpis.create |
| GET | `/kpis/{kpi}` | kpis.show | KPIController@show | yes | kpis.view |
| PUT | `/kpis/{kpi}` | kpis.update | KPIController@update | yes | kpis.view, kpis.edit |
| DELETE | `/kpis/{kpi}` | kpis.destroy | KPIController@destroy | yes | kpis.view, kpis.delete |
| POST | `/kpis/{kpi}/calculate` | kpis.calculate | KPIController@calculate | yes | kpis.view, kpis.manage |
| GET | `/kpis/{kpi}/edit` | kpis.edit | KPIController@edit | yes | kpis.view, kpis.edit |
| POST | `/kpis/{kpi}/measurements` | kpis.measurements.store | KPIController@storeMeasurement | yes | kpis.view, kpis.manage |
| DELETE | `/kpis/{kpi}/measurements/{measurement}` | kpis.measurements.destroy | KPIController@destroyMeasurement | yes | kpis.view, kpis.manage |
| GET | `/kpis/{kpi}/report` | kpis.report | KPIController@report | yes | kpis.view |
| POST | `/kpis/{kpi}/tasks` | kpis.tasks.store | KPIController@addTask | yes | kpis.view, kpis.manage |
| PUT | `/kpis/{kpi}/tasks/{kpiTask}` | kpis.tasks.update | KPIController@updateTask | yes | kpis.view, kpis.manage |
| DELETE | `/kpis/{kpi}/tasks/{kpiTask}` | kpis.tasks.destroy | KPIController@removeTask | yes | kpis.view, kpis.manage |

## qr (14)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/qr` | qr.index | QrCodeController@index | yes | qr.view |
| POST | `/qr` | qr.store | QrCodeController@store | yes | qr.view, qr.create |
| POST | `/qr/cleanup` | qr.cleanup | QrCodeController@cleanup | yes | qr.view, qr.delete |
| GET | `/qr/create` | qr.create | QrCodeController@create | yes | qr.view, qr.create |
| GET | `/qr/export` | qr.export | QrCodeController@exportPdf | yes | qr.view, qr.export |
| GET | `/qr/statistics` | qr.statistics | QrCodeController@statistics | yes | qr.view |
| GET | `/qr/{qr}` | qr.show | QrCodeController@show | yes | qr.view |
| PUT | `/qr/{qr}` | qr.update | QrCodeController@update | yes | qr.view, qr.edit |
| DELETE | `/qr/{qr}` | qr.destroy | QrCodeController@destroy | yes | qr.view, qr.delete |
| GET | `/qr/{qr}/download` | qr.download | QrCodeController@download | yes | qr.view |
| GET | `/qr/{qr}/edit` | qr.edit | QrCodeController@edit | yes | qr.view, qr.edit |
| POST | `/qr/{qr}/meeting` | qr.meeting.store | QrCodeController@storeMeeting | yes | qr.view |
| GET | `/qr/{qr}/scan` | qr.scan.public | QrCodeController@scan | no |  |
| POST | `/qr/{qr}/toggle-status` | qr.toggle-status | QrCodeController@toggleStatus | yes | qr.view, qr.edit |

## user (12)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/user/confirm-password` | password.confirm | ConfirmablePasswordController@show | yes |  |
| POST | `/user/confirm-password` | password.confirm.store | ConfirmablePasswordController@store | yes |  |
| GET | `/user/confirmed-password-status` | password.confirmation | ConfirmedPasswordStatusController@show | yes |  |
| POST | `/user/confirmed-two-factor-authentication` | two-factor.confirm | ConfirmedTwoFactorAuthenticationController@store | yes |  |
| PUT | `/user/password` | user-password.update | PasswordController@update | yes |  |
| POST | `/user/two-factor-authentication` | two-factor.enable | TwoFactorAuthenticationController@store | yes |  |
| DELETE | `/user/two-factor-authentication` | two-factor.disable | TwoFactorAuthenticationController@destroy | yes |  |
| GET | `/user/two-factor-qr-code` | two-factor.qr-code | TwoFactorQrCodeController@show | yes |  |
| GET | `/user/two-factor-recovery-codes` | two-factor.recovery-codes | RecoveryCodeController@index | yes |  |
| POST | `/user/two-factor-recovery-codes` | two-factor.regenerate-recovery-codes | RecoveryCodeController@store | yes |  |
| GET | `/user/two-factor-secret-key` | two-factor.secret-key | TwoFactorSecretKeyController@show | yes |  |
| GET | `/user/{id}` | user.show | UserController@show | yes | users.view |

## roles (11)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/roles` | roles.index | RoleController@index | yes | settings.roles.view |
| POST | `/roles` | roles.store | RoleController@store | yes | settings.roles.view, settings.roles.manage |
| GET | `/roles/create` | roles.create | RoleController@create | yes | settings.roles.view |
| GET, POST, PUT, PATCH, DELETE, OPTIONS | `/roles/dashboard` | roles.dashboard | RedirectController | yes | settings.roles.view |
| GET | `/roles/{role}` | roles.show | RoleController@show | yes | settings.roles.view |
| PUT | `/roles/{role}` | roles.update | RoleController@update | yes | settings.roles.view, settings.roles.manage |
| DELETE | `/roles/{role}` | roles.destroy | RoleController@destroy | yes | settings.roles.view, settings.roles.manage |
| POST | `/roles/{role}/assign-user` | roles.assign-user | RoleController@assignToUser | yes | settings.roles.view, settings.roles.edit |
| POST | `/roles/{role}/duplicate` | roles.duplicate | RoleController@duplicate | yes | settings.roles.view, settings.roles.manage |
| GET | `/roles/{role}/edit` | roles.edit | RoleController@edit | yes | settings.roles.view |
| POST | `/roles/{role}/remove-user` | roles.remove-user | RoleController@removeFromUser | yes | settings.roles.view, settings.roles.edit |

## tickets (11)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/tickets` | tickets.index | TicketController@index | yes | tickets.view |
| POST | `/tickets` | tickets.store | TicketController@store | yes | tickets.view, tickets.create |
| GET | `/tickets/create` | tickets.create | TicketController@create | yes | tickets.view, tickets.create |
| GET | `/tickets/export` | tickets.export | TicketController@export | yes | tickets.view, tickets.export |
| GET | `/tickets/{ticket}` | tickets.show | TicketController@show | yes | tickets.view |
| PUT | `/tickets/{ticket}` | tickets.update | TicketController@update | yes | tickets.view, tickets.edit |
| DELETE | `/tickets/{ticket}` | tickets.destroy | TicketController@destroy | yes | tickets.view, tickets.delete |
| PATCH | `/tickets/{ticket}/assign` | tickets.assign | TicketController@assign | yes | tickets.view, tickets.edit |
| GET | `/tickets/{ticket}/edit` | tickets.edit | TicketController@edit | yes | tickets.view, tickets.edit |
| POST | `/tickets/{ticket}/reply` | tickets.reply | TicketController@reply | yes | tickets.view, tickets.edit |
| PATCH | `/tickets/{ticket}/status` | tickets.update-status | TicketController@updateStatus | yes | tickets.view, tickets.edit |

## branches (8)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/branches` | branches.index | BranchController@index | yes | branches.view |
| POST | `/branches` | branches.store | BranchController@store | yes | branches.view |
| GET | `/branches/create` | branches.create | BranchController@create | yes | branches.view |
| GET | `/branches/export` | branches.export | BranchController@export | yes | branches.export |
| GET | `/branches/{branch}` | branches.show | BranchController@show | yes | branches.view |
| PUT, PATCH | `/branches/{branch}` | branches.update | BranchController@update | yes | branches.view |
| DELETE | `/branches/{branch}` | branches.destroy | BranchController@destroy | yes | branches.view |
| GET | `/branches/{branch}/edit` | branches.edit | BranchController@edit | yes | branches.view |

## crm (8)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/crm/dashboard` | crm.dashboard | CrmDashboardController@index | yes | crm.deals.view |
| GET | `/crm/deals` | crm.deals.index | DealController@index | yes | crm.deals.view |
| POST | `/crm/deals` | crm.deals.store | DealController@store | yes | crm.deals.view, crm.deals.create |
| GET | `/crm/deals/create` | crm.deals.create | DealController@create | yes | crm.deals.view, crm.deals.create |
| GET | `/crm/deals/{deal}` | crm.deals.show | DealController@show | yes | crm.deals.view |
| PUT | `/crm/deals/{deal}` | crm.deals.update | DealController@update | yes | crm.deals.view, crm.deals.edit |
| DELETE | `/crm/deals/{deal}` | crm.deals.destroy | DealController@destroy | yes | crm.deals.view, crm.deals.delete |
| GET | `/crm/deals/{deal}/edit` | crm.deals.edit | DealController@edit | yes | crm.deals.view, crm.deals.edit |

## observability (7)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/observability` | observability.dashboard | ObservabilityController@dashboard | yes | audit_logs.view |
| GET | `/observability/alerts` | observability.alerts | ObservabilityController@alerts | yes | audit_logs.view |
| POST | `/observability/alerts/{alert}/acknowledge` | observability.alerts.acknowledge | ObservabilityController@acknowledgeAlert | yes | audit_logs.view |
| GET | `/observability/api/dashboard` | observability.api.dashboard | ObservabilityController@apiDashboard | yes | audit_logs.view |
| GET | `/observability/errors` | observability.errors | ObservabilityController@errors | yes | audit_logs.view |
| GET | `/observability/errors/{error}` | observability.errors.show | ObservabilityController@showError | yes | audit_logs.view |
| POST | `/observability/errors/{error}/resolve` | observability.errors.resolve | ObservabilityController@resolveError | yes | audit_logs.view |

## permissions (7)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET, POST, PUT, PATCH, DELETE, OPTIONS | `/permissions` | permissions.index | RedirectController | yes | settings.permissions.view |
| POST | `/permissions` | permissions.store | PermissionController@store | yes | settings.permissions.view, settings.permissions.manage |
| GET, POST, PUT, PATCH, DELETE, OPTIONS | `/permissions/dashboard` | permissions.dashboard | RedirectController | yes | settings.permissions.view |
| GET, POST, PUT, PATCH, DELETE, OPTIONS | `/permissions/matrix` | permissions.matrix | RedirectController | yes | settings.permissions.view |
| POST | `/permissions/matrix/toggle` | permissions.matrix.toggle | PermissionController@toggleRolePermission | yes | settings.permissions.view, settings.permissions.manage |
| PUT | `/permissions/{permission}` | permissions.update | PermissionController@update | yes | settings.permissions.view, settings.permissions.manage |
| DELETE | `/permissions/{permission}` | permissions.destroy | PermissionController@destroy | yes | settings.permissions.view, settings.permissions.manage |

## calendar (6)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/calendar` | calendar.index | CalendarController@index | yes | calendar.view |
| POST | `/calendar` | calendar.store | CalendarController@store | yes | calendar.view, calendar.create |
| GET | `/calendar/events` | calendar.events | CalendarController@getEvents | yes | calendar.view |
| POST | `/calendar/track` | calendar.track | CalendarController@track | yes | calendar.view |
| PUT, PATCH | `/calendar/{calendarEvent}` | calendar.update | CalendarController@update | yes | calendar.view, calendar.edit |
| DELETE | `/calendar/{calendarEvent}` | calendar.destroy | CalendarController@destroy | yes | calendar.view, calendar.delete |

## user-profile (6)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| PUT | `/user-profile/basic` | user-profile.update-basic | UserProfileController@updateBasic | yes |  |
| PATCH | `/user-profile/notification-preferences` | user-profile.update-notification-preferences | UserProfileController@updateNotificationPreferences | yes |  |
| GET | `/user-profile/push/status` | user-profile.push.status | WebPushSubscriptionController@status | yes |  |
| POST | `/user-profile/push/subscribe` | user-profile.push.subscribe | WebPushSubscriptionController@subscribe | yes |  |
| POST | `/user-profile/push/test` | user-profile.push.test | WebPushSubscriptionController@sendTest | yes |  |
| POST | `/user-profile/push/unsubscribe` | user-profile.push.unsubscribe | WebPushSubscriptionController@unsubscribe | yes |  |

## autonomous-system (5)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/autonomous-system` | autonomous-system.index | AutonomousSystemController@index | yes | settings.ai_brain.view |
| POST | `/autonomous-system/alerts/{alert}/resolve` | autonomous-system.resolve | AutonomousSystemController@resolveAlert | yes | settings.ai_brain.view |
| POST | `/autonomous-system/report-frontend-error` | autonomous-system.report-frontend-error | AutonomousSystemController@reportFrontendError | yes |  |
| POST | `/autonomous-system/run` | autonomous-system.run | AutonomousSystemController@runNow | yes | settings.ai_brain.view |
| POST | `/autonomous-system/sync-client-logs` | autonomous-system.sync-client-logs | AutonomousSystemController@syncClientLogs | yes |  |

## notifications (5)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/notifications` | notifications.index | NotificationController@index | no |  |
| GET | `/notifications/history` | notifications.history | NotificationController@history | no |  |
| POST | `/notifications/read-all` | notifications.read-all | NotificationController@markAllRead | yes | notifications.view |
| DELETE | `/notifications/{id}` | notifications.destroy | NotificationController@destroy | yes | notifications.view |
| POST | `/notifications/{id}/read` | notifications.read | NotificationController@markRead | yes | notifications.view |

## ai-erp-brain (4)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/ai-erp-brain` | ai-erp-brain.index | AiErpBrainController@index | yes | settings.ai_brain.view |
| GET | `/ai-erp-brain/alerts` | ai-erp-brain.alerts | AiErpBrainController@alerts | yes | settings.ai_brain.view |
| POST | `/ai-erp-brain/alerts/{alert}/resolve` | ai-erp-brain.alerts.resolve | AiErpBrainController@resolve | yes | settings.ai_brain.view |
| POST | `/ai-erp-brain/run` | ai-erp-brain.run | AiErpBrainController@runNow | yes | settings.ai_brain.view |

## health (3)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/health` | health | HealthCheckController@index | no |  |
| GET | `/health/cache` | health.cache | HealthCheckController@cache | no |  |
| GET | `/health/db` | health.db | HealthCheckController@db | no |  |

## locations (3)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/locations` | public.locations.index | PublicLocationController@index | no |  |
| GET | `/locations/{locationSlug}/{serviceSlug}` | public.locations.service | PublicLocationController@showService | no |  |
| GET | `/locations/{slug}` | public.locations.show | PublicLocationController@show | no |  |

## resources (3)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/resources` | public.resources.index | PublicResourceArticleController@index | no |  |
| GET | `/resources/{slug}` | public.resources.show | PublicResourceArticleController@show | no |  |
| POST | `/resources/{slug}/register` | public.resources.register | ArticleLeadController@store | no |  |

## account (2)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/account/security` | account.security | AccountSecurityController@index | yes |  |
| GET | `/account/settings` | account.settings | AccountSettingsController@index | yes |  |

## dashboard (2)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/dashboard` | dashboard | DashboardController@index | yes | dashboard.view |
| GET | `/dashboard/updates` | dashboard.updates | DashboardController@updates | yes | dashboard.view |

## errors (2)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/errors/offline` | errors.offline | Closure | no |  |
| GET | `/errors/unified` | errors.unified | Closure | no |  |

## forgot-password (2)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/forgot-password` | password.request | Closure | yes |  |
| POST | `/forgot-password` | password.email | ForgotPasswordAdminRequestController@store | yes |  |

## login (2)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/login` | login | Closure | yes |  |
| POST | `/login` |  | AuthenticatedSessionController@store | yes |  |

## logout (2)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| POST | `/logout` | logout | Closure | no |  |
| GET | `/logout` |  | Closure | no |  |

## ping (2)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/ping` | ping | Closure | no |  |
| HEAD | `/ping` |  | Closure | no |  |

## register (2)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/register` | register | Closure | yes |  |
| POST | `/register` |  | Closure | yes |  |

## reset-password (2)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| POST | `/reset-password` | password.update | NewPasswordController@store | yes |  |
| GET | `/reset-password/{token}` | password.reset | Closure | yes |  |

## services (2)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/services` | public.services.index | PublicSiteServiceController@index | no |  |
| GET | `/services/{slug}` | public.services.show | PublicSiteServiceController@show | no |  |

## storage (2)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/storage/{path}` | storage.local | Closure | no |  |
| PUT | `/storage/{path}` | storage.local.upload | Closure | no |  |

## two-factor-challenge (2)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/two-factor-challenge` | two-factor.login | TwoFactorAuthenticatedSessionController@create | yes |  |
| POST | `/two-factor-challenge` | two-factor.login.store | TwoFactorAuthenticatedSessionController@store | yes |  |

## user-access (2)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| PUT | `/user-access/{user}` | user-access.update | UserAccessController@update | yes | settings.roles.view, settings.roles.edit |
| GET | `/user-access/{user}/edit` | user-access.edit | UserAccessController@edit | yes | settings.roles.view |

## / (1)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/` | landing | Closure | no |  |

## audit-logs (1)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/audit-logs` | audit-logs.index | AuditLogController@index | yes | audit_logs.view |

## branding (1)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/branding/manifest.webmanifest` | branding.manifest | BrandingWebManifestController | no |  |

## broadcasting (1)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET, POST, HEAD | `/broadcasting/auth` |  | BroadcastController@authenticate | no |  |

## clients (1)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/clients/{path?}` |  | Closure | yes |  |

## contact (1)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET, POST, PUT, PATCH, DELETE, OPTIONS | `/contact` | contact.index | RedirectController | yes |  |

## exports (1)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/exports/download/{token}` | exports.download | ExportDownloadController@__invoke | no |  |

## frontend-test (1)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/frontend-test` | frontend-test | Closure | no |  |

## ok (1)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/ok` | ok | Closure | no |  |

## pages (1)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/pages/user-profile/{tab}` | pages.user-profile.tab | UserProfileController@show | yes |  |

## robots.txt (1)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/robots.txt` | robots | RobotsTxtController@__invoke | no |  |

## sanctum (1)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/sanctum/csrf-cookie` | sanctum.csrf-cookie | CsrfCookieController@show | no |  |

## signed (1)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/signed/project-attachments/{attachment}` | signed.project.attachment | SignedProjectAttachmentController@show | no |  |

## sitemap.xml (1)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/sitemap.xml` | sitemap | SitemapController@__invoke | no |  |

## system-log (1)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/system-log` | system-log.index | SystemLogController@index | yes | audit_logs.view |

## unauthorized (1)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/unauthorized` | unauthorized | Closure | yes |  |

## up (1)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/up` |  | Closure | no |  |

## user-invites (1)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| POST | `/user-invites` | user-invites.store | UserInviteController@store | yes | settings.roles.edit |

## {fallbackPlaceholder} (1)

| Method | URL | Name | Handler | Signed in | Permission |
|---|---|---|---|---|---|
| GET | `/{fallbackPlaceholder}` |  | Closure | no |  |
