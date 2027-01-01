import { request as httpRequest } from 'node:http';
import { request as httpsRequest } from 'node:https';
import { join } from 'node:path';
import { Logger, NotFoundException } from '@nestjs/common';
import type { NextFunction, Request, Response } from 'express';
import { Company, RequestContext, runInContext } from '../common/context';
import { trail } from '../common/log';
import type { Env } from '../config/env';
import { Tenancy } from '../tenancy/tenancy';
import type { ClosedPages } from '../web/closed';
import type { WebService } from '../web/web.service';

/** Asked by whatever watches the server, without signing in. */
const PROBES = /^\/(nest\/health(\/ready)?|health(\/(db|cache))?|ok|ping)$/;

/** Routes NestJS owns. Everything else is still Laravel's. Add a route here only after its parity test passes. */
const MIGRATED: [methods: string[], path: RegExp][] = [
  [['GET', 'POST'], /^\/api\/v1\/branches$/],
  [['PUT', 'PATCH', 'DELETE'], /^\/api\/v1\/branches\/\d{1,18}$/],
  [['GET'], PROBES],
];

/** Screens, signed in by session cookie. */
/** Lists as files. These take `format` themselves: anywhere else a request with it is Laravel's. */
const FILES: [methods: string[], path: RegExp][] = [
  [['GET'], /^\/(branches|projects|leads|work\/(contracts|tasks|timesheet)|hr\/(shifts|leaves|designations|departments|employees|salaries(\/inventory)?)|finance\/invoices)\/export$/],
  [['GET'], /^\/finance\/((treasury|cheques|liabilities|suppliers(\/\d{1,18})?|facilities|guarantees|letters-of-credit|(client|subcontractor)-claims|budgets|chart-of-accounts|ai-cfo|reports\/(branches|analyses))\/export|progress-claims\/\d{1,18}\/print|chart-of-accounts\/log|reports\/export(-download)?\/[\w-]+)$/],
  [['POST'], /^\/finance\/reports\/export-queue\/[\w-]+$/],
  [['GET'], /^\/(tickets|qr|inventory\/reports|reports\/(hr\/employee-summary|custodies))\/export$/],
  [['GET'], /^\/leads\/\d{1,18}\/(export|boq\/(export|guide))$/],
  [['GET'], /^\/finance\/(invoices|credit-notes|price-quotes)\/\d{1,18}\/export$/],
  [['GET'], /^\/(finance\/(expenses|budgets|journal-entries|chart-of-accounts)|leads|hr\/employees)\/import\/template$/], [['GET'], /^\/projects\/import-template$/],
  [['GET'], /^\/(inventory\/(items|returns|warehouses(\/movements)?|supply\/suppliers)|assets|technical-office(\/(shortages|supply-orders|\d{1,18}))?)\/(export|template)$/],
  [['GET', 'POST'], /^\/hr\/attendance\/export$/], [['GET'], /^\/hr\/reports\/export$/], [['GET'], /^\/exports\/download\/[^/]+$/],
];
/** The API. These take a visitor without a token; the rest need one, in the header or in the browser's cookie, and a call signed in by session stays with Laravel. */
const OPEN_API: typeof MIGRATED = [
  [['POST'], /^\/api\/(v1\/)?auth\/(login|refresh|register|two-factor-challenge)$/], [['GET'], /^\/api\/(health|deployment\/manifest)$/], [['POST'], /^\/api\/internal\/sync$/],
];
const API: typeof MIGRATED = [
  [['POST'], /^\/api\/(v1\/)?auth\/logout$/], [['GET'], /^\/api\/(v1\/)?(auth\/user|crm\/(dashboard|statistics|recent-transactions|activity-timeline))$/], [['GET'], /^\/api\/health\/(detailed|metrics|system-status|api-health)$/],
  [['GET', 'POST'], /^\/api\/v1\/(clients|contracts|employees|projects|tasks)$/], [['GET', 'PUT', 'PATCH', 'DELETE'], /^\/api\/v1\/(clients|contracts|employees|projects|tasks)\/\d{1,18}$/],
  [['GET'], /^\/api\/v1\/(branches\/\d{1,18}|projects\/\d{1,18}\/attachments\/\d{1,18}\/download-url)$/], [['GET'], /^\/api\/v1\/auth\/sessions$/], [['DELETE'], /^\/api\/v1\/auth\/sessions\/\d{1,18}$/],
];
const SCREENS: [methods: string[], path: RegExp][] = [
  [['GET'], /^\/signed\/project-attachments\/\d{1,18}$/], [['GET', 'POST'], /^\/(login|register|logout|two-factor-challenge|forgot-password)$/], [['GET'], /^\/reset-password\/[^/]+$/], [['POST'], /^\/reset-password$/],
  // Trying a browser notification stays in Laravel, with the sending itself.
  [['GET'], /^\/(account\/(settings|security)|pages\/user-profile\/[^/]+|user-profile\/push\/status)$/], [['PUT'], /^\/user-profile\/basic$/], [['PATCH'], /^\/user-profile\/notification-preferences$/], [['POST'], /^\/user-profile\/push\/((un)?subscribe|test)$/],
  [['PUT'], /^\/user\/password$/], [['GET', 'POST'], /^\/user\/(confirm-password|two-factor-recovery-codes)$/], [['GET'], /^\/user\/(confirmed-password-status|two-factor-(qr-code|secret-key))$/],
  [['POST', 'DELETE'], /^\/user\/two-factor-authentication$/], [['POST'], /^\/(user\/confirmed-two-factor-authentication|user-invites)$/],
  // The two dashboards of the checking programs, and starting them, stay in Laravel.
  [['GET'], /^\/(observability(\/(api\/dashboard|errors(\/\d{1,18})?|alerts))?|ai-erp-brain(\/alerts)?|autonomous-system|broadcasting\/auth|unauthorized|errors\/(unified|offline))$/],
  [['POST'], /^\/(broadcasting\/auth|observability\/(errors\/\d{1,18}\/resolve|alerts\/\d{1,18}\/acknowledge)|(ai-erp-brain|autonomous-system)\/(run|alerts\/\d{1,18}\/resolve)|autonomous-system\/(report-frontend-error|sync-client-logs))$/],
  [['GET'], /^\/(branding\/manifest\.webmanifest|frontend-test|up|sanctum\/csrf-cookie)$/],
  [['GET', 'POST'], /^\/roles$/],
  [['GET'], /^\/roles\/(create|dashboard)$/],
  [['GET', 'PUT', 'DELETE'], /^\/roles\/\d{1,18}$/],
  [['GET'], /^\/roles\/\d{1,18}\/edit$/],
  [['POST'], /^\/roles\/\d{1,18}\/(duplicate|assign-user|remove-user)$/],
  [['GET'], /^\/user-access\/\d{1,18}\/edit$/],
  [['PUT'], /^\/user-access\/\d{1,18}$/],
  [['GET', 'POST'], /^\/permissions$/],
  [['GET'], /^\/permissions\/(dashboard|matrix)$/],
  [['POST'], /^\/permissions\/matrix\/toggle$/],
  [['PUT', 'DELETE'], /^\/permissions\/\d{1,18}$/],
  [['GET', 'POST'], /^\/(branches|hr\/departments|hr\/employees)$/],
  [['GET'], /^\/(branches|hr\/departments|hr\/employees)\/create$/],
  [['GET', 'PUT', 'PATCH', 'DELETE'], /^\/(branches|hr\/departments|hr\/employees)\/\d{1,18}$/],
  [['GET'], /^\/(branches|hr\/departments|hr\/employees)\/\d{1,18}\/edit$/],
  [['POST'], /^\/hr\/employees\/\d{1,18}\/(terminate|reactivate)$/],
  [['GET'], /^\/hr\/employees\/\d{1,18}\/(statement|documents\/\d{1,18}\/(view|download))$/], [['DELETE'], /^\/hr\/employees\/\d{1,18}\/documents\/\d{1,18}$/],
  // Sheets out, and the addresses no screen calls, stay in Laravel.
  [['GET', 'POST'], /^\/hr\/(attendance|shifts|work-sites)$/],
  [['GET'], /^\/hr\/(attendance|shifts)\/(create|\d{1,18}\/edit)$/],
  [['GET', 'PUT', 'PATCH', 'DELETE'], /^\/hr\/(attendance|shifts)\/\d{1,18}$/],
  [['PUT', 'PATCH', 'DELETE'], /^\/hr\/work-sites\/\d{1,18}$/],
  [['GET'], /^\/hr\/attendance\/(live-map|live-map-data|correction-requests|correction-requests\/create)$/],
  [['POST'], /^\/hr\/attendance\/(check-in|check-out|correction-request|correction-requests\/(bulk-approve|\d{1,18}\/(approve|reject)))$/],
  [['GET', 'POST'], /^\/hr\/(leaves|permission-requests|short-leave-requests)$/], [['GET'], /^\/hr\/overtime$/],
  [['GET'], /^\/hr\/(leaves|permission-requests|short-leave-requests)\/(create|\d{1,18})$/], [['GET'], /^\/hr\/leaves\/\d{1,18}\/edit$/],
  [['PUT', 'PATCH', 'DELETE'], /^\/hr\/(leaves|permission-requests|short-leave-requests|salary-advance-requests)\/\d{1,18}$/], [['GET'], /^\/hr\/((permission-requests|short-leave-requests|salary-advance-requests)\/\d{1,18}\/edit|permission-requests\/\d{1,18}\/download-attachment|appreciations\/\d{1,18}\/download-certificate|recruitment\/applicants\/\d{1,18}\/cv)$/],
  [['POST'], /^\/hr\/(leaves|overtime|permission-requests|short-leave-requests)\/bulk-approve$/], [['POST'], /^\/hr\/overtime\/generate$/],
  [['POST'], /^\/hr\/(leaves|overtime)\/\d{1,18}\/(manager-)?(approve|reject)$/], [['POST'], /^\/hr\/(leaves|permission-requests)\/\d{1,18}\/cancel$/],
  [['POST'], /^\/hr\/(permission-requests\/\d{1,18}\/(approve|reject)|short-leave-requests\/\d{1,18}\/(approve|reject)-(hr|admin))$/],
  [['GET', 'POST'], /^\/hr\/(salaries|salary-adjustments|salary-advance-requests|appreciations|recruitment\/applicants)$/], [['GET'], /^\/hr\/salaries\/(create|inventory)$/], [['GET'], /^\/hr\/salary-advance-requests\/(create|\d{1,18})$/],
  [['GET', 'PUT', 'PATCH', 'DELETE'], /^\/hr\/salaries\/\d{1,18}$/], [['GET'], /^\/hr\/salaries\/\d{1,18}\/edit$/], [['POST'], /^\/hr\/salaries\/(generate|calculate-preview|bulk-calculate|\d{1,18}\/(approve|mark-as-paid|cancel))$/],
  [['POST'], /^\/hr\/salary-adjustments\/(bulk-approve|\d{1,18}\/(approve|reject|manager-approve|manager-reject|postpone))$/],
  [['POST'], /^\/hr\/salary-advance-requests\/(bulk-approve|\d{1,18}\/(approve-hr|reject-hr|approve-admin|reject-admin|disburse|postpone))$/], [['DELETE'], /^\/hr\/salary-advance-requests\/\d{1,18}\/postpone$/],
  [['GET'], /^\/hr(\/(settings|insurance|reports|appreciations-board))?$/], [['GET', 'POST'], /^\/hr\/(designations|award-types|leave-types|insurance-plans|payroll-schema|training|penalties|recruitment\/openings)$/],
  [['GET'], /^\/hr\/(designations\/create|(designations|appreciations)\/\d{1,18}(\/edit)?|appreciations\/(create|employee-context)|(training|recruitment\/applicants)\/\d{1,18})$/],
  [['PUT'], /^\/hr\/((designations|award-types|appreciations|leave-types|insurance-plans|payroll-schema|training|penalties\/types|recruitment\/openings)\/\d{1,18}|recruitment\/applicants\/\d{1,18}\/status)$/], [['PATCH'], /^\/hr\/(designations|appreciations)\/\d{1,18}$/],
  [['DELETE'], /^\/hr\/(designations|appreciations|award-types|insurance-plans|payroll-schema|training|training\/nominations|penalties|penalties\/types)\/\d{1,18}$/],
  [['POST'], /^\/hr\/(penalties\/types|payroll-schema\/\d{1,18}\/set-default|training\/(\d{1,18}\/nominations|nominations\/(bulk-approve|\d{1,18}\/(approve|reject))))$/],
  [['GET', 'POST'], /^\/system\/settings\/crm-options\/(lead_source|loss_reason|activity_type|meeting_type|priority|area|unit_type|unit_finishing)$/],
  [['POST'], /^\/system\/settings\/crm-options\/\w+\/restore-defaults$/],
  [['PUT', 'DELETE'], /^\/system\/settings\/crm-options\/\w+\/\d{1,18}$/],
  [['GET', 'POST'], /^\/system\/settings\/crm-teams$/],
  [['PUT', 'DELETE'], /^\/system\/settings\/crm-teams\/\d{1,18}$/],
  [['GET', 'PUT'], /^\/system\/settings\/(crm-assignment|(crm-client|crm-lead|project)-form|project-stages|modules\/[\w-]+)$/], [['GET', 'PUT'], /^\/system\/settings$/], [['GET'], /^\/system\/settings\/general$/],
  [['GET'], /^\/system\/settings\/crm-stages$/],
  [['POST'], /^\/system\/settings\/crm-stages\/(reorder|pipelines|\d{1,18}\/sub-statuses)$/],
  [['PUT', 'DELETE'], /^\/system\/settings\/crm-stages\/(pipelines|sub-statuses)\/\d{1,18}$/],
  [['POST'], /^\/leads\/lead-statuses$/],
  [['PUT', 'DELETE'], /^\/leads\/lead-statuses\/\d{1,18}$/],
  [['GET', 'POST'], /^\/system\/settings\/stage-fields$/],
  [['PUT', 'DELETE'], /^\/system\/settings\/stage-fields\/\w+$/],
  [['PUT'], /^\/system\/settings\/stage-fields\/\w+\/name$/],
  [['POST'], /^\/system\/settings\/stage-fields-order$/],
  // Import, export and the other PDFs stay in Laravel.
  [['GET', 'POST'], /^\/leads$/],
  [['GET'], /^\/leads\/(create|\d{1,18}\/(edit|portal-password|inspection-card(\/pdf)?))$/],
  [['GET', 'PUT'], /^\/leads\/\d{1,18}(\/boq)?$/], [['DELETE'], /^\/leads\/(bulk|\d{1,18}(\/force-delete)?)$/],
  [['PUT'], /^\/leads\/\d{1,18}\/boq\/columns$/],
  [['PATCH'], /^\/leads\/(bulk\/assign|\d{1,18}\/(lead-status|assign|classification))$/],
  [['POST', 'DELETE'], /^\/leads\/\d{1,18}\/qualify$/],
  // Sending offers stays in Laravel.
  [['POST'], /^\/leads\/\d{1,18}\/(activities|notes|restore|inspection-card|documents|workflow\/(complete|offer-sent|fields|price3d-paid|visit-location|visit-fee|visit-free|price3d|meeting|reassign|rewind|end|entry|start|note|stages|stages\/order)|documents\/\d{1,18}\/review)$/],
  [['PATCH', 'DELETE'], /^\/leads\/\d{1,18}\/documents\/\d{1,18}$/],
  [['PUT', 'DELETE'], /^\/leads\/\d{1,18}\/workflow\/stages\/\w+$/],
  [['PUT'], /^\/leads\/\d{1,18}\/journey\/\w+$/],
  [['GET'], /^\/crm\/(dashboard|deals\/create|deals\/\d{1,18}\/edit)$/],
  [['GET', 'POST'], /^\/crm\/deals$/],
  [['GET', 'PUT', 'DELETE'], /^\/crm\/deals\/\d{1,18}$/],
  // Receiving an order stays in Laravel. So does an item form with its picture, as every form sent as files.
  [['GET'], /^\/inventory(\/(reports|shortages|supply))?$/],
  // Its Excel files and finishing the stage are Laravel's.
  [['GET'], /^\/technical-office(\/(overview|shortages|\d{1,18}))?$/], [['POST'], /^\/technical-office(\/shortages|\/\d{1,18}\/(materials|supply-order|complete))?$/], [['PATCH'], /^\/technical-office\/\d{1,18}\/materials\/\d{1,18}$/], [['PATCH', 'PUT'], /^\/technical-office\/supply-orders\/\d{1,18}$/],
  [['GET', 'POST'], /^\/inventory\/(items|counts|returns|warehouses|warehouses\/(movements|transfers|damage))$/],
  [['GET'], /^\/inventory\/(items|warehouses|warehouses\/(movements|transfers|damage))\/create$/],
  [['GET', 'PUT', 'DELETE'], /^\/inventory\/(items|warehouses)\/\d{1,18}$/],
  [['GET'], /^\/inventory\/(items|warehouses)\/\d{1,18}\/edit$/],
  [['POST'], /^\/inventory\/(items\/\d{1,18}\/(distribute|adjust-stock)|warehouses\/movements\/\d{1,18}\/reverse|warehouses\/damage\/\d{1,18}\/approve|counts\/\d{1,18}\/approve)$/],
  [['GET', 'PUT'], /^\/inventory\/counts\/\d{1,18}$/],
  [['PUT'], /^\/inventory\/returns\/\d{1,18}$/],
  [['POST'], /^\/inventory\/supply\/(suppliers|suppliers\/\d{1,18}\/payments|orders\/\d{1,18}\/cancel)$/],
  [['PUT', 'DELETE'], /^\/inventory\/supply\/(suppliers|orders)\/\d{1,18}$/],
  [['DELETE'], /^\/inventory\/supply\/suppliers\/\d{1,18}\/payments\/\d{1,18}$/],
  [['GET'], /^\/dashboard(\/updates)?$/],
  [['GET'], /^\/reports(\/(hr\/(employee-summary|salary|attendance|leaves)|projects\/(performance|tasks)|inventory\/(summary|asset-utilization)|branches\/performance|custodies\/report|finance\/(financial-summary|trial-balance|balance-sheet|income-statement|cash-flow|accounts-receivable|accounts-payable|expense-report|project-profitability)))?$/],
  // Reports as files stay in Laravel.
  [['GET'], /^\/finance(\/reports(\/(trial-balance|general-ledger|balance-sheet|income-statement|cash-flow|client-statement|accounts-receivable|accounts-payable|expense-report|project-profitability|custom|branches|revenue|cost-centers|analyses))?)?$/],
  // Sheets in and out, entries made from a paper and the accounts of the bill of quantities stay in Laravel.
  [['GET', 'POST'], /^\/finance\/(chart-of-accounts|journal-entries|fiscal-periods|cost-centers|budgets)$/],
  [['GET'], /^\/finance\/(chart-of-accounts|journal-entries|fiscal-periods|cost-centers|budgets)\/(create|\d{1,18}\/edit)$/],
  [['PUT', 'PATCH', 'DELETE'], /^\/finance\/(chart-of-accounts|journal-entries|fiscal-periods|cost-centers|budgets)\/\d{1,18}$/],
  [['GET'], /^\/finance\/((chart-of-accounts|journal-entries|fiscal-periods|budgets)\/\d{1,18}|chart-of-accounts\/log)$/],
  [['PATCH'], /^\/finance\/chart-of-accounts\/\d{1,18}\/parent$/],
  [['POST'], /^\/finance\/chart-of-accounts\/\d{1,18}\/analyses$/],
  [['PATCH', 'DELETE'], /^\/finance\/chart-of-accounts\/\d{1,18}\/analyses\/\d{1,18}$/],
  [['POST'], /^\/finance\/(journal-entries\/\d{1,18}\/(post|approve|reverse)|fiscal-periods\/\d{1,18}\/(close|reopen)|fiscal-years\/\d{1,4}\/(close|undo-close)|budgets\/\d{1,18}\/approve)$/],
  [['GET', 'POST'], /^\/finance\/(invoices|payments|expenses|bank-accounts)$/],
  [['GET'], /^\/finance\/(invoices|payments|expenses|bank-accounts)\/(create|\d{1,18}(\/edit)?)$/],
  [['PUT', 'PATCH', 'DELETE'], /^\/finance\/(invoices|payments|expenses|bank-accounts)\/\d{1,18}$/],
  [['GET'], /^\/finance\/treasury$/], [['POST'], /^\/finance\/treasury\/transfers$/], [['DELETE'], /^\/finance\/treasury\/transfers\/\d{1,18}$/],
  [['GET'], /^\/finance\/vouchers$/], [['PUT'], /^\/finance\/vouchers\/\d{1,18}$/],
  [['GET'], /^\/finance\/(vouchers\/\d{1,18}\/(print|attachments\/\d{1,18})|invoices\/\d{1,18}\/attachments\/\d{1,18}\/(view|download))$/], [['DELETE'], /^\/finance\/(vouchers|invoices)\/\d{1,18}\/attachments\/\d{1,18}$/],
  [['POST'], /^\/finance\/(chart-of-accounts\/(boq-accounts|\d{1,18}\/analyses\/from-boq)|journal-entries\/from-transaction)$/], [['PUT', 'PATCH'], /^\/finance\/petty-cash\/\d{1,18}$/],
  [['GET', 'POST'], /^\/finance\/(cheques|liabilities|suppliers|supplier-invoices|facilities|guarantees|letters-of-credit|client-claims|subcontractor-claims)$/],
  [['PUT', 'DELETE'], /^\/finance\/(cheques|liabilities|supplier-invoices|bank-instruments|progress-claims)\/\d{1,18}$/],
  [['POST'], /^\/finance\/(cheques\/\d{1,18}\/move|liabilities\/\d{1,18}\/pay|bank-instruments\/\d{1,18}\/movements|bank-instrument-movements\/\d{1,18}\/post|progress-claims\/\d{1,18}\/(submit|approve|cancel|return|release-retention)|supplier-payments\/\d{1,18})$/],
  [['DELETE'], /^\/finance\/(liabilities\/payments\/\d{1,18}|bank-instrument-movements\/\d{1,18}|supplier-payments\/\d{1,18}\/\d{1,18})$/],
  [['GET', 'PUT'], /^\/finance\/suppliers\/\d{1,18}$/],
  [['GET'], /^\/finance\/((bank-instruments|progress-claims)\/\d{1,18}|progress-claims\/\d{1,18}\/edit|(client|subcontractor)-claims\/create|supplier-payments(\/create)?)$/],
  [['GET', 'POST'], /^\/finance\/(credit-notes|price-quotes|petty-cash|government-invoices|reconciliations|client-files)$/],
  [['GET'], /^\/finance\/((credit-notes|price-quotes|petty-cash|government-invoices|estimates|proposals)\/(create|\d{1,18}(\/edit)?)|reconciliations\/(create|\d{1,18}|bank\/\d{1,18}\/statement)|estimates|proposals|workflow-queue|ai-cfo|ai-cfo\/alerts)$/], [['POST'], /^\/finance\/(visit-fees\/\d{1,18}|stage-amounts\/\d{1,18}\/[^/]+)\/confirm$/],
  [['PUT', 'PATCH', 'DELETE'], /^\/finance\/(credit-notes|price-quotes|government-invoices|client-files)\/\d{1,18}$/],
  [['DELETE'], /^\/finance\/((petty-cash|estimates|proposals)\/\d{1,18}|reconciliations\/\d{1,18}\/lines\/\d{1,18}|client-files\/\d{1,18}\/invoices\/\d{1,18}(\/payments\/\d{1,18})?)$/],
  [['PUT'], /^\/finance\/(price-quote-sections|client-files\/\d{1,18}\/invoices\/\d{1,18})$/], [['PATCH'], /^\/finance\/supply-orders\/\d{1,18}\/(order|receive)$/],
  [['POST'], /^\/finance\/(credit-notes\/\d{1,18}\/(apply|notify-client)|price-quotes\/\d{1,18}\/accept|petty-cash\/\d{1,18}\/(approve|reject|reimburse)|reconciliations\/\d{1,18}\/(reconcile|lines|auto-match|lines\/\d{1,18}\/(match|unmatch))|ai-cfo\/clear-cache)$/],
  [['GET'], /^\/finance\/client-files\/(create|\d{1,18}(\/edit)?|\d{1,18}\/invoices(\/create)?)$/], [['POST'], /^\/finance\/client-files\/\d{1,18}\/(entries|renewal|honorarium|invoices|invoices\/\d{1,18}\/payments)$/],
  // The form of a project carries files: saving it stays in Laravel, as do its files, its chat, export and import.
  [['GET'], /^\/projects(\/(create|overview|phases|execution|costs|reports|\d{1,18}(\/edit)?))?$/], [['DELETE', 'PUT', 'PATCH'], /^\/projects\/\d{1,18}$/], [['POST'], /^\/projects$/], [['GET'], /^\/projects\/\d{1,18}\/(attachments\/\d{1,18}\/(view|download)|chat\/messages)$/], [['DELETE'], /^\/projects\/\d{1,18}\/attachments\/\d{1,18}$/],
  [['POST'], /^\/projects\/\d{1,18}\/chat\/(messages|state|typing)$/], [['PATCH', 'DELETE'], /^\/projects\/\d{1,18}\/chat\/messages\/\d{1,18}$/], [['PATCH'], /^\/projects\/\d{1,18}\/(status|stages|boq\/estimated-cost)$/],
  [['POST'], /^\/projects\/\d{1,18}\/boq\/freeze$/], [['PUT'], /^\/projects\/\d{1,18}\/design\/(design_2d|design_3d|technical_drawings|measurements)$/],
  [['GET', 'POST'], /^\/work\/tasks$/], [['GET'], /^\/work\/tasks\/(create|kanban|\d{1,18}(\/edit)?)$/], [['PUT', 'PATCH', 'DELETE'], /^\/work\/tasks\/\d{1,18}$/],
  [['POST'], /^\/(work\/tasks\/complete-all|api\/tasks\/\d{1,18}\/(subtasks|subtasks\/\d{1,18}\/toggle|toggle-completion|attachments\/\d{1,18}\/toggle-completion|comments|tags|dependencies))$/],
  [['PUT', 'DELETE'], /^\/api\/tasks\/\d{1,18}\/(subtasks|comments)\/\d{1,18}$/], [['DELETE'], /^\/api\/tasks\/\d{1,18}\/((subtasks\/\d{1,18}\/)?attachments|tags|dependencies)\/\d{1,18}$/],
  [['GET'], /^\/api\/tasks\/\d{1,18}\/((subtasks|comments)\/\d{1,18}\/)?attachments\/\d{1,18}\/(download|view)$/],
  [['GET'], /^\/(user\/\d{1,18}|contact|clients(\/.*)?|work\/(pm|projects)(\/.*)?)$/], [['PATCH'], /^\/work\/timesheet\/\d{1,18}$/], [['POST'], /^\/work\/roadmap\/\d{1,18}\/tasks\/\d{1,18}\/assign$/], [['DELETE'], /^\/work\/roadmap\/\d{1,18}\/tasks\/\d{1,18}\/unassign\/\d{1,18}$/],
  [['POST'], /^\/(site\/resource-articles|landing\/trust\/partners)$/], [['PUT', 'DELETE'], /^\/(site\/resource-articles|landing\/trust\/partners)\/\d{1,18}$/],
  // The form of a contract carries files: saving it stays in Laravel, as do attachments, printing, the preview of its text, mail and export.
  [['GET'], /^\/work\/contracts(\/(create|\d{1,18}(\/(edit|activities|print|boq-document(\/(preview|pdf))?))?))?$/], [['PUT', 'PATCH', 'DELETE'], /^\/work\/contracts\/\d{1,18}$/], [['POST'], /^\/work\/contracts$/], [['DELETE'], /^\/work\/contracts\/\d{1,18}\/attachments\/\d{1,18}$/], [['GET'], /^\/work\/contracts\/\d{1,18}\/attachments\/\d{1,18}\/(view|download)$/], [['PUT'], /^\/work\/contracts\/\d{1,18}\/(payment-schedule|boq-document(\/template)?)$/],
  [['POST'], /^\/(work\/(contracts\/\d{1,18}\/(activate|open-project|send-email|boq-document\/(render|client-document))|boq-contract\/\d{1,18})|finance\/price-quotes\/\d{1,18}\/convert-to-contract)$/],
  [['GET', 'POST'], /^\/work\/(timesheet|roadmap)$/], [['GET'], /^\/work\/(timesheet|roadmap)\/(create|\d{1,18}(\/edit)?)$/], [['PUT', 'DELETE'], /^\/work\/(timesheet\/\d{1,18}|roadmap\/\d{1,18}(\/(phases|tasks)\/\d{1,18})?)$/],
  [['POST'], /^\/work\/(timesheet\/\d{1,18}\/(approve|reject)|roadmap\/\d{1,18}\/(phases|tasks))$/],
  // The website: what visitors see, and saving an article or a partner with its picture, stay in Laravel.
  [['GET', 'POST'], /^\/site\/(contact-infos|services)$/], [['GET'], /^\/site\/(contact-infos|services|resource-articles)\/(create|\d{1,18}\/edit)$/], [['PUT', 'DELETE'], /^\/site\/(contact-infos|services)\/\d{1,18}$/],
  [['GET'], /^\/site\/(resource-articles|article-leads)$/], [['GET', 'PUT'], /^\/(site\/blog-settings|landing\/footer)$/], [['DELETE'], /^\/site\/article-leads\/\d{1,18}$/],
  [['GET'], /^\/landing\/(content|contacts|trust|stats|about)$/], [['GET'], /^\/landing\/contacts\/\d{1,18}(\/edit)?$/], [['PUT', 'DELETE'], /^\/landing\/(contacts|stats\/items|about\/(features|process))\/\d{1,18}$/],
  [['GET'], /^\/landing\/(trust\/partners|stats\/items|about\/(features|process))\/(create|\d{1,18}\/edit)$/], [['POST'], /^\/landing\/(stats\/items|about\/(features|process))$/], [['PUT'], /^\/landing\/(trust\/heading|(stats|about)\/section)$/],
  // What visitors read, and the two forms they send.
  [['GET'], /^\/((services|locations|resources)|sitemap\.xml|robots\.txt)?$/], [['GET'], /^\/services\/[a-z0-9][a-z0-9-]{0,118}$/], [['GET'], /^\/locations\/[a-z0-9][a-z0-9-]{0,80}(\/[a-z0-9][a-z0-9-]{0,118})?$/],
  [['GET'], /^\/resources\/[a-z0-9][a-z0-9-]{0,158}$/], [['POST'], /^\/(landing\/contact|resources\/[a-z0-9][a-z0-9-]{0,158}\/register)$/],
  [['GET'], /^\/notifications(\/history)?$/], [['POST'], /^\/notifications\/(read-all|[\w-]{1,64}\/read)$/], [['DELETE'], /^\/notifications\/[\w-]{1,64}$/],
  [['GET', 'POST'], /^\/(tickets|kpis)$/], [['GET'], /^\/(tickets|kpis)\/(create|\d{1,18}\/edit)$/], [['GET', 'PUT', 'DELETE'], /^\/(tickets|kpis)\/\d{1,18}$/], [['PATCH'], /^\/tickets\/\d{1,18}\/(status|assign)$/], [['POST'], /^\/tickets\/\d{1,18}\/reply$/],
  [['GET'], /^\/kpis\/\d{1,18}\/report$/], [['POST'], /^\/kpis\/\d{1,18}\/(calculate|measurements|tasks)$/], [['DELETE'], /^\/kpis\/\d{1,18}\/(measurements|tasks)\/\d{1,18}$/], [['PUT'], /^\/kpis\/\d{1,18}\/tasks\/\d{1,18}$/],
  [['GET', 'POST'], /^\/assets$/], [['GET'], /^\/(inventory\/)?assets\/(create|\d{1,18}(\/edit)?)$/], [['POST'], /^\/assets\/(generate-(tag|serial)|depreciate|\d{1,18}\/(assign|unassign|transfer|additions))$/], [['PUT', 'DELETE'], /^\/assets\/\d{1,18}$/], [['PUT'], /^\/assets\/\d{1,18}\/depreciation$/],
  [['GET'], /^\/(system-log|audit-logs|system\/trash)$/], [['POST'], /^\/system\/trash\/[\w-]+\/\d{1,18}\/restore$/],
  [['GET', 'POST'], /^\/calendar$/], [['GET'], /^\/calendar\/events$/], [['POST'], /^\/calendar\/track$/], [['PUT', 'PATCH', 'DELETE'], /^\/calendar\/\d{1,18}$/],
  [['GET', 'POST'], /^\/qr$/], [['GET'], /^\/qr\/(create|statistics|\d{1,18}\/(edit|scan))$/], [['GET', 'PUT', 'DELETE'], /^\/qr\/\d{1,18}$/], [['POST'], /^\/qr\/(cleanup|\d{1,18}\/(toggle-status|meeting))$/],
  [['GET', 'POST'], /^\/custodies$/], [['GET'], /^\/custodies\/(mine|create|\d{1,18}\/edit|reports\/employee-file(\/\d{1,18})?)$/], [['GET', 'PUT', 'DELETE'], /^\/custodies\/\d{1,18}$/],
  [['POST'], /^\/custodies\/\d{1,18}\/((approve|reject)-(accountant|admin)|close|settle|renew)$/], [['PUT', 'DELETE'], /^\/custodies\/\d{1,18}\/expenses\/\d{1,18}$/], [['POST'], /^\/custodies\/\d{1,18}\/add-expense$/], [['GET'], /^\/qr\/\d{1,18}\/download$/], [['POST'], /^\/custodies\/\d{1,18}\/expenses\/\d{1,18}\/(approve|reject|void)$/],
];


