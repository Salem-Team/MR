import { Injectable } from '@nestjs/common';
import { Prisma } from '@prisma/client';
import type { CurrentUser } from '../../auth/current-user';
import { context, currentUser, web } from '../../common/context';
import { all, ClientScope, Sql } from '../clients/client-scope';
import { fileSize, fileUrl } from '../clients/documents';

const { sql, join } = Prisma;
interface Person { id: bigint; name: string; email: string | null; phone: string | null; role: string | null }
interface Project { id: bigint; name: string; code: string | null; status: string; progress: number | null; client_id: bigint | null; project_manager_id: bigint | null; manager: Person | null; team: Person[] }
interface Client { id: bigint; name: string; company: string | null; phone: string | null; email: string | null }
interface File { id: bigint; name: string; file_size: bigint; mime_type: string | null; owner: bigint; owner_name: string }
const ROLES: Record<string, string> = { superadmin: 'مدير نظام', admin: 'مدير', staff: 'موظف إداري', employee: 'موظف', hr: 'موارد بشرية', client: 'عميل', partner: 'شريك' };
const roleOf = ({ role }: Person) => ROLES[role?.toLowerCase() ?? ''] ?? (role || 'مستخدم');
const byName = (a: { name: string }, b: { name: string }) => Buffer.compare(Buffer.from(a.name), Buffer.from(b.name));
const brief = ({ id, name, code }: Pick<Project, 'id' | 'name' | 'code'>) => ({ id, name, code });
const contact = ({ id, name, email, phone }: Person) => ({ id, name, email, phone });
/** Everyone on the project but the user, each once. */
const others = ({ team, manager }: Project, me: bigint, managerFirst = false) => {
  const people = managerFirst ? [manager, ...team] : [...team, manager];
  return [...new Map(people.flatMap((person) => (person && person.id !== me ? [[person.id, person] as const] : []))).values()];
};

/** What the profile page shows of the projects its owner works on. App\Services\UserProfile*TabDataService. */
@Injectable()
export class ProfileTabs {
  constructor(private readonly scope: ClientScope) {}
  private rows = <T>(query: Sql) => context().db.$queryRaw<T[]>(query);

  private async projects({ id }: CurrentUser): Promise<Project[]> {
    const found = await this.rows<Project>(sql`select id, name, code, status, progress, client_id, project_manager_id from projects where deleted_at is null and ${this.scope.own('projects')}
      and (project_manager_id = ${id} or created_by = ${id} or exists (select 1 from project_user pu join users u on u.id = pu.user_id and u.deleted_at is null where pu.project_id = projects.id and pu.user_id = ${id})) order by id`);
    if (!found.length) return [];
    const ids = join(found.map((project) => project.id));
    const people = await this.rows<Person & { project_id: bigint }>(sql`select pu.project_id, u.id, u.name, u.email, u.phone, u.role from project_user pu join users u on u.id = pu.user_id and u.deleted_at is null where pu.project_id in (${ids}) order by pu.id`);
    const managers = await this.rows<Person>(sql`select id, name, email, phone, role from users where deleted_at is null and id in (select project_manager_id from projects where id in (${ids}))`);
    return found.map((project) => ({ ...project, team: people.filter((person) => person.project_id === project.id), manager: managers.find((person) => person.id === project.project_manager_id) ?? null }));
  }
  private async clients(projects: Project[]): Promise<Client[]> {
    const ids = [...new Set(projects.map((project) => project.client_id).filter((id) => id !== null))];
    if (!ids.length) return [];
    const found = await this.rows<Client>(sql`select id, name, company, phone, email from clients where deleted_at is null and ${this.scope.own('clients')} and id in (${join(ids)})`);
    return ids.flatMap((id) => found.find((client) => client.id === id) ?? []);
  }

