import { randomUUID } from 'node:crypto';
import { Controller, Delete, Get, Param, Patch, Post, Res } from '@nestjs/common';
import { project_chat_messages, project_chat_participant_states, projects } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { RateLimiter } from '../../auth/rate-limiter';
import { Broadcasts } from '../../common/broadcasts';
import { context, currentUser, web } from '../../common/context';
import { amount, between, integer, list, nullable, oneOf, required, string, text, validForm } from '../../common/fields';
import { NotificationsService } from '../../common/notifications.service';
import { PublicFiles } from '../../common/public-files';
import { file, maxKilobytes, Upload } from '../../common/uploads';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { NotFound, Refused, TooManyRequests } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { ClientRecords } from '../clients/records.service';
import { asked, flagged } from '../inventory/lookups';
import { Projects } from './projects.service';

const MOST = 10_000;
const A_MINUTE = 360;
const TYPING_SECONDS = 6;
const KINDS: Record<string, string[]> = {
  image: ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], video: ['video/mp4', 'video/webm', 'video/quicktime'], audio: ['audio/webm', 'audio/ogg', 'audio/mpeg', 'audio/mp4', 'audio/wav', 'audio/x-wav'],
  file: ['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'text/plain'],
};
const IN_SHORT: Record<string, string> = { image: 'صورة', video: 'فيديو', audio: 'رسالة صوتية', location: 'موقع' };
type Typing = Record<string, { name: string; exp: number }>;

/** The conversation inside a project's page: App\Http\Controllers\Work\ProjectChatController. */
@Controller('projects/:id/chat')
@Screen('signed-in')
@RequirePermission('work.projects.view')
export class ProjectChatController {
  constructor(
    private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly projects: Projects, private readonly files: PublicFiles, private readonly notifications: NotificationsService, private readonly broadcasts: Broadcasts,
    private readonly limiter: RateLimiter, private readonly records: ClientRecords,
  ) {}

  private async open(id: string): Promise<projects> {
    if (this.limiter.hit(`chat:${context().company?.slug ?? ''}:${currentUser().id}`, A_MINUTE) < 0) throw new TooManyRequests(A_MINUTE);
    return this.projects.open(id);
  }
  private states = (projectId: bigint) => this.prisma.db.project_chat_participant_states.findMany({ where: { project_id: projectId } });
  private refuse = (message: string) => this.web.json({ message }, 422);
  private iso = (time: Date | null) => time && this.projects.iso(time);

  private async shown(rows: project_chat_messages[], states: project_chat_participant_states[]) {
    const me = currentUser().id;
    const people = await context().db.users.findMany({ where: { id: { in: [...new Set(rows.map((row) => row.user_id))] }, deleted_at: null }, select: { id: true, name: true, profile_picture: true } });
    return rows.map((row) => {
      const others = states.filter((state) => state.user_id !== row.user_id);
      return {
        id: row.id, project_id: row.project_id, user_id: row.user_id, user: people.find((person) => person.id === row.user_id) ?? null, type: row.type, body: row.body, meta: row.meta,
        file: row.file_path ? { url: `/storage/${row.file_path.replaceAll('\\', '/').replace(/^\/+/, '')}`, original_filename: row.original_filename, mime_type: row.mime_type, size: row.file_size } : null,
        edited_at: this.iso(row.edited_at), created_at: this.iso(row.created_at),
        receipts: row.user_id === me ? { delivered_to_all: others.every((state) => (state.last_delivered_message_id ?? 0n) >= row.id), seen_by_all: others.every((state) => (state.last_read_message_id ?? 0n) >= row.id) } : null,
      };
    });
  }

  @Get('messages')
  async index(@Param('id') id: string, @Res() _res: Response) {
    const project = await this.open(id);
    const number = (name: string) => { const given = parseInt(asked(name), 10); return given > 0 ? given : 0; };
    const take = Math.min(Math.max(asked('per_page') ? parseInt(asked('per_page'), 10) || 0 : 40, 1), 100);
    const [after, before, delivered] = [number('after_id'), number('before_id'), number('delivered_up_to')];
    if (delivered) await this.moveOn(project.id, { last_delivered_message_id: BigInt(delivered) });
    const where = { project_id: project.id, ...(after ? { id: { gt: BigInt(after) } } : before ? { id: { lt: BigInt(before) } } : {}) };
    const rows = await this.prisma.db.project_chat_messages.findMany({ where, orderBy: { id: after ? 'asc' : 'desc' }, take });
    if (!after) rows.reverse();
    return this.web.json({ messages: await this.shown(rows, rows.some((row) => row.user_id === currentUser().id) ? await this.states(project.id) : []), typing: flagged(asked('skip_typing')) ? [] : await this.typists(project.id) });
  }