const listed = (list: typeof MIGRATED, method: string, path: string) => list.some(([methods, pattern]) => methods.includes(method) && pattern.test(path));
/** Forms that may come with files, sent as POST whatever they mean. Any other form sent as files is still Laravel's, although the same form without them has moved. */
const TAKES_FILES: typeof SCREENS = [
  [['POST'], /^\/(custodies\/\d{1,18}\/add-expense|qr|inventory\/items(\/\d{1,18})?)$/],
  [['POST'], /^\/hr\/((leaves|permission-requests|short-leave-requests|salary-advance-requests|appreciations)(\/\d{1,18})?|employees\/\d{1,18}\/documents|recruitment\/applicants(\/parse-cv)?)$/],
  [['POST'], /^\/finance\/((invoices|vouchers)\/\d{1,18}\/attachments|(expenses|petty-cash)(\/\d{1,18})?)$/],
  [['POST'], /^\/(leads|hr\/employees|projects)\/import$/], [['POST'], /^\/work\/contracts(\/\d{1,18}(\/attachments)?)?$/], [['POST'], /^\/projects(\/\d{1,18}(\/(attachments|design\/(design_2d|design_3d|technical_drawings|measurements)\/files|chat\/upload))?)?$/],
  [['POST'], /^\/finance\/((expenses|budgets|journal-entries|chart-of-accounts)\/import|reconciliations\/\d{1,18}\/lines\/import)$/],
  [['POST'], /^\/(inventory\/(items|returns|warehouses(\/movements)?|supply\/suppliers)|assets|technical-office(\/(shortages|supply-orders|\d{1,18}))?)\/import$/],
  [['POST'], /^\/api\/tasks\/\d{1,18}\/(comments|attachments|subtasks\/\d{1,18}\/attachments)$/], [['POST'], /^\/(site\/resource-articles|landing\/trust\/partners)(\/\d{1,18})?$/],
  [['POST'], /^\/leads\/\d{1,18}\/(documents|workflow\/fields)$/], [['POST'], /^\/system\/settings\/modules\/[\w-]+$/],
];
export const isScreen = (method: string, path: string) => [SCREENS, FILES, TAKES_FILES].some((list) => listed(list, method, path));
export const isMigrated = (method: string, path: string) => listed(MIGRATED, method, path);

