import { Controller, Get, Post, Res } from '@nestjs/common';
import type { projects } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser } from '../../common/context';
import { ValidationError } from '../../common/errors';
import { Exports } from '../../common/exports.service';
import { Check, date, nullable, parseDay, plainForm, required, Rule, text, wrongFields } from '../../common/fields';
import { Cell, dayIn, Imports, Lines, MOST_LINES, words, wrong } from '../../common/imports.service';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { WebService } from '../../web/web.service';
import { ClientRecords } from '../clients/records.service';
import { PapersService } from '../finance/papers.service';
import { LedgerService } from '../finance/ledger.service';
import { DAY } from '../inventory/lookups';
import { Contracts } from '../work/contracts.service';
import { Person, Projects } from '../work/projects.service';
import { Tasks } from '../work/tasks.service';

const [PROJECTS, TASKS, EXPENSES] = ['المشاريع', 'المهام', 'المصروفات'] as const;
const SHEETS = {
  [PROJECTS]: ['اسم المشروع', 'العميل', 'الحالة', 'تاريخ البدء', 'تاريخ الانتهاء', 'الميزانية', 'مدير المشروع', 'المدينة'],
  [TASKS]: ['اسم المشروع', 'المهمة', 'المسؤول', 'الأولوية', 'الحالة', 'تاريخ البدء', 'تاريخ الاستحقاق'],
  [EXPENSES]: ['اسم المشروع', 'الفئة', 'الوصف', 'المبلغ', 'التاريخ', 'الحالة'],
};
const PROJECT_STATUS: Record<string, string> = { تخطيط: 'planning', 'قيد التنفيذ': 'in_progress', متوقف: 'on_hold', مكتمل: 'completed', ملغي: 'cancelled' };
const TASK_STATUS: Record<string, string> = { جديدة: 'todo', 'قيد التنفيذ': 'in_progress', مراجعة: 'review', مكتملة: 'completed', ملغاة: 'cancelled' };
const PRIORITY: Record<string, string> = { منخفضة: 'low', متوسطة: 'medium', عالية: 'high', عاجلة: 'urgent' };
const EXPENSE_STATUS: Record<string, string> = { معلق: 'pending', معتمد: 'approved' };

// The file's own words for what is wrong.
const say = (right: (value: unknown) => boolean, message: string): Check => (value, label) => (right(value) ? null : `${label}: ${message}`);
const words255 = say((value) => typeof value === 'string' && [...value].length <= 255, 'أطول من المسموح');
const words5000 = say((value) => typeof value === 'string' && [...value].length <= 5000, 'أطول من المسموح');
const textOnly: Check = (value, label) => (typeof value === 'string' ? null : `${label} يجب أن يكون نصاً.`);
const number = say((value) => /^[+-]?(\d+(\.\d*)?|\.\d+)([eE][+-]?\d+)?$/.test(text(value).trim()), 'يجب أن يكون رقماً');
const notNegative = say((value) => Number(value) >= 0, 'لا يقل عن صفر');
const realDay: Check = (value, label) => (date(value, label) ? `${label}: تاريخ غير صحيح` : null);
const notBefore = (start: unknown) => say((value) => parseDay(start) !== null && parseDay(value)! >= parseDay(start)!, 'لا يسبق تاريخ البدء');
/** The first thing wrong with the row, if any. */
async function check(data: Record<string, unknown>, rules: Record<string, Rule>, names: Record<string, string>) {
  const missing = Object.fromEntries(Object.entries(names).map(([field, name]) => [field, `${name}: قيمة مطلوبة أو غير معروفة`]));
  const errors = await wrongFields(data, rules, missing, (field) => names[field]!);
  if (Object.keys(errors).length) throw new ValidationError(errors);
}
const known = (map: Record<string, string>, cell: Cell) => (cell === null ? null : map[words(cell)] ?? null);

/** A file with projects, their tasks and what was spent on them: App\Http\Controllers\Work\ProjectImportController. One wrong row stops the whole file. The budget is stored as a total only, so no invoice comes with it. */
@Controller('projects')
@Screen('signed-in')
@RequirePermission('work.projects.create')
export class ProjectsImportController {
  constructor(
    private readonly web: WebService, private readonly exports: Exports, private readonly imports: Imports, private readonly prisma: TenantPrisma, private readonly records: ClientRecords, private readonly contracts: Contracts,
    private readonly projects: Projects, private readonly tasks: Tasks, private readonly papers: PapersService, private readonly ledger: LedgerService,
  ) {}