  @Post('messages')
  async store(@Param('id') id: string, @Res() _res: Response) {
    const project = await this.open(id);
    const form = await validForm({
      type: required(string(), oneOf('text', 'image', 'video', 'audio', 'file', 'location')), body: nullable(string(MOST)), meta: nullable(list), 'meta.lat': nullable(amount(-Infinity, Infinity)), 'meta.lng': nullable(amount(-Infinity, Infinity)), 'meta.label': nullable(string(500)),
    });
    const type = text(form.type);
    const given = (form.meta ?? null) as Record<string, unknown> | null;
    const meta = given && Object.fromEntries(['lat', 'lng', 'label'].filter((key) => given[key] !== undefined).map((key) => [key, given[key]]));
    const body = form.body === undefined || form.body === null ? null : text(form.body).trim();
    if (type === 'location' && ((meta?.lat ?? null) === null || (meta?.lng ?? null) === null)) return this.refuse('الموقع يتطلب خط عرض وطول.');
    if (type === 'text' && !body) return this.refuse('نص الرسالة مطلوب.');
    return this.say(project, { type, body, ...(meta && Object.keys(meta).length ? { meta } : {}) });
  }

  @Post('upload')
  async upload(@Param('id') id: string, @Res() _res: Response) {
    const project = await this.open(id);
    const form = await validForm({ type: required(string(), oneOf(...Object.keys(KINDS))), file: required(file, maxKilobytes(51_200)), caption: nullable(string(MOST)) });
    const [type, sent] = [text(form.type), form.file as Upload];
    if (!KINDS[type]!.includes(sent.mime)) return this.refuse('نوع الملف غير مسموح.');
    // The folder is open to the web, so the name ends as the contents say: a text called page.html stays a text.
    const ending = /^[a-z0-9]{1,8}$/i.test(sent.extension) && !/^(x?html?|shtml|svgz?|xml|m?js|php\d?|phtml|phar)$/i.test(sent.extension) ? sent.extension.toLowerCase() : sent.kind || 'bin';
    const path = await this.files.keep(sent, `project-chat/${project.id}`, `${randomUUID()}.${ending}`);
    try {
      return await this.say(project, { type, body: form.caption ? text(form.caption).trim() : null, file_path: path, original_filename: sent.name, mime_type: sent.mime, file_size: BigInt(sent.size) });
    } catch (error) { await this.files.remove(path); throw error; }
  }

  private async say(project: projects, data: Partial<Pick<project_chat_messages, 'body' | 'file_path' | 'original_filename' | 'mime_type' | 'file_size'>> & { type: string; meta?: object }) {
    const now = this.projects.now();
    const message = await this.prisma.db.project_chat_messages.create({ data: { ...data, project_id: project.id, user_id: currentUser().id, created_at: now, updated_at: now } });
    await this.tell(project, message);
    await this.changed(project.id, 'sync');
    return this.web.json({ message: (await this.shown([message], await this.states(project.id)))[0] }, 201);
  }

  private async mine(projectId: bigint, id: string, refusal: string): Promise<project_chat_messages> {
    const message = await this.prisma.db.project_chat_messages.findFirst({ where: { id: BigInt(id), project_id: projectId } });
    if (!message) throw new NotFound();
    if (message.user_id !== currentUser().id) throw new Refused(refusal);
    return message;
  }
  @Patch('messages/:message')
  async update(@Param('id') id: string, @Param('message') messageId: string, @Res() _res: Response) {
    const project = await this.open(id);
    const message = await this.mine(project.id, messageId, 'لا يمكن تعديل رسالة مستخدم آخر.');
    if (message.type !== 'text') return this.refuse('يمكن تعديل الرسائل النصية فقط.');
    const form = await validForm({ body: required(string(MOST)) });
    const now = this.projects.now();
    const saved = await context().db.project_chat_messages.update({ where: { id: message.id }, data: { body: text(form.body).trim(), edited_at: now, updated_at: now } });
    await this.changed(project.id, 'sync');
    return this.web.json({ message: (await this.shown([saved], await this.states(project.id)))[0] });
  }
  @Delete('messages/:message')
  async destroy(@Param('id') id: string, @Param('message') messageId: string, @Res() _res: Response) {
    const project = await this.open(id);
    const message = await this.mine(project.id, messageId, 'لا يمكن حذف رسالة مستخدم آخر.');
    const now = this.projects.now();
    await context().db.project_chat_messages.update({ where: { id: message.id }, data: { deleted_at: now, updated_at: now } });
    await this.files.remove(message.file_path);
    await this.changed(project.id, 'deleted', message.id);
    return this.web.json({ ok: true });
  }

