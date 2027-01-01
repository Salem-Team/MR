import { ApiAuthController, ApiSessionsController } from './modules/api/auth.controller';
import { ApiBranchController, ApiClientsController, ApiContractsController, ApiEmployeesController, ApiProjectsController, ApiTasksController, SignedFilesController } from './modules/api/records.controller';
import { ApiCrmController, ApiHealthController, ApiSyncController, BroadcastingController } from './modules/api/system.controller';
import { Tokens } from './modules/api/tokens.service';
import { Module } from '@nestjs/common';
import { SystemSettingsController } from './modules/system/settings.controller';
import { Restore } from './modules/system/restore.service';
import { PdfPrinter } from './common/pdf';
import { PrintParts } from './common/print';
import { ClientDocumentsController } from './modules/clients/client-documents.controller';
import { ClientRemoval } from './modules/clients/client-removal.service';
import { JourneyCompletion } from './modules/clients/journey-completion.service';
import { APP_FILTER, APP_GUARD, APP_INTERCEPTOR, APP_PIPE } from '@nestjs/core';
import { map } from 'rxjs';
import { AuthGuard } from './auth/auth.guard';
import { RateLimiter } from './auth/rate-limiter';
import { UserPageController } from './modules/hr/user-page.controller';
import { DoorsController } from './modules/system/doors.controller';
import { OldAddressesController } from './modules/system/old-addresses.controller';
import { PasswordController } from './auth/password.controller';
import { PanelController } from './modules/platform/panel.controller';
import { Provisioner } from './modules/platform/provisioner';
import { Registry } from './tenancy/registry';
import { ClosedPages } from './web/closed';
import { SignInController } from './auth/sign-in.controller';
import { SignInService } from './auth/sign-in.service';
import { UsersService } from './auth/users.service';
import { ActivityService } from './common/activity.service';
import { ErrorFilter } from './common/error.filter';
import { serialize } from './common/serialize';
import { LaravelValidationPipe } from './common/validation';
import { ENV, loadEnv } from './config/env';
import { Stores } from './laravel/stores';
import { HealthController, ProbesController } from './health/health.controller';
import { AccountController } from './modules/account/account.controller';
import { ProfileTabs } from './modules/account/profile.service';
import { ErrorPagesController, ObservabilityController } from './modules/system/observability.controller';
import { NotificationsService } from './common/notifications.service';
import { BranchScreensController } from './modules/branches/branch-screens.controller';
import { BranchesController } from './modules/branches/branches.controller';
import { BranchesService } from './modules/branches/branches.service';
import { ClientActionsController } from './modules/clients/client-actions.controller';
import { ClientBoqController } from './modules/clients/client-boq.controller';
import { ClientFile } from './modules/clients/client-file.service';
import { ClientFormReader, PortalAccounts } from './modules/clients/client-form.service';
import { ClientLists } from './modules/clients/client-lists.service';
import { ClientScope } from './modules/clients/client-scope';
import { ClientsImportController } from './modules/imports/clients-import.controller';
import { EmployeesImportController } from './modules/imports/employees-import.controller';
import { ProjectsImportController } from './modules/imports/projects-import.controller';
import { ClientsController } from './modules/clients/clients.controller';
import { DocumentRules } from './modules/clients/documents';
import { InspectionCard } from './modules/clients/inspection-card.service';
import { JourneyService } from './modules/clients/journey.service';
import { JourneyView } from './modules/clients/journey-view.service';
import { ClientRecords } from './modules/clients/records.service';
import { StageEditor } from './modules/clients/stage-editor.service';
import { StagesService } from './modules/clients/stages.service';
import { WorkflowStagesController } from './modules/clients/workflow-stages.controller';
import { CrmDashboardController } from './modules/crm/dashboard.controller';
import { DealsController } from './modules/crm/deals.controller';
import { ClientForms } from './modules/crm/forms';
import { CrmFormsController } from './modules/crm/forms.controller';
import { LeadStatusesController } from './modules/crm/lead-statuses.controller';
import { LeadStatusesService } from './modules/crm/lead-statuses.service';
import { CrmOptionsController } from './modules/crm/options.controller';
import { CrmTeamsController } from './modules/crm/teams.controller';
import { DepartmentsController } from './modules/hr/departments.controller';
import { EmployeeFormReader } from './modules/hr/employee-form';
import { EmployeeDocumentsController } from './modules/hr/employee-documents.controller';
import { EmployeesController } from './modules/hr/employees.controller';
import { EmployeesService } from './modules/hr/employees.service';
import { Attachments } from './modules/hr/attachments.service';
import { PayrollService } from './modules/hr/payroll.service';
import { AttendanceController } from './modules/hr/attendance.controller';
import { AttendanceService } from './modules/hr/attendance.service';
import { HrService } from './modules/hr/hr.service';
import { LeavesController } from './modules/hr/leaves.controller';
import { LeavesService } from './modules/hr/leaves.service';
import { OvertimeController } from './modules/hr/overtime.controller';
import { PermissionRequestsController, PermissionRequestTypesController } from './modules/hr/permission-requests.controller';
import { SalariesController } from './modules/hr/salaries.controller';
import { SalaryAdjustmentsController } from './modules/hr/salary-adjustments.controller';
import { AppreciationsController } from './modules/hr/appreciations.controller';
import { AwardTypesController } from './modules/hr/award-types.controller';
import { DesignationsController } from './modules/hr/designations.controller';
import { LeaveTypesController } from './modules/hr/leave-types.controller';
import { InsuranceController } from './modules/hr/insurance.controller';
import { PayrollSchemaController } from './modules/hr/payroll-schema.controller';
import { PenaltiesController } from './modules/hr/penalties.controller';
import { RecruitmentController } from './modules/hr/recruitment.controller';
import { TrainingController } from './modules/hr/training.controller';
import { HrReportsController } from './modules/hr/hr-reports.controller';
import { HrSettingsController } from './modules/hr/settings.controller';
import { HrDashboardController } from './modules/hr/dashboard.controller';
import { HrLists } from './modules/hr/hr-lists.service';
import { SalaryAdvancesController } from './modules/hr/salary-advances.controller';
import { SalaryBooksService } from './modules/hr/salary-books.service';
import { HrFilesController } from './modules/hr/files.controller';
import { HrLanguageController } from './modules/hr/language.controller';
import { ShiftsController } from './modules/hr/shifts.controller';
import { ShortLeavesController } from './modules/hr/short-leaves.controller';
import { FinanceSettingsController } from './modules/finance/settings.controller';
import { ModulePages } from './modules/system/module-pages.service';
import { WorkSites, WorkSitesController } from './modules/hr/work-sites.controller';
import { StatementController } from './modules/hr/statement.controller';
import { FinanceScope } from './modules/finance/finance-scope';
import { FinanceLists } from './modules/finance/lists';
import { FinanceReportsController } from './modules/finance/reports.controller';
import { AccountsController } from './modules/finance/accounts.controller';
import { BankAccountsController } from './modules/finance/bank-accounts.controller';
import { BudgetsController } from './modules/finance/budgets.controller';
import { ExpensesController } from './modules/finance/expenses.controller';
import { InvoicesController } from './modules/finance/invoices.controller';
import { PaperPostings } from './modules/finance/paper-postings.service';
import { PapersService } from './modules/finance/papers.service';
import { PaymentsController } from './modules/finance/payments.controller';
import { AiCfoController } from './modules/finance/ai-cfo.controller';
import { ClientFileInvoicesController } from './modules/finance/client-file-invoices.controller';
import { ClientFilesController } from './modules/finance/client-files.controller';
import { ClientFilesService } from './modules/finance/client-files.service';
import { CreditNotesController } from './modules/finance/credit-notes.controller';
import { GovernmentInvoicesController } from './modules/finance/government-invoices.controller';
import { PettyCashController } from './modules/finance/petty-cash.controller';
import { PettyCashService } from './modules/finance/petty-cash.service';
import { PriceQuotesController } from './modules/finance/price-quotes.controller';
import { ReconciliationsController } from './modules/finance/reconciliations.controller';
import { WorkflowQueueController } from './modules/finance/workflow-queue.controller';
import { BankInstrumentsController } from './modules/finance/bank-instruments.controller';
import { BankPapers } from './modules/finance/bank-papers.service';
import { ChequesController } from './modules/finance/cheques.controller';
import { ClaimsController } from './modules/finance/claims.controller';
import { ClaimsService } from './modules/finance/claims.service';
import { LiabilitiesController } from './modules/finance/liabilities.controller';
import { SupplierPapers } from './modules/finance/supplier-papers.service';
import { SuppliersController } from './modules/finance/suppliers.controller';
import { VoucherService } from './modules/finance/voucher.service';
import { VouchersController } from './modules/finance/vouchers.controller';
import { TreasuryController } from './modules/finance/treasury.controller';
import { CostCentersController } from './modules/finance/cost-centers.controller';
import { EntriesController } from './modules/finance/entries.controller';
import { PeriodsController } from './modules/finance/periods.controller';
import { YearClose } from './modules/finance/year-close.service';
import { ChartService } from './modules/finance/chart.service';
import { LedgerService } from './modules/finance/ledger.service';
import { StockPostings } from './modules/finance/stock-postings.service';
import { CountsController } from './modules/inventory/counts.controller';
import { DamageController } from './modules/inventory/damage.controller';
import { ItemsController } from './modules/inventory/items.controller';
import { Lookups } from './modules/inventory/lookups';
import { MovementsController } from './modules/inventory/movements.controller';
import { InventoryReportsController } from './modules/inventory/reports.controller';
import { ReturnsController } from './modules/inventory/returns.controller';
import { StockService } from './modules/inventory/stock.service';
import { SupplyController } from './modules/inventory/supply.controller';
import { WarehousesController } from './modules/inventory/warehouses.controller';
import { PermissionsController } from './modules/roles/permissions.controller';
import { RolesController } from './modules/roles/roles.controller';
import { RolesService } from './modules/roles/roles.service';
import { HrUserAccessController, UserAccessController } from './modules/roles/user-access.controller';
import { Databases, TenantPrisma } from './prisma/databases';
import { Tenancy } from './tenancy/tenancy';
import { SharedProps } from './web/shared-props';
import { ShellService } from './web/shell';
import { WebService } from './web/web.service';
import { ProjectCosts } from './modules/work/project-costs.service';
import { ProjectFile } from './modules/work/project-file.service';
import { ProjectManagementController } from './modules/work/project-management.controller';
import { ProjectSettings } from './modules/work/project-settings.service';
import { ContractDocumentsController } from './modules/work/contract-documents.controller';
import { ContractsController } from './modules/work/contracts.controller';
import { Contracts } from './modules/work/contracts.service';
import { ProjectsController } from './modules/work/projects.controller';
import { Projects } from './modules/work/projects.service';
import { TaskPartsController } from './modules/work/task-parts.controller';
import { TaskActionsController, TasksController } from './modules/work/tasks.controller';
import { RoadmapsController } from './modules/work/roadmaps.controller';
import { Roadmaps } from './modules/work/roadmaps.service';
import { TimesheetsController } from './modules/work/timesheets.controller';
import { Tasks } from './modules/work/tasks.service';
import { ArticlesController } from './modules/site/articles.controller';
import { ContactInfosController } from './modules/site/contact-infos.controller';
import { LandingAboutController } from './modules/site/landing-about.controller';
import { LandingStatsController } from './modules/site/landing-stats.controller';
import { LandingController } from './modules/site/landing.controller';
import { AssetsController } from './modules/assets/assets.controller';
import { SupplyOrders } from './modules/inventory/supply-orders.service';
import { Studies } from './modules/technical-office/studies.service';
import { TechnicalOfficeController } from './modules/technical-office/technical-office.controller';
import { TrashController } from './modules/system/trash.controller';
import { LogsController } from './modules/system/logs.controller';
import { CalendarController } from './modules/calendar/calendar.controller';
import { CalendarService } from './modules/calendar/calendar.service';
import { EventForms } from './modules/calendar/event-forms.service';
import { QrController, QrScanController } from './modules/qr/qr.controller';
import { QrImages } from './modules/qr/qr-images.service';
import { Broadcasts } from './common/broadcasts';
import { PrivateFiles, PublicFiles } from './common/public-files';
import { ProjectAttachments } from './modules/work/project-attachments.service';
import { ProjectChatController } from './modules/work/project-chat.controller';
import { Mailer } from './common/mailer';
import { PrintedPapers } from './modules/finance/printed-papers.service';
import { ClientPapers } from './modules/clients/client-papers.service';
import { OfferSending } from './modules/clients/offer-sending.service';
import { ContractPapers } from './modules/work/contract-paper.service';
import { ContractForms } from './modules/work/contract-form.service';
import { ProjectForms } from './modules/work/project-form.service';
import { CustodiesController } from './modules/finance/custodies.controller';
import { CustodiesService } from './modules/finance/custodies.service';
import { KpiValues } from './modules/kpis/kpi-values.service';
import { KpisController } from './modules/kpis/kpis.controller';
import { NotificationsController } from './modules/support/notifications.controller';
import { TicketsController } from './modules/support/tickets.controller';
import { PublicController } from './modules/site/public.controller';
import { PublicFormsController, WebsiteLeads } from './modules/site/public-forms.controller';
import { Boards } from './modules/dashboard/boards.service';
import { DashboardController } from './modules/dashboard/dashboard.controller';
import { Exports } from './common/exports.service';
import { Imports } from './common/imports.service';
import { StockSheets } from './modules/inventory/stock-sheets.service';
import { AccountsImport } from './modules/finance/accounts-import.service';
import { FinanceSheets } from './modules/finance/finance-sheets.service';
import { ExportDownloadController, ListExportsController } from './modules/exports/lists.controller';
import { ReportsController } from './modules/reports/reports.controller';
import { SeoService } from './modules/site/seo';
import { SiteServicesController } from './modules/site/site-services.controller';
import { SiteContent } from './modules/site/site';
import { CalendarNews } from './common/calendar-news';
import { Push } from './common/push';
import { SystemAlerts } from './common/system-alerts';
import { Backup } from './jobs/backup.service';
import { Brain } from './jobs/brain.service';
import { Jobs } from './jobs/jobs.service';
import { Reminders } from './jobs/reminders.service';
import { ByHand } from './jobs/by-hand.service';
import { Upkeep } from './jobs/upkeep.service';

