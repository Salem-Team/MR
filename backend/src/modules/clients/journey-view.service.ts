import { Injectable } from '@nestjs/common';
import type { client_assignments, client_documents } from '@prisma/client';
import { context, currentUser, web } from '../../common/context';
import { float } from '../../common/numbers';
import { TenantPrisma } from '../../prisma/databases';
import { NAMED } from '../crm/people';
import { mayEndJourney, maySetLocation } from './client-actions.controller';
import { ClientScope } from './client-scope';
import { fileUrl } from './documents';
import { Journey, JourneyService, mayConfirmFees, mayReassign, Meta } from './journey.service';
import { stageAbilities } from './stage-editor.service';
import { COST_TYPES, HIDDEN_FROM_BLIND, isBaseStage, JOURNEY, metaOf, STAGE_LABELS, STAGES } from './stages';
import { StagesService } from './stages.service';
import { departmentChoices, fieldChoices } from './workflow-stages.controller';

const FILE_TYPES: Record<string, string[]> = { visit: ['فيديو', 'رسم كروكي'], design2d: ['2d'] };
/** The files a stage is known by: visits and 2D designs also have types of their own. */
const fileTypes = (key: string) => (isBaseStage(key) ? [STAGE_LABELS[key]!, ...(FILE_TYPES[key] ?? [])] : []);
const filled = (value: unknown) => value !== null && value !== undefined;
const ACTIONS = ['view', 'act', 'note', 'reassign', 'rewind'] as const;

/** The journey as the client's file shows it to one user: only the stages and amounts they may see. */
@Injectable()
export class JourneyView {
  constructor(private readonly prisma: TenantPrisma, private readonly scope: ClientScope, private readonly journeys: JourneyService, private readonly stages: StagesService) {}

  permissions = (journey: Journey) => {
    const user = currentUser();
    return Object.fromEntries(journey.keys.map((key) => [key, ACTIONS.filter((action) => (action === 'reassign' || action === 'rewind' ? user.canStage(key, action) : journey.can(user, key, action)))]));
  };
  mayWork(journey: Journey) {
    const user = currentUser();
    return user.isAdmin || journey.rows.some((row) => !row.completed_at && journey.holds(user, row) && journey.can(user, row.stage, 'act'));
  }

  /** The BOQ or cost plus contract of this client, or the page that starts one. null for anyone who may not see contracts. */
  async contractUrl({ client, meeting }: Journey): Promise<string | null> {
    const user = currentUser();
    if (user.isPortalClient || user.isMoneyBlind || !user.can('work.contracts.view')) return null;
    const type = meeting.cost_type === 'cost_plus' ? 'cost_plus' : 'boq';
    const contract = await this.prisma.db.contracts.findFirst({ where: { client_id: client.id, execution_type: type }, orderBy: { id: 'desc' }, select: { id: true } });
    if (contract) return `${web().origin}/work/contracts/${contract.id}/boq-document`;
    return user.can('work.contracts.create') ? `${web().origin}/work/boq-contract/${client.id}` : null;
  }

  /** A stage closed without being done: sent back, or skipped. Rows from before that was marked are told by the order of the stages. */
  private wentBack(rows: client_assignments[]) {
    const order = Object.keys(STAGES);
    const place = (stage: string, unknown: number) => (isBaseStage(stage) ? order.indexOf(stage) : unknown);
    return new Set(rows.filter((row, i) => {
      const { sent_to_client: sent, returned } = metaOf(row);
      if (sent) return false;
      const next = rows[i + 1];
      return filled(returned) ? Boolean(returned) : next !== undefined && place(next.stage, 99) < place(row.stage, 0);
    }).map((row) => row.id));
  }

  /** What was written in a stage's own fields; files come with their names and addresses. */
  values(journey: Journey, row: client_assignments, files: client_documents[]) {
    const user = currentUser();
    if (!journey.can(user, row.stage, 'view')) return {};
    // Whoever holds the stage wrote the amount down.
    const seesMoney = !user.isMoneyBlind || row.user_id === user.id;
    const held = (metaOf(row).fields ?? {}) as Meta;
    return Object.fromEntries(this.fields(journey, row.stage).filter((field) => field.type !== 'money' || seesMoney).map(({ id, type }) => [id, ['files', 'video'].includes(type)
      ? Object.values(held[id] ?? {}).map((key) => files.find((file) => Number(file.id) === Number(key))).filter((file) => file !== undefined).map((file) => ({ id: file.id, name: file.name, url: fileUrl(file.file_path) }))
      : held[id] ?? null]));
  }
  fields = (journey: Journey, stage: string) => (journey.all[stage]?.fields ?? []).filter((field) => field.state !== 'hidden');

