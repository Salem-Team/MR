import { Injectable } from '@nestjs/common';
import type { projects } from '@prisma/client';
import { context, currentUser } from '../../common/context';
import { truthy } from '../../common/numbers';
import { setting } from '../../common/settings';
import { TenantPrisma } from '../../prisma/databases';
import { BaseField, ClientForms, FormDefinition, normalizeForm, Saved, saveSetting } from '../crm/forms';

interface SavedStage { key: string; title?: string; visible?: unknown }
interface BaseStage { title: string; source: 'data' | 'client' | 'project' | 'manual'; visible?: boolean }
/** source: client follows the client's journey, project the status of the project, and manual is set by hand. */
export const PROJECT_STAGES: Record<string, BaseStage> = {
  data: { title: 'البيانات', source: 'data', visible: false }, visit: { title: 'المعاينة والمقاسات', source: 'client' }, design2d: { title: 'تصميم 2D', source: 'client' }, design3d: { title: 'تصميم 3D', source: 'client' },
  drawings: { title: 'اللوحات الفنية', source: 'manual' }, execution: { title: 'التنفيذ', source: 'project' }, delivery: { title: 'التسليم', source: 'project' },
};
export const STAGE_STATES = ['none', 'current', 'done'];

export const PROJECT_FIELDS: Record<string, BaseField> = {
  name: { label: 'اسم المشروع', types: ['text'], step: 'project', required: true, half: true, locked: ['visible', 'required'] },
  client_id: { label: 'العميل', types: ['client'], step: 'project', half: true },
  work_type: { label: 'نوع الأعمال', types: ['select', 'text'], step: 'project', half: true, options: ['تشطيب', 'تصميم وتنفيذ', 'تصميم فقط', 'مقاولات وإنشاءات', 'ترميم ورفع كفاءة', 'أخرى'] },
  unit_type: { label: 'نوع الوحدة', types: ['combobox', 'select', 'text'], step: 'project', half: true },
  unit_area: { label: 'المساحة (م²)', types: ['text', 'number'], step: 'project', half: true },
  site_address: { label: 'عنوان الموقع أو رابط الخريطة', types: ['text', 'textarea'], step: 'project', half: true },
  project_manager_id: { label: 'مهندس / مدير المشروع', types: ['employee'], step: 'project', half: true },
  status: { label: 'الحالة', types: ['select'], step: 'project', required: true, half: true, locked: ['required'] },
  start_date: { label: 'بداية التنفيذ', types: ['date'], step: 'project', required: true, half: true, locked: ['visible', 'required'] },
  end_date: { label: 'التسليم المتوقع', types: ['date'], step: 'project', half: true },
  'budget.honorarium': { label: 'الأتعاب', types: ['money'], step: 'project', required: true, half: true },
  'budget.fees': { label: 'الرسوم', types: ['money'], step: 'more', half: true },
  currency: { label: 'العملة', types: ['text'], step: 'more', half: true, locked: ['required'] },
  team_members: { label: 'فريق العمل', types: ['employees'], step: 'more' },
  description: { label: 'نطاق الأعمال', types: ['textarea', 'text'], step: 'more' },
  city: { label: 'المدينة / المنطقة', types: ['text'], step: 'more', half: true },
  government_entity: { label: 'الجهة المالكة', types: ['text'], step: 'more', half: true },
  code: { label: 'كود المشروع', types: ['code'], step: 'more', half: true, locked: ['required'] },
  attachments: { label: 'مرفقات المشروع', types: ['files'], step: 'more', locked: ['required'] },
  renewal_reminder_date: { label: 'تاريخ تذكير التجديد / المراجعة', types: ['date'], step: 'more', half: true, locked: ['required'], edit_only: true },
  renewal_note: { label: 'وصف التذكير', types: ['text', 'textarea'], step: 'more', half: true, locked: ['required'], edit_only: true },
};
const FORM = { steps: [{ key: 'project', title: 'بيانات المشروع' }, { key: 'more', title: 'تفاصيل أكتر' }], fields: PROJECT_FIELDS, review: false };

/** The stages of projects and their form, as the settings screens left them: App\Support\ProjectStages and ProjectForm. */
@Injectable()
export class ProjectSettings {
  constructor(private readonly prisma: TenantPrisma, private readonly forms: ClientForms) {}

  defaults = () => normalizeForm({}, FORM);
  saveForm = (db: Pick<ReturnType<typeof context>['db'], 'module_settings'>, form: Saved, now: Date) => saveSetting(db, `projects.project_form.${currentUser().tenantId ?? 0}`, normalizeForm(form, FORM), now);
  form = async (tenantId = currentUser().tenantId): Promise<FormDefinition> => normalizeForm(((await setting(`projects.project_form.${tenantId ?? 0}`)) ?? {}), FORM);
  /** Someone who may not see the budget is not asked for it. */
  async formFor(hidesBudget: boolean): Promise<FormDefinition> {
    const { fields, ...form } = await this.form();
    return { ...form, fields: fields.map((field) => (field.type !== 'money' ? field : {
      ...field, visible: field.visible && !hidesBudget,
      required: field.visible && field.required && !hidesBudget && !(field.key === 'budget.honorarium' && currentUser().can('work.projects.optional_honorarium')),
    })) };
  }
  async shownWith(project: projects) {
    const form = await this.form(project.tenant_id);
    return { labels: Object.fromEntries(form.fields.map(({ key, label }) => [key, label])), custom_values: this.forms.customValues(form, project.custom_fields) };
  }

  /** Every stage the settings lack is added at the end. */
  stages = async (tenantId: bigint | null) => this.completed(Object.values((await setting(`projects.stages.${tenantId ?? 0}`)) ?? {}) as SavedStage[]);
  completed(saved: SavedStage[]) {
    return [...saved, ...Object.keys(PROJECT_STAGES).filter((key) => !saved.some((stage) => stage.key === key)).map((key) => ({ key, title: undefined, visible: undefined }))]
      .map(({ key, title, visible }) => { const base = PROJECT_STAGES[key]; return { key, title: title ?? base?.title, custom: !base, source: base?.source ?? 'manual', visible: truthy(visible ?? base?.visible ?? true) }; });
  }
  /** The visible stages of each project and where it stands in them. What a client's journey has finished is not undone from here. */
  async stagesOf(projects: projects[]) {
    const clients = projects.flatMap(({ client_id: id }) => id ?? []);
    const finished = await this.prisma.db.client_assignments.findMany({ where: { client_id: { in: clients }, completed_at: { not: null } }, select: { client_id: true, stage: true } });
    const done = new Set(finished.map((row) => `${row.client_id}:${row.stage}`));
    return Promise.all(projects.map(async (project) => (await this.stages(project.tenant_id)).filter((stage) => stage.visible).map(({ key, title, source }) => {
      const completed = project.status === 'completed';
      const auto = source === 'data' ? (project.client_id === null ? 'none' : 'done')
        : key === 'execution' ? (completed ? 'done' : project.status === 'in_progress' ? 'current' : 'none')
          : key === 'delivery' ? (completed ? 'done' : 'none') : source === 'client' && done.has(`${project.client_id}:${key}`) ? 'done' : null;
      return { key, title, state: auto ?? (project.stage_states as Record<string, string> | null)?.[key] ?? 'none', editable: auto === null };
    })));
  }
}