@Module({
  controllers: [PanelController, DoorsController, ApiBranchController, ApiClientsController, ApiContractsController, ApiEmployeesController, ApiProjectsController, ApiTasksController, SignedFilesController, ApiAuthController, ApiSessionsController, BroadcastingController, ApiCrmController, ApiHealthController, ApiSyncController, ClientsImportController, EmployeesImportController, ProjectsImportController, ListExportsController, ExportDownloadController, HealthController, ProbesController, AccountController, ObservabilityController, ErrorPagesController, SignInController, PasswordController, UserPageController, OldAddressesController, RolesController, PermissionsController, UserAccessController, HrUserAccessController, HrFilesController, HrLanguageController, BranchesController, BranchScreensController, DepartmentsController, EmployeesController, EmployeeDocumentsController, StatementController, AttendanceController, ShiftsController, WorkSitesController, LeavesController, OvertimeController, PermissionRequestsController, PermissionRequestTypesController, ShortLeavesController, SalariesController, SalaryAdjustmentsController, SalaryAdvancesController,
    AppreciationsController, AwardTypesController, DesignationsController, LeaveTypesController, InsuranceController, PayrollSchemaController, PenaltiesController, RecruitmentController, TrainingController, HrReportsController, HrSettingsController, HrDashboardController,
    CrmOptionsController, CrmTeamsController, LeadStatusesController, CrmFormsController, DealsController, CrmDashboardController, WorkflowStagesController, ClientActionsController, ClientDocumentsController, ClientsController, ClientBoqController,
    InventoryReportsController, ItemsController, MovementsController, DamageController, WarehousesController, CountsController, ReturnsController, SupplyController,
    FinanceSettingsController, FinanceReportsController, AccountsController, EntriesController, PeriodsController, CostCentersController, BudgetsController, InvoicesController, PaymentsController, ExpensesController, BankAccountsController, TreasuryController, BankInstrumentsController, ChequesController, ClaimsController, LiabilitiesController, SuppliersController, VouchersController,
    ProjectManagementController, ContractDocumentsController, ContractsController, ProjectsController, ProjectChatController, TasksController, TaskActionsController, TaskPartsController, RoadmapsController, TimesheetsController,
    ContactInfosController, SiteServicesController, ArticlesController, LandingController, LandingStatsController, LandingAboutController, PublicController, PublicFormsController,
    NotificationsController, TicketsController, KpisController, CustodiesController, CalendarController, QrController, QrScanController, AssetsController, LogsController, TrashController, SystemSettingsController, ReportsController, DashboardController, TechnicalOfficeController,
    AiCfoController, ClientFilesController, ClientFileInvoicesController, CreditNotesController, GovernmentInvoicesController, PettyCashController, PriceQuotesController, ReconciliationsController, WorkflowQueueController,
  ],
  providers: [Tokens, ProfileTabs, Boards, Push, SystemAlerts, Reminders, Upkeep, Backup, Brain, ByHand, Jobs,
    { provide: ENV, useFactory: loadEnv },
    Contracts, Projects, ProjectCosts, ProjectSettings, ProjectFile, ProjectForms, ContractForms, ContractPapers, ClientPapers, OfferSending, PrintedPapers, Mailer, ProjectAttachments, Broadcasts, Roadmaps, Tasks, SiteContent, SeoService, WebsiteLeads, KpiValues, CustodiesService, CalendarService, EventForms, QrImages, PublicFiles, PrivateFiles,
    Databases, Registry, ClosedPages, Provisioner, TenantPrisma, Attachments, Tenancy, RateLimiter, Stores, Exports, Imports, FinanceSheets, AccountsImport, StockSheets, UsersService, ActivityService, ShellService, SharedProps, WebService, SignInService, RolesService, BranchesService, NotificationsService, EmployeesService, EmployeeFormReader, PayrollService, HrService, HrLists, AttendanceService, LeavesService, SalaryBooksService, WorkSites, ModulePages,
    StagesService, ClientScope, ClientRecords, JourneyService, StageEditor, JourneyView, ClientLists, ClientFile, ClientFormReader, PortalAccounts, InspectionCard, JourneyCompletion, ClientRemoval, Restore, PdfPrinter, PrintParts, ClientForms, DocumentRules, LeadStatusesService,
    ChartService, LedgerService, StockPostings, StockService, SupplyOrders, Studies, Lookups, FinanceScope, FinanceLists, YearClose, PaperPostings, PapersService, BankPapers, ClaimsService, SupplierPapers, VoucherService, ClientFilesService, PettyCashService,
    { provide: APP_GUARD, useClass: AuthGuard },
    { provide: APP_PIPE, useClass: LaravelValidationPipe },
    { provide: APP_FILTER, useClass: ErrorFilter },
    { provide: APP_INTERCEPTOR, useValue: { intercept: (_: unknown, next: { handle(): import('rxjs').Observable<unknown> }) => next.handle().pipe(map(serialize)) } },
    { provide: APP_INTERCEPTOR, useClass: CalendarNews },
  ],
})
export class AppModule {}