  async workflow(journey: Journey) {
    const { client, stages, open, rows, all } = journey;
    const user = currentUser();
    const { db } = this.prisma;
    const visible = journey.visible(user);
    const privileged = mayReassign(user);
    const holdsOpen = Boolean(open) && journey.holds(user);
    const lastActive = journey.keys.findLast((key) => stages[key]!.active);
    const merged = Object.fromEntries(visible.map((key) => [key, journey.merged(key).filter((from) => user.seesOffer || !HIDDEN_FROM_BLIND.includes(from))]));
    const can = stageAbilities(user);
    const back = this.wentBack(rows);
    const fileIds = rows.flatMap((row) => Object.values((metaOf(row).fields ?? {}) as Meta).filter((value): value is object => value !== null && typeof value === 'object').flatMap((value) => Object.values(value) as unknown[])).filter((id) => /^\d{1,18}$/.test(String(id))).map((id) => BigInt(id as string));
    const { meeting, current } = journey;
    const attendee = meeting.attendee_id ? BigInt(meeting.attendee_id as string) : null;
    const [roles, files, people, notes, abilities, candidates, attendees, sitsIn, price3d, contract, quote, signed] = await Promise.all([
      context().db.roles.findMany({ where: { deleted_at: null }, select: { slug: true, name: true, name_ar: true } }),
      fileIds.length ? context().db.client_documents.findMany({ where: { client_id: client.id, id: { in: fileIds } } }) : [],
      db.users.findMany({ where: { id: { in: rows.map((row) => row.user_id).filter((id) => id !== null) } }, select: NAMED }),
      context().db.client_activities.findMany({ where: { client_id: client.id, action: 'stage_note', new_value: { in: [...visible, ...Object.values(merged).flat()] } }, orderBy: { id: 'desc' } }),
      Object.values(can).includes(true) ? this.stages.roleChoices() : null,
      open ? this.journeys.candidates(context().db, journey, user) : null,
      open?.stage === 'meeting' ? this.journeys.attendees(client.tenant_id) : [],
      attendee === null ? null : context().db.users.findFirst({ where: { id: attendee, deleted_at: null }, select: { name: true } }),
      this.price3d(journey), this.contractUrl(journey), visible.includes('offer') ? this.journeys.hasOfferDocument(journey) : false,
      db.contracts.count({ where: { client_id: client.id, status: 'active', execution_type: { not: null } } }),
    ]);
    const writers = await db.users.findMany({ where: { id: { in: notes.map((note) => note.user_id).filter((id) => id !== null) } }, select: NAMED });
    const nameIn = (list: { id: bigint; name: string }[], id: bigint | null) => list.find((person) => person.id === id)?.name ?? null;
    const title = (slug: string | null) => { const role = roles.find((r) => r.slug === slug); return role ? role.name_ar || role.name : null; };
    return {
      steps: visible.map((key) => {
        const stage = stages[key]!;
        const isOpen = open?.stage === key;
        return {
          key, own: stage.client_id !== null, label: stage.name, icon: stage.icon, role: stage.role, department: stage.department, role_title: title(stage.role), last: key === lastActive, passed: journey.passed.includes(key),
          file_type: isBaseStage(key) ? STAGE_LABELS[key] : null, fields: this.fields(journey, key), off: Object.entries(all[key]?.conditions ?? {}).filter(([, condition]) => condition.off).map(([name]) => name),
          can_fill: isOpen && journey.can(user, key, 'act') && (user.isAdmin || holdsOpen), merged_keys: merged[key], file_types: [key, ...merged[key]!].flatMap(fileTypes),
          can_upload: isBaseStage(key) && (privileged || (isOpen && holdsOpen)),
        };
      }),
      stage_admin: abilities && {
        can, ...fieldChoices(), departments: departmentChoices(), roles: abilities,
        // One that was added and then removed is gone for good.
        removed: Object.entries(stages).filter(([key, stage]) => !stage.active && isBaseStage(key)).map(([key, { name }]) => ({ key, label: name })),
      },
      assignments: rows.filter((row) => visible.includes(row.stage)).map((row) => ({
        stage: row.stage, user: nameIn(people, row.user_id), assigned_at: row.assigned_at && this.scope.iso(row.assigned_at), completed_at: row.completed_at && this.scope.iso(row.completed_at),
        sent: Boolean(metaOf(row).sent_to_client), returned: back.has(row.id), values: this.values(journey, row, files),
      })),
      stage_notes: notes.map((note) => ({ id: note.id, stage: note.new_value, note: note.old_value, user: nameIn(writers, note.user_id), created_at: note.created_at && this.scope.iso(note.created_at) })),
      can_end: open !== null && mayEndJourney(user), current_stage: current, current_stage_label: current === 'done' ? 'مكتمل' : (current && stages[current]?.name) || null,
      next_stage: open && journey.can(user, open.stage, 'act') ? await this.next(journey, open.stage) : null, assign_candidates: candidates,
      visit_at: metaOf(journey.last('booking')).visit_at ?? null, visit_location: client.visit_location, can_set_location: maySetLocation(journey, user), visit_fee: this.visitFee(journey), price3d,
      meeting: { can_record: open?.stage === 'meeting' && (privileged || holdsOpen), attendees, attendee_name: sitsIn?.name ?? null, ...meeting },
      contract_url: (current === 'offer' || current === 'done') && String(meeting.cost_type) in COST_TYPES && contract ? `${web().origin}/work/boq-contract/${client.id}` : null,
      offer_ready: visible.includes('offer') ? { quote, boq: journey.isBoq, contracted: signed > 0 } : null,
    };
  }
  private next(journey: Journey, stage: string) {
    const key = journey.next(stage);
    return key && this.journeys.handover(journey, key);
  }