  async teams(user: CurrentUser) {
    const { origin } = web();
    const projects = (await this.projects(user)).sort(byName);
    return { projects: projects.map((project) => ({
      ...brief(project), project_url: `${origin}/projects/${project.id}`, project_chat_url: `${origin}/projects/${project.id}#project-chat`, can_open_project_chat: (user.can('work.projects.view') && !user.limitedToOwnProjects) || project.project_manager_id === user.id || project.team.some((person) => person.id === user.id),
      colleagues: others(project, user.id, true).map((person) => ({ ...contact(person), role_label: person.id === project.project_manager_id ? 'مدير المشروع' : 'عضو الفريق' })),
    })) };
  }

  async work(user: CurrentUser) {
    const projects = await this.projects(user);
    const mine = await this.rows<{ id: bigint; name: string; status: string; progress: number | null; project_id: bigint | null; project: string | null; code: string | null }>(sql`
      select t.id, t.name, t.status, t.progress, p.id as project_id, p.name as project, p.code from tasks t left join projects p on p.id = t.project_id and p.deleted_at is null and ${this.scope.own('p')}
      where t.deleted_at is null and ${this.scope.own('t')} and t.assigned_to = ${user.id} order by t.id`);
    const clients = await this.clients(projects);
    const client = new Map(clients.map(({ id, name, phone, email }) => [id, { id, name, phone, email }]));
    return {
      projects: projects.map((project) => ({ ...brief(project), status: project.status, progress: project.progress, client: client.get(project.client_id!) ?? null })),
      my_tasks: mine.map(({ id, name, status, progress, project_id, project, code }) => ({ id, name, status, progress, project: project_id && { id: project_id, name: project, code } })),
      team_with_me: await this.shared(user, projects),
      contacts: clients.map(({ company, ...rest }) => ({ type: 'client', ...rest, company, label: company || rest.name })),
      documents: await this.documents(projects, mine.map((task) => task.id)),
    };
  }
  private async shared(user: CurrentUser, projects: Project[]) {
    const tasks = projects.length ? await this.rows<{ id: bigint; name: string; project_id: bigint; assigned_to: bigint }>(sql`select id, name, project_id, assigned_to from tasks where deleted_at is null and assigned_to is not null and project_id in (${join(projects.map(({ id }) => id))}) order by id`) : [];
    const people = new Map<bigint, { user: object; project_names: string[]; shared_projects: object[]; tasks_in_common: object[] }>();
    for (const project of projects) for (const person of others(project, user.id)) {
      const row = people.get(person.id) ?? { user: contact(person), project_names: [], shared_projects: [], tasks_in_common: [] };
      people.set(person.id, row);
      if (!row.project_names.includes(project.name)) row.project_names.push(project.name);
      row.shared_projects.push(brief(project));
      row.tasks_in_common.push(...tasks.filter((task) => task.project_id === project.id && task.assigned_to === person.id).map((task) => ({ task_id: task.id, task_name: task.name, project_name: project.name })));
    }
    return [...people.values()];
  }
  private async documents(projects: Project[], mine: bigint[]) {
    const { origin } = web();
    const [ids, clients] = [projects.map((project) => project.id), projects.map((project) => project.client_id).filter((id) => id !== null)];
    const file = ({ id, name, file_size, mime_type }: File, download_url: string, own = true) => ({ id, name, size: file_size, size_formatted: fileSize(file_size, own), mime_type, download_url });
    const [byTask, byProject, byClient] = await Promise.all([
      this.rows<File & { task_id: bigint; task_name: string }>(sql`select a.id, coalesce(a.original_filename, a.filename) as name, a.file_size, a.mime_type, a.task_id, t.name as task_name, p.id as owner, p.name as owner_name
        from task_attachments a join tasks t on t.id = a.task_id and t.deleted_at is null and ${this.scope.own('t')} join projects p on p.id = t.project_id and p.deleted_at is null and ${this.scope.own('p')}
        where a.task_id in (${join([0n, ...mine])}) or t.project_id in (${join([0n, ...ids])}) order by a.id`),
      this.rows<File>(sql`select a.id, coalesce(a.original_filename, a.filename) as name, a.file_size, a.mime_type, p.id as owner, p.name as owner_name from project_attachments a join projects p on p.id = a.project_id where a.design_type is null and a.project_id in (${join([0n, ...ids])}) order by a.id`),
      this.rows<File & { file_path: string }>(sql`select d.id, coalesce(d.original_filename, d.filename, d.name) as name, d.file_size, d.mime_type, d.file_path, c.id as owner, c.name as owner_name from client_documents d join clients c on c.id = d.client_id and c.deleted_at is null and ${this.scope.own('c')} where d.client_id in (${join([0n, ...clients])}) order by d.id`),
    ]);
    return {
      by_task: byTask.map((row) => ({ ...file(row, `${origin}/api/tasks/${row.task_id}/attachments/${row.id}/download`), task_id: row.task_id, project_id: row.owner, project_name: row.owner_name, task_name: row.task_name, is_my_task: mine.includes(row.task_id) })),
      by_project: byProject.map((row) => ({ ...file(row, `${origin}/projects/${row.owner}/attachments/${row.id}/download`), project_id: row.owner, project_name: row.owner_name, source: 'project' })),
      by_client: byClient.map((row) => ({ ...file(row, fileUrl(row.file_path), false), client_id: row.owner, client_name: row.owner_name, source: 'client' })),
    };
  }