  @Get('import-template')
  async template(@Res() _res: Response) {
    const [first] = await this.projects.pickClients(null);
    const now = this.projects.now();
    const day = (more: number) => new Date(now.getTime() + more * DAY).toISOString().slice(0, 10);
    const name = `مشروع تجريبي ${now.toISOString().slice(11, 16)}`;
    const me = (await context().db.users.findUniqueOrThrow({ where: { id: currentUser().id }, select: { name: true } })).name;
    const rows = {
      [PROJECTS]: [[name, first ? first.company || first.name : '', 'قيد التنفيذ', day(-30), day(60), 250000, me, 'القاهرة']],
      [TASKS]: [[name, 'رفع المقاسات', me, 'عالية', 'مكتملة', day(-28), day(-20)], [name, 'توريد الخامات', me, 'متوسطة', 'قيد التنفيذ', day(-10), day(10)], [name, 'التسليم الابتدائي', '', 'منخفضة', 'جديدة', day(30), day(55)]],
      [EXPENSES]: [[name, 'خامات', 'دفعة خامات', 15000, day(-5), 'معتمد']],
    };
    return this.exports.sheets('projects-import-template', ([PROJECTS, TASKS, EXPENSES] as const).map((title) => ({ title, columns: SHEETS[title], rows: rows[title] })));
  }

  @Post('import')
  async import(@Res() _res: Response) {
    const user = currentUser();
    const sheets = this.linesOf([...(await this.imports.read(plainForm, {}, ['xlsx', 'xls'])).values()]);
    if (!sheets[PROJECTS].size) wrong('شيت «المشاريع» لا يحتوي على صفوف');
    if (sheets[TASKS].size && !user.can('work.tasks.create')) wrong('لا تملك صلاحية إضافة المهام');
    if (sheets[EXPENSES].size && (user.isMoneyBlind || !user.can('finance.expenses.create'))) wrong('لا تملك صلاحية إضافة المصروفات');

    const [clients, people] = [await this.projects.pickClients(null), await this.projects.roster()];
    await this.imports.together(async () => {
      const errors: string[] = [];
      const made = new Map<string, projects>();
      const each = (sheet: keyof typeof SHEETS, row: (cells: Cell[]) => Promise<unknown>) => this.imports.each(sheets[sheet], errors, row, (line) => `${sheet} – الصف ${line}: `);
      const projectOf = (name: Cell) => made.get(words(name)) ?? wrong(`المشروع «${words(name)}» غير موجود في شيت المشاريع`);
      await each(PROJECTS, (cells) => this.project(cells, made, clients, people));
      await each(TASKS, (cells) => this.task(cells, projectOf, people));
      await each(EXPENSES, (cells) => this.expense(cells, projectOf));
      if (errors.length) wrong(errors.slice(0, 20).join('\n'));
    });
    return this.web.back({ success: `تم استيراد ${sheets[PROJECTS].size} مشروع، ${sheets[TASKS].size} مهمة، ${sheets[EXPENSES].size} مصروف` });
  }

  private linesOf(pages: Cell[][][]): Record<keyof typeof SHEETS, Lines> {
    return Object.fromEntries(Object.entries(SHEETS).map(([title, head], i) => {
      const [first = [], ...rows] = pages[i] ?? [];
      if (head.some((name, x) => words(first[x]).trim() !== name)) wrong(`أعمدة شيت «${title}» لا تطابق النموذج. نزّل نموذج الاستيراد واستخدم نفس الأعمدة.`);
      const lines: Lines = new Map(rows.map((row, n): [number, Cell[]] => [n + 2, head.map((_, x) => { const cell = row[x] ?? null; return typeof cell === 'string' ? cell.trim() || null : cell; })]).filter(([, row]) => row.some((cell) => cell !== null)));
      if (lines.size > MOST_LINES) wrong(`الحد الأقصى ${MOST_LINES} صف في الشيت الواحد`);
      return [title, lines];
    })) as Record<keyof typeof SHEETS, Lines>;
  }
  private personOf(people: Person[], name: Cell): bigint | null {
    if (name === null) return null;
    const found = people.filter((person) => person.name === words(name));
    return found.length === 1 ? found[0]!.id : wrong(found.length ? `أكثر من موظف باسم «${words(name)}»` : `الموظف «${words(name)}» غير موجود`);
  }

