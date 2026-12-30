/** The client's journey, from App\Services\ClientWorkflowService. Each stage has the job role that does it. */
export const STAGES: Record<string, string> = {
  data: 'moderator', booking: 'sales', visit: 'site_engineer', design2d: 'designer_2d', meeting: 'owner_secretary', price3d: 'accountant',
  design3d: 'designer_3d', shop_drawing: 'technical_office', materials: 'technical_office', boq_pricing: 'accountant', offer: 'accountant',
};
export const isBaseStage = (key: string) => Object.hasOwn(STAGES, key);
export const STAGE_LABELS: Record<string, string> = {
  data: 'بيانات', booking: 'اتفاق على معاينة', visit: 'معاينة', design2d: 'تصميم 2D', meeting: 'اجتماع المالك', price3d: 'عرض سعر 3D',
  design3d: 'تصميم 3D', shop_drawing: 'شوب دروينج', materials: 'حصر الكمية', boq_pricing: 'التسعير', offer: 'العرض',
};
/** All amounts: hidden from anyone who may not see figures. */
export const HIDDEN_FROM_BLIND = ['boq_pricing', 'offer'];
export const MONEY_STAGES = ['price3d', ...HIDDEN_FROM_BLIND];
export const COST_TYPES: Record<string, string> = { cost_plus: 'Cost Plus', boq: 'BOQ' };
/** What the client already has decides where their journey starts. */
export const ENTRIES: Record<string, { stage: string; label: string }> = {
  '2d': { stage: 'meeting', label: 'معاه تصميم 2D سليم' }, '2d3d': { stage: 'materials', label: 'معاه تصميم 2D و3D سليم' }, visit: { stage: 'booking', label: 'معاه تصميم محتاج معاينة' },
};
/** A stage goes to the department's manager, who hands it to one of these roles. */
export const DEPARTMENTS: Record<string, { label: string; permission: string; roles: string[] }> = {
  technical_office: { label: 'المكتب الفني', permission: 'workflow.manager.technical_office', roles: ['site_engineer', 'designer_2d', 'designer_3d', 'technical_office'] },
  accounts: { label: 'الحسابات', permission: 'workflow.manager.accounts', roles: ['accountant'] },
};
export const STAGE_DEPARTMENTS: Record<string, string> = {
  visit: 'technical_office', design2d: 'technical_office', design3d: 'technical_office', shop_drawing: 'technical_office', materials: 'technical_office', price3d: 'accounts', boq_pricing: 'accounts', offer: 'accounts',
};
/** The older list of steps on the client's file. */
export const JOURNEY: Record<string, string> = { site_visit: 'معاينة', design: 'تصميم 2D/3D', drawings: 'لوحات ومقاسات', pricing: 'تسعير', boq: 'مقايسة' };

export const FIELD_TYPES: Record<string, string> = {
  files: 'ملفات (صور / PDF / تصميم)', video: 'فيديو', datetime: 'تاريخ ووقت', location: 'موقع', text: 'نص', link: 'لينك',
  number: 'رقم (للتسجيل فقط)', money: 'مبلغ (يسمع في الحسابات)', choice: 'اختيار من قائمة', checkbox: 'مربع تأكيد',
};
export const FIELD_STATES: Record<string, string> = { required: 'إلزامي', optional: 'اختياري', hidden: 'مخفي' };
/** Built-in conditions for finishing a stage. Settings can rename them or turn them off. */
export const CONDITIONS: Record<string, Record<string, string>> = {
  visit: { visit_fee: 'تسجيل رسوم المعاينة', inspection_card: 'بطاقة المعاينة' }, design2d: { approval_2d: 'موافقة العميل على تصميم 2D' },
  meeting: { meeting: 'موعد الاجتماع وتأكيد انعقاده وطريقة التسعير' }, price3d: { payment_3d: 'دفع العميل لعرض سعر 3D' }, design3d: { approval_3d: 'موافقة العميل على تصميم 3D' },
  materials: { materials: 'حصر الخامات وربط الناقص بأوامر توريد' }, boq_pricing: { boq_priced: 'تسعير بنود المقايسة' }, offer: { offer_sent: 'عرض سعر وإرساله للعميل' },
};
export const SENSITIVE = ['visit_fee', 'payment_3d', 'approval_2d', 'approval_3d'];
export const choices = (map: Record<string, string>) => Object.entries(map).map(([value, title]) => ({ value, title }));