  async connections(user: CurrentUser) {
    const projects = await this.projects(user);
    const listed = (shared: Project[]) => ({ shared_projects: shared.map(brief), project_names_line: shared.map(({ name }) => name).filter(Boolean).join('، ') });
    const person = (kind: string, found: Person, shared: Project[]) => ({ ...contact(found), kind, subtitle: found.email ?? '', role_label: kind === 'admin' ? roleOf(found) : 'مستخدم', ...listed(shared) });
    const people = new Map(projects.flatMap((project) => others(project, user.id)).map((found) => [found.id, found]));
    const colleagues = [...people.values()].map((found) => person('user', found, projects.filter((project) => others(project, user.id).some(({ id }) => id === found.id)))).sort(byName);
    const clients = (await this.clients(projects)).map(({ company, ...rest }) => ({ ...rest, kind: 'client', subtitle: company || 'عميل', role_label: 'عميل', ...listed(projects.filter((project) => project.client_id === rest.id)) })).sort(byName);
    const admins = (await this.rows<Person>(sql`select u.id, u.name, u.email, u.phone, u.role from users u where ${all(sql`u.deleted_at is null`, sql`u.id <> ${user.id}`, sql`u.status = 'active'`, this.scope.own('u'))}
      and (lower(coalesce(u.role, '')) in ('superadmin', 'admin') or exists (select 1 from user_role ur join roles r on r.id = ur.role_id where ur.user_id = u.id and r.slug in ('superadmin', 'admin'))) order by u.name, u.id`)).map((found) => person('admin', found, []));
    const group = (key: string, title: string, subtitle: string, icon: string, color: string, contacts: object[]) => ({ key, title, subtitle, icon, color, contacts });
    return {
      categories: [
        group('colleagues', 'زملاء على المشاريع', 'من يعمل معك على نفس المشاريع', 'tabler-users-group', 'primary', colleagues),
        group('clients', 'عملاء المشاريع', 'جهات الاتصال الرسمية لعملاء المشاريع التي تشارك فيها', 'tabler-building-community', 'success', clients),
        group('admins', 'الإدارة والدعم', 'مديرو النظام للتواصل عند الحاجة', 'tabler-shield-check', 'secondary', admins),
      ],
      stats: { projects_count: projects.length, colleagues_count: colleagues.length, clients_count: clients.length, admins_count: admins.length },
    };
  }
  of(tab: 'teams' | 'projects' | 'connections') {
    const user = currentUser();
    return tab === 'teams' ? this.teams(user) : tab === 'projects' ? this.work(user) : this.connections(user);
  }
}