  private visitFee(journey: Journey) {
    const user = currentUser();
    const meta = metaOf(journey.visitFee);
    const seesAmount = !user.isMoneyBlind || [meta.fee_holder, meta.fee_by].some((id) => filled(id) && Number(id) === Number(user.id));
    const settled = Boolean(meta.fee_confirmed_at);
    return {
      recorded: filled(meta.fee_amount), confirmed: settled, free: Boolean(meta.fee_free), amount: seesAmount && filled(meta.fee_amount) ? float(meta.fee_amount) : null,
      can_record: !settled && (!meta.fee_free || user.isAdmin) && this.journeys.mayReview(journey, user), can_waive: !settled && !meta.fee_free && user.isAdmin,
    };
  }

  private async price3d(journey: Journey) {
    const user = currentUser();
    const meta = metaOf(journey.price3d);
    // The 3D offer is the quote that carries the design's contents.
    const [quote] = await context().db.$queryRaw<{ id: bigint; total: number }[]>`select id, total::float8 total from price_quotes where client_id = ${journey.client.id} and deleted_at is null and ${this.scope.own('price_quotes')} and offer is not null order by id desc limit 1`;
    // Until the price is written down, the offer's total is suggested.
    const amount = filled(meta.price_amount) ? float(meta.price_amount) : quote?.total || null;
    return {
      recorded: filled(meta.price_amount), paid: Boolean(meta.paid_at), amount: user.isMoneyBlind ? null : amount, can_record: journey.open?.stage === 'price3d' && !meta.paid_at && mayConfirmFees(user),
      quote_id: user.can('finance.price_quotes.view') ? quote?.id ?? null : null, can_create_quote: user.can('finance.price_quotes.create') && user.can('finance.price_quotes.offer3d'),
    };
  }

  /** The older list of steps. */
  async steps(clientId: bigint) {
    const user = currentUser();
    const rows = await this.prisma.db.client_journey_stages.findMany({ where: { client_id: clientId } });
    const hidden = [...(user.seesOffer ? [] : ['pricing']), ...(user.isMoneyBlind && !user.canBoq() ? ['boq'] : [])];
    return Object.entries(JOURNEY).filter(([key]) => !hidden.includes(key)).map(([key, label]) => {
      const row = rows.find(({ stage }) => stage === key);
      return { key, label, completed_at: row?.completed_at?.toISOString().slice(0, 10) ?? null, note: row?.note ?? null, boq_url: key === 'boq' && user.canBoq() ? `${web().origin}/leads/${clientId}/boq` : null };
    });
  }
}