export interface StageField { id: string; label: string; type: string; state: string; options: string[] }
export interface Stage {
  client_id: bigint | null; name: string; role: string | null; active: boolean; merged_into: string | null; icon: string | null; department: string | null;
  fields: StageField[]; conditions: Record<string, { label?: string; off?: boolean }>;
}
/** In journey order. */
export type Stages = Record<string, Stage>;
export interface StageOverrides { order?: string[]; names?: Record<string, string>; icons?: Record<string, string>; state?: Record<string, { active: boolean; merged_into: string | null }> }
export interface StagedClient { id: bigint; tenant_id: bigint | null; stage_overrides: unknown }

export const defaultStages = (): Stages => Object.fromEntries(Object.entries(STAGES).map(([key, role]) => [key, {
  client_id: null, name: STAGE_LABELS[key]!, role, active: true, merged_into: null, icon: null, department: STAGE_DEPARTMENTS[key] ?? null, fields: [], conditions: {},
}]));

/** The shared stages and this client's own, in the default order. */
export const defaultFor = (all: Stages, client: StagedClient): Stages => Object.fromEntries(Object.entries(all).filter(([, stage]) => stage.client_id === null || stage.client_id === client.id));

/** The client's journey with its own order, names, and removed or merged stages. */
export function stagesOf(shared: Stages, client: StagedClient): Stages {
  let all = defaultFor(shared, client);
  const { order = [], names = {}, icons = {}, state = {} } = (client.stage_overrides ?? {}) as StageOverrides;
  if (order.length) {
    const keys = order.filter((key) => key in all);
    // A stage added after the client's order was set follows the one before it in the default order.
    let previous: string | null = null;
    for (const key of Object.keys(all)) {
      if (!keys.includes(key)) keys.splice(previous === null ? 0 : keys.indexOf(previous) + 1, 0, key);
      previous = key;
    }
    const unsorted = all;
    all = Object.fromEntries(keys.map((key) => [key, unsorted[key]!]));
  }
  const change = (key: string, values: Partial<Stage>) => { if (all[key]) all[key] = { ...all[key], ...values }; };
  for (const [key, name] of Object.entries(names)) change(key, { name });
  for (const [key, icon] of Object.entries(icons)) change(key, { icon });
  for (const [key, { active, merged_into }] of Object.entries(state)) change(key, { active, merged_into });
  return all;
}

export const activeStages = (stages: Stages) => Object.keys(stages).filter((key) => stages[key]!.active);
/** Shared stages in use. */
export const flowOf = (all: Stages): Stages => Object.fromEntries(Object.entries(all).filter(([, stage]) => stage.active && stage.client_id === null));

/** Stages merged into this one, directly or through another. */
export const mergedInto = (stages: Stages, key: string) => Object.keys(stages).filter((from) => {
  for (let next = stages[from]!.merged_into; next; next = stages[next]?.merged_into ?? null) if (next === key) return true;
  return false;
});

/** Stages up to and including this one. An unknown one counts as the visit booking. */
export function stagesUpTo(all: Stages, stage: string) {
  const keys = Object.keys(all);
  return keys.slice(0, keys.indexOf(stage in all ? stage : 'booking') + 1);
}

export interface Assignment { id: bigint; stage: string; user_id: bigint | null; completed_at: Date | null; meta: unknown }
export const metaOf = (assignment: { meta: unknown } | null | undefined) => (assignment?.meta ?? {}) as Record<string, unknown>;

/** The open stage, 'done' at the end of the journey, or null. */
export function currentStage(assignments: Pick<Assignment, 'id' | 'stage' | 'completed_at' | 'meta'>[]): string | null {
  const last = assignments.reduce<(typeof assignments)[number] | null>((a, b) => (a && a.id > b.id ? a : b), null);
  if (!last) return null;
  if (!last.completed_at) return last.stage;
  // An offer closed without being sent means the client was lost, not that the journey ended.
  const meta = metaOf(last);
  return meta.finished || (last.stage === 'offer' && meta.sent_to_client) ? 'done' : null;
}
