import { Controller, Get, Res } from '@nestjs/common';
import type { Response } from 'express';
import { HR_SETTINGS, OpenedByHrSettings, OWN_RULE, RequirePermission } from '../../auth/auth.guard';
import { currentUser, web } from '../../common/context';
import { setting } from '../../common/settings';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { asked } from '../inventory/lookups';
import { ModulePages } from '../system/module-pages.service';
import { titleRow } from './designations.controller';
import { HrLists } from './hr-lists.service';
import { shiftRow } from './shifts.controller';
import { WorkSites } from './work-sites.controller';

const [WORK, LEAVES, PAY, INSURANCE] = ['أيام العمل والحضور', 'الإجازات', 'الرواتب', 'التأمينات الاجتماعية'];
const RATE_NOTE = 'النسبة الافتراضية لم يتم التحقق منها رسمياً، راجعها مع الهيئة.';
interface Field { name: string; section: string; label: string; help: string; type: string; value: unknown; options?: Record<string, string>; min?: number; max?: number }
/** The HR part of config/module_settings.php. `value` is what counts until the company saves its own. The form itself is saved by Laravel. */
const FIELDS: Field[] = [
  { name: 'weekend_days', section: WORK, label: 'أيام العطلة الأسبوعية', help: 'الأيام التي لا تُحتسب أيام عمل.', type: 'multiselect', value: ['fri', 'sat'], options: { sun: 'الأحد', mon: 'الاثنين', tue: 'الثلاثاء', wed: 'الأربعاء', thu: 'الخميس', fri: 'الجمعة', sat: 'السبت' } },
  { name: 'attendance_edit_days', section: WORK, label: 'مهلة تعديل الحضور (أيام)', help: 'عدد الأيام المسموح فيها بتعديل سجل الحضور.', type: 'int', value: 7, min: 0, max: 365 },
  { name: 'leave_past_days', section: LEAVES, label: 'مهلة طلب إجازة بأثر رجعي (أيام)', help: 'أقصى عدد أيام سابقة يمكن طلب إجازة عنها.', type: 'int', value: 7, min: 0, max: 365 },
  { name: 'salary_day_divisor', section: PAY, label: 'مقسوم أيام الراتب', help: 'عدد الأيام المستخدم لحساب أجر اليوم.', type: 'int', value: 30, min: 1, max: 31 },
  { name: 'basic_hour_rate', section: PAY, label: 'سعر الساعة الأساسي', help: 'يُستخدم لحساب الساعات الإضافية. اتركه فارغًا لحسابه من الراتب.', type: 'decimal', value: null, min: 0, max: 100_000 },
  { name: 'late_grace_minutes', section: WORK, label: 'سماحية التأخير (دقائق)', help: 'دقائق مسموحة قبل احتساب التأخير.', type: 'int', value: 0, min: 0, max: 240 },
  { name: 'deduct_absence', section: WORK, label: 'خصم الغياب بدون إذن', help: 'يخصم من المرتب أيام العمل التي لا حضور فيها ولا إجازة معتمدة، لمن له صلاحية تسجيل الحضور.', type: 'bool', value: false },
  { name: 'official_holidays', section: WORK, label: 'العطلات الرسمية', help: 'تاريخ في كل سطر بالصيغة 2026-01-07.', type: 'textarea', value: '' },
  { name: 'insurance_min_wage', section: INSURANCE, label: 'التأمينات: الحد الأدنى لأجر الاشتراك', help: 'حدود الهيئة المعلنة من 1 يناير 2027: 3200 (قبلها 2700).', type: 'decimal', value: 3200, min: 0, max: 1_000_000 },
  { name: 'insurance_max_wage', section: INSURANCE, label: 'التأمينات: الحد الأقصى لأجر الاشتراك', help: 'حدود الهيئة المعلنة من 1 يناير 2027: 19300 (قبلها 16700).', type: 'decimal', value: 19_300, min: 0, max: 1_000_000 },
  { name: 'insurance_employee_rate', section: INSURANCE, label: 'التأمينات: نسبة حصة الموظف %', help: RATE_NOTE, type: 'decimal', value: 11, min: 0, max: 100 },
  { name: 'insurance_employer_rate', section: INSURANCE, label: 'التأمينات: نسبة حصة صاحب العمل %', help: RATE_NOTE, type: 'decimal', value: 18.75, min: 0, max: 100 },
];
const byName = [{ name: 'asc' as const }, { id: 'asc' as const }];