  private async project([name, clientName, status, start, end, budget, manager, city]: Cell[], made: Map<string, projects>, clients: { id: bigint; name: string; company: string | null }[], people: Person[]) {
    if (budget !== null && currentUser().isMoneyBlind) wrong('لا تملك صلاحية إدخال الميزانية');
    const data = { name, status: known(PROJECT_STATUS, status!), start_date: dayIn(start), end_date: dayIn(end), budget, city };
    await check(data, {
      name: required(textOnly, words255), status: required(), start_date: required(realDay), end_date: nullable(realDay, notBefore(data.start_date)), budget: nullable(number, notNegative), city: nullable(textOnly, words255),
    }, { name: 'اسم المشروع', status: 'الحالة', start_date: 'تاريخ البدء', end_date: 'تاريخ الانتهاء', budget: 'الميزانية', city: 'المدينة' });
    const title = name as string;
    if (made.has(title) || (await this.prisma.db.projects.count({ where: { name: title } }))) wrong(`يوجد مشروع بنفس الاسم «${title}»`);
    const found = clientName === null ? [] : clients.filter((client) => client.company === clientName || client.name === clientName);
    if (clientName !== null && found.length !== 1) wrong(found.length ? `أكثر من عميل باسم «${words(clientName)}»` : `العميل «${words(clientName)}» غير موجود`);
    const [client] = found;
    const managerId = this.personOf(people, manager!);
    const branch = client ? (await context().db.clients.findUnique({ where: { id: client.id }, select: { branch_id: true } }))?.branch_id ?? null : null;
    await this.records.transaction(async (work) => {
      const { project } = await this.contracts.addProject(work, {
        name: title, status: data.status!, start_date: parseDay(data.start_date)!, end_date: parseDay(data.end_date), ...(budget === null ? {} : { budget: { total: Number(budget) } }), city: city as string | null, client_id: client?.id ?? null, project_manager_id: managerId, branch_id: branch, progress: 0,
      }, client?.name);
      if (managerId !== null) await this.join(work.tx, project.id, managerId);
      await this.contracts.logProject(work, project);
      made.set(title, project);
    });
  }
  /** Whoever is given work on the project joins its team. */
  private join: (tx: Pick<ReturnType<typeof context>['db'], 'project_user'>, projectId: bigint, userId: bigint) => Promise<unknown> = async (tx, projectId, userId) => {
    if (await tx.project_user.count({ where: { project_id: projectId, user_id: userId } })) return;
    const now = this.projects.now();
    await tx.project_user.create({ data: { project_id: projectId, user_id: userId, created_at: now, updated_at: now } });
  };

  private async task([projectName, name, assignee, priority, status, start, due]: Cell[], projectOf: (name: Cell) => projects, people: Person[]) {
    const project = projectOf(projectName!);
    const data = { name, priority: known(PRIORITY, priority!), status: known(TASK_STATUS, status!), start_date: dayIn(start), due_date: dayIn(due) };
    await check(data, { name: required(textOnly, words255), priority: required(), status: required(), start_date: nullable(realDay), due_date: start === null ? nullable(realDay) : nullable(realDay, notBefore(data.start_date)) },
      { name: 'المهمة', priority: 'الأولوية', status: 'الحالة', start_date: 'تاريخ البدء', due_date: 'تاريخ الاستحقاق' });
    const person = this.personOf(people, assignee!);
    const now = this.projects.now();
    await this.records.transaction(async (work) => {
      if (person !== null) await this.join(work.tx, project.id, person);
      const task = await work.tx.tasks.create({ data: {
        name: name as string, priority: data.priority!, status: data.status!, start_date: parseDay(data.start_date), due_date: parseDay(data.due_date), project_id: project.id, assigned_to: person, progress: await this.tasks.progress(0n, data.status!),
        completed_at: data.status === 'completed' ? now : null, created_by: currentUser().id, tenant_id: currentUser().tenantId, created_at: now, updated_at: now,
      } });
      await this.tasks.added(work, task);
    });
  }

  private async expense([projectName, category, description, amount, day, status]: Cell[], projectOf: (name: Cell) => projects) {
    const project = projectOf(projectName!);
    const data = { category, description, amount, expense_date: dayIn(day), status: known(EXPENSE_STATUS, status!) };
    const mayDecide: Check = (value) => (value === 'approved' && !currentUser().can('finance.expenses.approve') ? 'لا تملك صلاحية اعتماد المصروفات أو تعديل مصروف معتمد' : null);
    await check(data, { category: required(textOnly, words255), description: required(textOnly, words5000), amount: required(number, notNegative), expense_date: required(realDay), status: required(mayDecide) },
      { category: 'الفئة', description: 'الوصف', amount: 'المبلغ', expense_date: 'التاريخ', status: 'الحالة' });
    await this.records.transaction(async (work) => {
      const on = parseDay(data.expense_date)!;
      const period = await this.ledger.periodForPosting(work, on);
      await this.papers.saveExpense(work, null, {
        category: category, description: description, amount: Number(amount), expense_date: on, status: data.status!, currency: 'EGP', payment_method: 'cash', project_id: project.id, ...(period && { fiscal_period_id: period.id }),
      });
    });
  }
}