  /** How far this user has read. It never goes back. */
  @Post('state')
  async state(@Param('id') id: string, @Res() _res: Response) {
    const project = await this.open(id);
    const form = await validForm({ last_read_message_id: nullable(integer, between(0, Infinity)), last_delivered_message_id: nullable(integer, between(0, Infinity)) });
    const at = (field: string) => (text(form[field]) ? { [field]: BigInt(text(form[field])) } : {});
    await this.moveOn(project.id, { ...at('last_read_message_id'), ...at('last_delivered_message_id') });
    return this.web.json({ ok: true });
  }
  private async moveOn(projectId: bigint, to: { last_read_message_id?: bigint; last_delivered_message_id?: bigint }) {
    if (!Object.keys(to).length) return;
    const { id: userId, tenantId } = currentUser();
    const { last_read_message_id: read = null, last_delivered_message_id: delivered = null } = to;
    const now = this.projects.now();
    // In one statement: two open tabs may report at once.
    await context().db.$executeRaw`insert into project_chat_participant_states as s (tenant_id, project_id, user_id, last_read_message_id, last_delivered_message_id, created_at, updated_at) values (${tenantId}, ${projectId}, ${userId}, ${read}, ${delivered}, ${now}, ${now})
      on conflict (project_id, user_id) do update set last_read_message_id = greatest(s.last_read_message_id, excluded.last_read_message_id), last_delivered_message_id = greatest(s.last_delivered_message_id, excluded.last_delivered_message_id), updated_at = excluded.updated_at
      where s.last_read_message_id is distinct from greatest(s.last_read_message_id, excluded.last_read_message_id) or s.last_delivered_message_id is distinct from greatest(s.last_delivered_message_id, excluded.last_delivered_message_id)`;
  }

  private key = (projectId: bigint) => `project_chat_typing:${projectId}`;
  private async typingNow(projectId: bigint): Promise<Typing> {
    const held = await web().cache.load(this.key(projectId));
    const now = Math.floor(Date.now() / 1000);
    return Object.fromEntries(Object.entries((held ?? {}) as unknown as Typing).filter(([, row]) => row.exp >= now));
  }
  private typists = async (projectId: bigint) => Object.entries(await this.typingNow(projectId)).filter(([id]) => id !== String(currentUser().id)).map(([id, { name }]) => ({ user_id: Number(id), name }));
  @Post('typing')
  async typing(@Param('id') id: string, @Res() _res: Response) {
    const project = await this.open(id);
    const { id: me } = currentUser();
    const { name } = await context().db.users.findUniqueOrThrow({ where: { id: me }, select: { name: true } });
    await web().cache.put(this.key(project.id), { ...(await this.typingNow(project.id)), [String(me)]: { name, exp: Math.floor(Date.now() / 1000) + TYPING_SECONDS } }, TYPING_SECONDS * 2);
    return this.web.json({ ok: true });
  }

  private changed = (projectId: bigint, type: 'sync' | 'deleted', messageId: bigint | null = null) => this.broadcasts.send(`project-chat.${projectId}`, 'room.updated', { type, message_id: messageId === null ? null : Number(messageId), project_id: Number(projectId) });
  /** The manager, the team and the client, but for whoever turned this off. */
  private async tell(project: projects, message: project_chat_messages) {
    const { db } = context();
    const [team, client] = await Promise.all([
      db.project_user.findMany({ where: { project_id: project.id }, select: { user_id: true } }), project.client_id ? db.clients.findFirst({ where: { id: project.client_id, deleted_at: null } }) : null,
    ]);
    const portal = client && (await this.records.portalUser(client));
    const me = currentUser().id;
    const wanted = [...new Set([project.project_manager_id, ...team.map((row) => row.user_id), portal?.id ?? null])].filter((id): id is bigint => id !== null && id !== me);
    const people = await db.users.findMany({ where: { id: { in: wanted }, deleted_at: null }, select: { id: true, notify_project_chat: true } });
    const { name } = await db.users.findUniqueOrThrow({ where: { id: me }, select: { name: true } });
    const words = [...(message.body ?? '')];
    const preview = message.type === 'text' ? (words.length > 120 ? `${words.slice(0, 120).join('').trimEnd()}...` : words.join('')) : message.type === 'file' ? `مرفق: ${message.original_filename ?? 'ملف'}` : IN_SHORT[message.type]!;
    await this.notifications.send(people.filter((person) => (person.notify_project_chat ?? true)).map((person) => person.id), {
      type: 'activity', title: `محادثة المشروع: ${project.name}`, message: `${name}: ${preview}`, path: `/projects/${project.id}`, label: 'فتح المحادثة', meta: { source: 'project_chat', project_id: Number(project.id), message_id: Number(message.id) },
    });
  }
}
