import { Injectable } from '@nestjs/common';
import { context } from '../../common/context';
import { DEPARTMENTS, defaultStages, isBaseStage, STAGE_DEPARTMENTS, STAGE_LABELS, STAGES, StagedClient, Stages, stagesOf, Stage } from './stages';

/** Set by hand: this stage follows no department, whatever the code says. */
export const NO_DEPARTMENT = 'none';
type Reader = Pick<ReturnType<typeof context>['db'], 'workflow_stages'>;
// Named by the work: «موظف حصر الكميات» is not taken for the department, and two roles named «موظف» are told apart.
const ROLE_TITLES: Record<string, string> = { technical_office: 'موظف حصر الكميات', staff: 'موظف إداري' };

/** Reads the company's journey. A company that never changed it has no rows, and follows the code. */
@Injectable()
export class StagesService {
  async all(tenantId: bigint | null, db: Reader = context().db): Promise<Stages> {
    const rows = tenantId === null ? [] : await db.workflow_stages.findMany({ where: { tenant_id: tenantId }, orderBy: [{ position: 'asc' }, { id: 'asc' }] });
    if (!rows.length) return defaultStages();
    return Object.fromEntries(rows.map((row) => {
      const config = (row.config ?? {}) as Partial<Pick<Stage, 'fields' | 'conditions'>>;
      return [row.key, {
        client_id: row.client_id, name: row.name, role: STAGES[row.key] ?? row.role, active: row.active, merged_into: row.merged_into, icon: row.icon,
        department: row.department === NO_DEPARTMENT ? null : row.department ?? STAGE_DEPARTMENTS[row.key] ?? null, fields: config.fields ?? [], conditions: config.conditions ?? {},
      }];
    }));
  }

  of = async (client: StagedClient, db?: Reader) => stagesOf(await this.all(client.tenant_id, db), client);

  /** The name used in the log and in messages: a built-in stage keeps its first name there, because hiding amounts depends on it. */
  logLabel = (all: Stages, stage: string) => (isBaseStage(stage) ? STAGE_LABELS[stage]! : all[stage]?.name ?? stage);

  /** Roles that can do a stage, with the department each works under. */
  async roleChoices() {
    const roles = await context().db.roles.findMany({ where: { is_active: true, slug: { not: 'client' }, deleted_at: null }, orderBy: { id: 'asc' }, select: { slug: true, name: true, name_ar: true } });
    const department = (slug: string) => Object.keys(DEPARTMENTS).find((key) => DEPARTMENTS[key]!.roles.includes(slug)) ?? null;
    return roles.map(({ slug, name, name_ar }) => ({ value: slug, title: ROLE_TITLES[slug] ?? (name_ar || name), department: department(slug) }));
  }
}