const HOP_BY_HOP = ['connection', 'keep-alive', 'proxy-authenticate', 'proxy-authorization', 'te', 'trailer', 'transfer-encoding', 'upgrade'];

const idIn = (path: string) => { const id = /\/(\d{1,18})(\/|$)/.exec(path)?.[1]; return id ? BigInt(id) : undefined; };

/** The log of the request says whose it was. */
const enter = (context: RequestContext, next: NextFunction) => { const own = trail(); if (own) own.context = context; runInContext(context, next); };

/** From Host only: req.hostname would accept a forged X-Forwarded-Host and open another company. */
const hostOf = (req: Request) => (req.get('host') ?? '').replace(/:\d+$/, '');

/**
 * First middleware, before the body is read: opens the company's context for a migrated route, or streams the request to Laravel.
 * An API call without a bearer token is signed in by session cookie, and those stay with Laravel.
 */
export function gateway(env: Env, tenancy: Tenancy, web: WebService, closed: ClosedPages) {
  const log = new Logger('Gateway');

  return async (req: Request, res: Response, next: NextFunction) => {
    try {
      const found = await tenancy.resolve(hostOf(req));
      // Browsers and monitors ask with HEAD for what GET shows.
      const method = req.method === 'HEAD' ? 'GET' : req.method;
      if ('shut' in found) {
        // The page of a closed company shows its logo.
        if (found.shut !== 'unknown' && method === 'GET' && req.path.startsWith('/storage/tenant-brands/')) return stored(null, req, res, next);
        return await closed.answer(found.shut, req, res);
      }
      // nginx sends the files of the main install by itself. Those of a company lie in its own folder; logos are written by the panel to the shared one.
      if ((found.company || found.panel) && method === 'GET' && req.path.startsWith('/storage/')) return stored(found.company, req, res, next);
      if (found.panel) {
        // Its addresses are also those of a company's screens, so they get a place of their own.
        req.url = `/~panel${req.url}`;
        return enter({ ...(await web.open({ ...found, panel: { admin: null, remembered: false } }, req, res))!, routeId: idIn(req.path) }, next);
      }
      const place: RequestContext = { company: found.company, db: found.db };
      const health = PROBES.test(req.path);
      if (isMigrated(method, req.path) && (health || /^Bearer /i.test(req.get('authorization') ?? ''))) return enter({ ...place, routeId: idIn(req.path) }, next);
      if (listed(OPEN_API, method, req.path) || (listed(API, method, req.path) && (/^Bearer /i.test(req.get('authorization') ?? '') || (req.headers.cookie ?? '').includes(`${env.api.cookie.name}=`)))) {
        const opened = await web.openApi(place, req, res);
        if (opened) return enter({ ...opened, routeId: idIn(req.path) }, next);
      }
      // The same address asked for as a file is Laravel's.
      const withFiles = /^multipart\//i.test(req.get('content-type') ?? '');
      if ((listed(TAKES_FILES, method, req.path) || (!withFiles && isScreen(method, req.path))) && (!('format' in req.query) || listed(FILES, method, req.path))) {
        const opened = await web.open(place, req, res);
        // A partner's calendar is that of the client portal.
        if (opened && !(opened.user?.role === 'partner' && /^\/calendar(\/|$)/.test(req.path))) {
          return enter({ ...opened, routeId: idIn(req.path) }, next);
        }
      }
    } catch (error) {
      next(error);
      return;
    }
    forward(req, res);
  };

  function stored(company: Company | null, req: Request, res: Response, next: NextFunction) {
    let name = ''; try { name = decodeURIComponent(req.path.slice('/storage/'.length)); } catch { /* No name of a file: not found. */ }
    const shared = name.startsWith('tenant-brands/');
    if (!name || (!company && !shared)) return next(new NotFoundException());
    res.set({ 'X-Content-Type-Options': 'nosniff', 'Cache-Control': 'public, max-age=3600' });
    res.sendFile(name, { root: join(env.web!.storagePath, 'app', ...(shared ? [] : ['tenants', company!.slug]), 'public'), cacheControl: false }, (error?: Error) => {
      if (error && !res.headersSent) { res.removeHeader('Cache-Control'); next(new NotFoundException()); }
    });
  }

  function forward(req: Request, res: Response) {
    const own = trail(); if (own) own.laravel = true;
    const target = new URL(env.legacyUrl);
    const headers = { ...req.headers };
    for (const name of HOP_BY_HOP) delete headers[name];
    // Not appended to what the client sent: it could claim any address.
    headers['x-forwarded-for'] = req.ip ?? '';
    headers['x-forwarded-proto'] = req.protocol;
    headers['x-forwarded-host'] = req.get('host') ?? '';

    const send = target.protocol === 'https:' ? httpsRequest : httpRequest;
    const upstream = send({ hostname: target.hostname, port: target.port, method: req.method, path: req.originalUrl, headers }, (answer) => {
      const back = { ...answer.headers };
      for (const name of HOP_BY_HOP) delete back[name];
      res.writeHead(answer.statusCode ?? 502, back);
      answer.pipe(res);
      answer.on('error', () => res.destroy());
    });
    upstream.on('error', (error) => {
      log.error(`${req.method} ${req.path}: ${error.message}`);
      if (res.headersSent) res.destroy();
      else res.status(502).json({ message: 'النظام غير متاح الآن. حاول مرة أخرى بعد قليل.' });
    });
    res.on('close', () => upstream.destroy());
    req.pipe(upstream);
  }
}