/** Everything HR sets up, in one screen with a tab for each part. */
@Controller('hr/settings')
@Screen('signed-in')
@RequirePermission(OWN_RULE)
export class HrSettingsController {
  constructor(private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly lists: HrLists, private readonly sites: WorkSites, private readonly modules: ModulePages) {}

  @Get() @OpenedByHrSettings(...HR_SETTINGS)
  async index(@Res() _res: Response) {
    const user = currentUser();
    // The same that `hr.settings.manage` opens on the lists' own screens. It never opens deleting there.
    const manage = user.can('hr.settings.manage');
    if (!manage && !user.can('settings.system.view')) throw new Refused();
    const { query } = web().req;
    // Without a tab it is the page of this module in the settings of the system.
    if (query.category === undefined && query.section === undefined) return this.modules.page('hr');
    const can = (permission: string) => manage || user.can(permission);
    const crud = (area: string) => ({ view: can(`${area}.view`), create: can(`${area}.create`), edit: can(`${area}.edit`), delete: user.can(`${area}.delete`) });
    // `hr.settings.manage` does not open the screens of penalties.
    const penalties = user.can('hr.penalties.view') && user.can('hr.penalties.manage');
    const access = {
      departments: crud('hr.departments'), designations: crud('hr.designations'), shifts: crud('hr.shifts'), awardTypes: { view: can('hr.appreciations.view'), create: can('hr.appreciations.create'), edit: can('hr.appreciations.edit') },
      penaltyTypes: { view: penalties, create: penalties, edit: penalties, delete: penalties },
      system: { view: can('settings.system.view'), edit: can('settings.system.edit') }, workSites: { view: can('hr.employees.edit') }, payroll: { view: can('hr.salaries.view_all') }, recruitment: { view: user.can('hr.recruitment.view'), manage: user.can('hr.recruitment.manage') },
    };
    const { db } = this.prisma;
    const tabs: Record<string, () => Promise<object>> = {
      ...((access.departments.view || access.designations.view || access.awardTypes.view || penalties) && { organization: async () => ({
        departments: access.departments.view ? await db.departments.findMany({ orderBy: byName }) : [], designations: access.designations.view ? (await db.designations.findMany({ orderBy: byName })).map(titleRow) : [], awardTypes: access.awardTypes.view ? await this.lists.awardTypes() : [],
        penaltyTypes: penalties ? (await db.penalty_types.findMany({ orderBy: { id: 'asc' } })).map((type) => ({ ...type, default_deduction: type.default_deduction && Number(type.default_deduction) })) : [],
      }) }),
      leaves: async () => ({ leaveTypes: access.system.view ? await db.leave_types.findMany({ orderBy: { id: 'asc' } }) : [] }),
      attendance: async () => ({ shifts: access.shifts.view ? (await db.shifts.findMany({ orderBy: byName })).map(shiftRow) : [], workSites: access.workSites.view ? await this.sites.data() : null }),
      salaries: async () => ({ schemas: access.payroll.view ? await this.lists.schemas() : [] }),
      insurance: async () => ({ plans: access.system.view ? await this.lists.medicalPlans() : [] }),
      ...(access.recruitment.view && { recruitment: async () => ({ openings: await this.lists.openings() }) }),
    };
    const categories = Object.keys(tabs);
    const category = categories.includes(asked('category')) ? asked('category') : categories[0]!;
    const fields = await Promise.all(FIELDS.map(async ({ value, options = {}, min = null, max = null, ...field }) => {
      const saved = await setting(`hr.${field.name}`);
      return { ...field, options: Object.entries(options).map(([key, title]) => ({ value: key, title })), min, max, value: saved === undefined ? value : saved };
    }));
    return this.web.page('HR/Settings', { categories, category, access, data: await tabs[category]!(), fields });
  }
}
