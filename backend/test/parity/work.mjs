// Projects and tasks: every screen as each kind of user, every change, and the rows it left. Needs seed-work.sql.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { NOTIFICATIONS, part, sameRows, visits } from './steps.mjs';
import { NEST_DB, sql } from './visitors.mjs';

// Laravel lists these in no order of its own, and offers the people of every company to choose from: ours only offers the user's own.
/** A stored file's name without the time and the letters that each server makes up. */
const bareName = (column) => `regexp_replace(${column},'[0-9]+_[A-Za-z0-9]+\\.','N.')`;
const own = Object.groupBy(sql(NEST_DB, 'select id,tenant_id from users').split('\n').map((row) => row.split('|')), ([, tenant]) => tenant);
const byId = (rows) => Array.isArray(rows) && rows.sort((a, b) => (a.id ?? a) - (b.id ?? b));
const tidyFor = (who) => (body) => {
  const props = body?.props;
  if (!props) return;
  const ours = new Set(own[who === 'other' ? 2 : 1].map(([id]) => +id));
  for (const project of props.projects?.data ?? []) { byId(project.tasks); byId(project.team_members); }
  byId(props.project_form?.team_member_ids); byId(props.project?.team_members);
  byId(props.task?.activities); byId(props.task?.attachments); byId(props.task?.subtasks); props.task?.subtasks?.forEach((part) => byId(part.attachments)); props.attachmentsAnalysis?.sort((a, b) => a.attachment_id - b.attachment_id);
  byId(props.issueForm?.items); if (Array.isArray(props.projects)) byId(props.projects);
  props.resources?.sort?.((a, b) => b.count - a.count || (a.name < b.name ? -1 : 1));
  // Laravel offers another company's assets and items here.
  if (who === 'other') { delete props.assignForm; delete props.issueForm; }
  for (const [holder, key] of [[props.project_form, 'users'], [props, 'designUsers']]) if (holder?.[key]) holder[key] = holder[key].filter(({ id }) => ours.has(id));
};
const { people, enter, view: seen, step } = visits({ tidy: tidyFor, other: [/^\.body\.props\.adaptive_ux\.suggestions/,
  // Each server makes up its own file names, and ours says why a file is too big.
  /^\.body\.(attachment|props\.task\.(attachments|subtasks\.\d+\.attachments)\.\d+)\.filename: "\d+_/, /^\.body\.(props\.)?(flash\.)?errors\.file(\.0)?: "يجب ألا يتجاوز حجم file/,
  // Laravel refuses with a bare page. Ours goes back to the screen and says it there.
  /^\.(status: 303 <> 403|location: "BASE\/work\/tasks\/\d+" <> null|body: null <> "<!DOCTYPE html>.*|body\.props\.flash\.error: "ليس لديك صلاحية تنفيذ هذا الإجراء\." <> null)$/s,
  // A file that is shown carries its name, and no cache on the way keeps it for others.
  /^\.(file: "(عقد\.pdf|b\.png)" <> "(|Ø.*)"|cache: "no-cache, private" <> "public")$/,
  // Laravel leaves the task's name out.
  /^\.body\.props\.recentActivity\.\d+\.title: "تم تحديث المهمة: .*" <> "تم تحديث المهمة: "$/]  });
const view = (t, who, path, mode = 'inertia', more = () => {}) => seen(t, who, path, mode, (body) => { tidyFor(who)(body); more(body?.props); });
test('sign in', () => enter('director', 'pm', 'crew', 'blindpm', 'looker', 'lead1', 'tasker', 'super', 'other', 'worker'));
const everyone = () => Object.keys(people);
const look = (name, paths, missing = []) => part(name, async (t) => {
  for (const who of everyone()) for (const path of paths) await view(t, who, path);
  for (const path of missing) for (const who of ['director', 'crew']) await view(t, who, path);
  for (const mode of ['html', 'json']) for (const who of ['director', 'worker']) await view(t, who, paths[0], mode);
});
look('list', ['/projects', '/projects?search=W-40', '/projects?status=late', '/projects?status=completed', '/projects?branch_id=1', '/projects?create=1', '/projects?edit=401', '/projects?per_page=5&sort_by=name&sort_direction=asc', '/projects/create?client_id=201']);
part('list2', async (t) => {
  for (const by of ['code', 'status', 'progress', 'start_date', 'dates', 'client', 'branch', 'x']) await view(t, 'director', `/projects?per_page=50&sort_by=${by}&sort_direction=desc`, 'inertia', (props) => ['status', 'client', 'branch', 'progress'].includes(by) && byId(props?.projects.data));
  for (const query of ['city=المعادي', 'government_entity=جهاز', 'search=شركة', 'search=عميل بيانات', 'page=2&per_page=5', 'page=99', 'branch_id=2', 'client_id=201&create=1', 'client_id=999&create=1', 'branch_id=1&create=1', 'edit=408', 'edit=201', 'edit=405']) for (const who of ['director', 'pm', 'blindpm']) await view(t, who, encodeURI(`/projects?${query}`));
  for (const who of everyone()) for (const path of ['/projects/create', '/projects/401/edit']) await view(t, who, path);
  await view(t, 'director', '/projects/408/edit');
});
look('file', ['/projects/401', '/projects/201', '/projects/402', '/projects/401?edit=1', '/projects/403'], ['/projects/302', '/projects/408', '/projects/99999', '/projects/404', '/projects/405', '/projects/202', '/projects/301', '/projects/406', '/projects/303']);
look('manage', ['/projects/overview', '/projects/phases', '/projects/phases?tab=gantt', '/projects/execution', '/projects/execution?tab=resources', '/projects/execution?tab=partners', '/projects/costs', '/projects/costs?tab=contracts', '/projects/costs?tab=documents', '/projects/reports']);
part('manage2', async (t) => {
  for (const who of ['director', 'pm', 'lead1', 'blindpm']) for (const path of ['/phases?page=2&per_page=5', '/phases?page=99', '/execution?project_id=401&tab=tasks', '/execution?page=2&per_page=5', '/execution?per_page=5&tab=resources', '/costs?project_id=401', '/costs?page=2&per_page=5&tab=documents', '/costs?project_id=401&tab=contracts', '/costs?project_id=401&tab=documents',
    '/reports?from=2026-08-01&to=2026-12-31', '/reports?project_id=401', '/reports?status=in_progress', '/reports?from=2024-01-01&to=2026-12-31', '/reports?to=2026-07-31', '/reports?from=x', '/reports?from=2026-13-01&to=1']) await view(t, who, `/projects${path}`);
});
look('tasks', ['/work/tasks', '/work/tasks?overdue=1', '/work/tasks?priority=medium&status=completed', '/work/tasks?direction=asc&per_page=5&sort=name', '/work/tasks/create', '/work/tasks/kanban', '/work/tasks/401', '/work/tasks/402', '/work/tasks/404', '/work/tasks/401/edit'],
  ['/work/tasks/407', '/work/tasks/408', '/work/tasks/99999', '/work/tasks/403', '/work/tasks/407/edit', '/work/tasks/408/edit', '/work/tasks/406']);
part('tasks2', async (t) => {
  for (const who of ['director', 'pm', 'crew']) {
    for (const query of ['search=TSK-2026-0401', 'search=tsk 2026 402', 'search=كهرباء', 'search=فيلا', 'search=شركة', 'search=crew', 'project_id=401', 'client_id=201', 'client_id=218', 'government_entity=جهاز', 'city=المعادي', 'page=2&per_page=5']) await view(t, who, encodeURI(`/work/tasks?${query}`));
    for (const query of ['client_id=201', 'client_id=218', 'client_id=203', 'client_id=201&project_id=401', 'project_id=408']) await view(t, who, `/work/tasks/create?${query}`);
  }
  for (const by of ['code', 'project', 'priority', 'status', 'progress', 'updated_at', 'x']) await view(t, 'director', `/work/tasks?per_page=50&sort=${by}`, 'inertia', (props) => ['project', 'priority', 'status', 'progress'].includes(by) && byId(props?.tasks.data));
  for (const who of ['super', 'pm', 'crew']) await view(t, who, '/work/tasks/kanban?project_id=401');
});

part('changes', async (t) => {
  const on = (home) => (who, method, path, body, see = home) => step(t, who, method, `/projects${path}`, body, { referer: home, look: see });
  let go = on('/projects/401');
  for (const [who, body] of [['looker', { status: 'completed' }], ['crew', { status: 'completed' }], ['director', {}], ['director', { status: 'x' }], ['director', { status: 'cancelled' }], ['director', { status: 'cancelled', cancel_reason: 'ب'.repeat(1001) }], ['director', { status: 'on_hold', cancel_reason: 'لا يهم' }], ['pm', { status: 'completed' }], ['pm', { status: 'completed' }], ['director', { status: 'cancelled', cancel_reason: 'العميل انسحب' }], ['director', { status: 'cancelled' }], ['lead1', { status: 'planning' }], ['director', { status: 'in_progress' }], ['other', { status: 'in_progress' }]]) await go(who, 'PATCH', '/401/status', body);
  for (const body of [{}, { stage: 'drawings', state: 'x' }, { stage: 'execution', state: 'done' }, { stage: 'data', state: 'done' }, { stage: 'design2d', state: 'none' }, { stage: 'gone', state: 'done' }, { stage: 'drawings', state: 'done' }, { stage: 'drawings', state: 'done' }, { stage: 'extra', state: 'current' }, { stage: ['x'], state: 'done' }]) await go('director', 'PATCH', '/401/stages', body);
  await go('looker', 'PATCH', '/401/stages', { stage: 'extra', state: 'done' });
  for (const [type, body] of [['design_2d', { status: 'done', assignee_id: 242, due_date: '2027-01-15' }], ['design_3d', { status: 'in_progress' }], ['design_3d', { assignee_id: 243 }], ['design_2d', { status: null }], ['measurements', { due_date: '2027-02-30' }], ['measurements', { due_date: '1/1/2027', assignee_id: 'x', status: 'x' }], ['measurements', { assignee_id: 10 }], ['measurements', {}]]) await go('pm', 'PUT', `/401/design/${type}`, body);
  await go('blindpm', 'PUT', '/401/design/design_2d', { status: 'done' }); await go('looker', 'PUT', '/401/design/design_2d', { status: 'done' });
  for (const [who, method, path, body] of [['blindpm', 'POST', '/401/boq/freeze', {}], ['pm', 'POST', '/401/boq/freeze', {}], ['director', 'POST', '/401/boq/freeze', {}], ['director', 'PATCH', '/401/boq/estimated-cost', { estimated_cost: 45000.5 }], ['director', 'PATCH', '/401/boq/estimated-cost', { estimated_cost: 'x' }], ['director', 'PATCH', '/401/boq/estimated-cost', { estimated_cost: -1 }], ['director', 'PATCH', '/401/boq/estimated-cost', {}], ['director', 'PATCH', '/401/boq/estimated-cost', { estimated_cost: '' }], ['director', 'POST', '/405/boq/freeze', {}]]) await go(who, method, path, body);
  go = on('/projects/402');
  await go('director', 'PATCH', '/402/boq/estimated-cost', { estimated_cost: 5 }); await go('director', 'POST', '/402/boq/freeze', {}); await go('director', 'POST', '/201/boq/freeze', {});
  go = on('/projects?per_page=50');
  for (const [who, id] of [['looker', 406], ['crew', 406], ['director', 401], ['director', 201], ['director', 403], ['director', 408], ['pm', 406], ['pm', 406]]) await go(who, 'DELETE', `/${id}`);
  await on('/projects/phases')('director', 'DELETE', '/407');
});

part('work', async (t) => {
  const on = (home) => (who, method, path, body, see = home) => step(t, who, method, path, body, { referer: home, look: see });
  const board = '/work/tasks?direction=desc&per_page=50&sort=id';
  let go = on(board);
  const task = { name: 'مهمة جديدة', description: 'وصف', government_entity: 'جهة', city: 'مدينة', project_id: 401, assigned_to: 243, priority: 'high', status: 'in_progress', start_date: '2026-12-01', due_date: '2026-12-10', tags: [401, 402] };
  for (const [who, body] of [['lead1', task], ['looker', task], ['director', {}], ['director', { ...task, name: 'n'.repeat(256), city: 'n'.repeat(256), priority: 'x', status: 'x', start_date: 'x', due_date: 'x', tags: 'x', project_id: 99999, assigned_to: 99999 }], ['director', { ...task, due_date: '2026-11-30' }], ['director', { ...task, assigned_to: 246 }], ['director', { ...task, project_id: 99999 }], ['director', { ...task, tags: [99999] }],
    ['director', task], ['pm', { ...task, name: 'لنفسه', assigned_to: 242, status: 'completed', start_date: '', due_date: '2026-01-05', tags: [] }], ['director', { ...task, name: 'على خلصان', project_id: 405, assigned_to: '', status: 'todo', tags: undefined }], ['director', { ...task, name: 'في مكانه', stay: true }], ['director', { ...task, project_id: 408, assigned_to: null }]]) await go(who, 'POST', '/work/tasks', body);
  await view(t, 'director', '/projects/405');
  for (const [who, id, body] of [['director', 401, { ...task, name: 'اسم معدل', assigned_to: 242 }], ['director', 401, { ...task, name: 'اسم معدل', assigned_to: 242 }], ['crew', 401, { ...task, status: 'completed', assigned_to: 243, tags: [402] }], ['pm', 401, { ...task, status: 'review', assigned_to: null, tags: [] }], ['crew', 404, task], ['director', 404, { name: 'أقل ما يلزم', project_id: 402, priority: 'low', status: 'completed' }], ['lead1', 404, { name: 'فرع', project_id: 402, priority: 'low', status: 'cancelled', assigned_to: 246 }],
    ['director', 401, {}], ['director', 401, { ...task, name: 'n'.repeat(256), city: 'n'.repeat(256), priority: 'x', status: 'x', start_date: 'x', due_date: 'x', tags: [99999], project_id: 99999, assigned_to: 99999 }], ['director', 403, { ...task, assigned_to: 246 }], ['director', 403, { ...task, due_date: '2026-11-01' }], ['director', 407, task], ['looker', 403, task], ['blindpm', 403, task]]) await go(who, 'PUT', `/work/tasks/${id}`, body, `/work/tasks/${id}`);
  await go('director', 'PATCH', '/work/tasks/403', { ...task, project_id: 402, assigned_to: 242 }, '/projects/402');

  go = on('/work/tasks/401');
  const api = (who, path, body) => go(who, 'POST', `/api/tasks/401${path}`, body);
  for (const [who, body] of [['crew', { title: 'من الفريق', assigned_to: 242 }], ['director', { title: 'فرعية', assigned_to: 241, city: 'م', government_entity: 'ج' }], ['director', {}], ['director', { title: 'n'.repeat(256), assigned_to: 246 }], ['director', { title: 'x', assigned_to: 99999 }], ['director', { title: 'بلا أحد', assigned_to: '' }], ['lead1', { title: 'ممنوع' }]]) await api(who, '/subtasks', body);
  for (const [who, id] of [['crew', 402], ['crew', 402], ['pm', 403], ['director', 404], ['director', 99999], ['looker', 402]]) await api(who, `/subtasks/${id}/toggle`, {});
  for (const who of ['crew', 'crew', 'director', 'looker']) await api(who, '/toggle-completion', {});
  for (const [who, id] of [['crew', 401], ['crew', 401], ['director', 403], ['director', 99999]]) await api(who, `/attachments/${id}/toggle-completion`, {});
  for (const [who, body] of [['crew', { content: ' سلام ' }], ['director', { content: '' }], ['director', { content: '', location_lat: '30.05', location_lng: 31.25, location_label: ' هنا ', type: 'location' }], ['pm', { content: 'رد', type: 'text', location_lat: 'x', location_lng: '1' }], ['looker', { content: 'x' }], ['super', { content: 'من المدير' }]]) await api(who, '/comments', body);
  for (const [who, body] of [['crew', { content: 'json' }], ['crew', {}], ['tasker', { content: 'x' }]]) await step(t, who, 'POST', '/api/tasks/401/comments', body, { referer: '/work/tasks/401', look: '/work/tasks/401', mode: 'json' });
  await go('director', 'POST', '/api/tasks/407/toggle-completion', {}); await go('crew', 'PUT', '/work/tasks/404', task); await go('director', 'POST', '/api/tasks/406/toggle-completion', {}, '/projects/405');

  go = on(board);
  await on('/projects/401')('crew', 'DELETE', '/work/tasks/410'); await on('/projects/execution')('director', 'DELETE', '/work/tasks/411');
  for (const [who, id] of [['crew', 404], ['blindpm', 401], ['director', 407], ['director', 410], ['pm', 401]]) await go(who, 'DELETE', `/work/tasks/${id}`);
  await go('looker', 'POST', '/work/tasks/complete-all', {}); await go('crew', 'POST', '/work/tasks/complete-all', { project_id: 401 }); await go('director', 'POST', '/work/tasks/complete-all', { search: 'مهمة', status: 'todo' }); await go('director', 'POST', '/work/tasks/complete-all', { overdue: true }); await go('director', 'POST', '/work/tasks/complete-all', {});
});

const PDF = '%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n';
const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64');
const TASK = '/work/tasks/401';
const sendTo = (t, home = TASK) => (who, method, path, body = {}, files = undefined, mode = undefined) => step(t, who, method, `/api/tasks/${path}`, body, { referer: home, look: home, files, mode });
const FILES_SENT = [{ file: ['عقد.pdf', PDF] }, { file: ['b.png', PNG] }, { file: ['a.exe', 'MZ\0\0'] }, { file: ['big.pdf', PDF + ' '.repeat(10_500_000)] }, { file: ['كدب.pdf', PNG] }, undefined];
/** Neither server gives this file. Laravel answers with a bare page, ours with the system's own. */
const closed = (t, who, path) => t.test(`${path} is closed to ${who}`, async () => {
  const [laravel, nest] = await Promise.all(people[who].map((visitor) => visitor.send('GET', path, { mode: 'html' })));
  assert.ok(laravel.status >= 400 && (nest.status === laravel.status || (nest.status === 302 && nest.location.includes('/unauthorized'))), `${nest.status} <> ${laravel.status}`);
});
part('files', async (t) => {
  const go = sendTo(t);
  for (const files of FILES_SENT) await go('director', 'POST', '401/attachments', {}, files);
  for (const who of ['crew', 'looker', 'tasker', 'other', 'worker']) await go(who, 'POST', '401/attachments', {}, FILES_SENT[0]);
  await go('director', 'POST', '407/attachments', {}, FILES_SENT[0]); await go('director', 'POST', '401/attachments', {}, FILES_SENT[1], 'json');
  for (const how of ['view', 'download']) { await view(t, 'director', `/api/tasks/401/attachments/10001/${how}`, 'html'); for (const who of ['looker', 'other', 'worker']) await closed(t, who, `/api/tasks/401/attachments/10001/${how}`); }
  await view(t, 'director', '/api/tasks/401/attachments/10002/view', 'html');
  for (const path of ['401/attachments/403/view', '401/attachments/99999/view', '402/attachments/10001/download', '401/attachments/401/view']) await closed(t, 'director', `/api/tasks/${path}`);
  await view(t, 'director', TASK);
  for (const [who, path] of [['looker', '401/attachments/10001'], ['tasker', '401/attachments/10001'], ['director', '402/attachments/10001'], ['director', '401/attachments/403'], ['director', '401/attachments/10001'], ['director', '401/attachments/10001'], ['crew', '401/attachments/401']]) await go(who, 'DELETE', path);
});
part('pieces', async (t) => {
  const go = sendTo(t);
  const good = { title: 'اسم جديد', assigned_to: 242, government_entity: 'جهة', city: 'مدينة' };
  for (const [who, path, body] of [['looker', 401, good], ['director', 401, good], ['director', 401, good], ['director', 402, { title: 'بس الاسم' }], ['director', 403, { ...good, assigned_to: 243, city: '' }], ['crew', 403, { ...good, assigned_to: '' }], ['director', 401, {}], ['director', 401, { title: 'n'.repeat(256), assigned_to: 99999, city: 'n'.repeat(256), government_entity: 5 }], ['director', 401, { ...good, assigned_to: 246 }], ['director', 404, good], ['director', 99999, good], ['director', 402, { ...good, assigned_to: 241 }]]) await go(who, 'PUT', `401/subtasks/${path}`, body);
  for (const files of FILES_SENT) await go('director', 'POST', '401/subtasks/402/attachments', {}, files);
  await go('looker', 'POST', '401/subtasks/402/attachments', {}, FILES_SENT[0]); await go('director', 'POST', '401/subtasks/404/attachments', {}, FILES_SENT[0]);
  const page = '401/subtasks/402/attachments';
  for (const how of ['download', 'view']) await view(t, 'director', `/api/tasks/${page}/5001/${how}`, 'html');
  for (const [who, path] of [['looker', `${page}/5001/view`], ['director', '401/subtasks/401/attachments/5001/view'], ['director', `${page}/99999/view`], ['director', '401/subtasks/401/attachments/401/download']]) await closed(t, who, `/api/tasks/${path}`);
  for (const [who, path] of [['looker', `${page}/5001`], ['director', '401/subtasks/401/attachments/5001'], ['director', `${page}/5001`], ['director', `${page}/5001`]]) await go(who, 'DELETE', path);
  for (const [who, id] of [['looker', 403], ['crew', 403], ['director', 404], ['director', 402], ['director', 402], ['super', 401]]) await go(who, 'DELETE', `401/subtasks/${id}`);
});
part('messages', async (t) => {
  const go = sendTo(t);
  const sound = ['صوت.webm', Buffer.from('1a45dfa3934282847765626d', 'hex')];
  for (const [who, body, files] of [['director', { content: ' مع ملف ' }, { 'files[]': ['عقد.pdf', PDF] }], ['crew', { content: '' }, { 'files[]': [['a.pdf', PDF], ['b.png', PNG]] }], ['crew', { type: 'voice' }, { voice: sound }], ['pm', { type: 'image' }, { image: ['b.png', PNG] }], ['pm', { type: 'video' }, { video: ['c.mp4', Buffer.from('000000186674797069736f6d', 'hex')] }], ['director', { content: 'كله' }, { 'files[]': ['a.txt', 'hello'], image: ['b.png', PNG] }], ['looker', { content: 'x' }, { 'files[]': ['a.pdf', PDF] }]]) await go(who, 'POST', '401/comments', body, files);
  await view(t, 'crew', '/api/tasks/401/comments/10001/attachments/5001/view', 'html'); await view(t, 'director', '/api/tasks/401/comments/10001/attachments/5001/download', 'html');
  for (const [who, path] of [['looker', '10001/attachments/5001/view'], ['tasker', '10001/attachments/5001/view'], ['director', '401/attachments/5001/view'], ['director', '404/attachments/401/view'], ['director', '10001/attachments/99999/view']]) await closed(t, who, `/api/tasks/401/comments/${path}`);
  for (const [who, id, body] of [['crew', 401, { content: 'مش بتاعته' }], ['director', 401, { content: ' اتعدل ' }], ['director', 401, {}], ['director', 401, { content: 5 }], ['super', 403, { content: 'من المدير' }], ['looker', 401, { content: 'x' }], ['director', 99999, { content: 'x' }]]) await go(who, 'PUT', `401/comments/${id}`, body);
  await go('director', 'PUT', '402/comments/401', { content: 'x' });
  for (const [who, id] of [['crew', 401], ['looker', 401], ['director', 401], ['director', 401], ['crew', 10002], ['super', 403]]) await go(who, 'DELETE', `401/comments/${id}`);
});
part('links', async (t) => {
  const go = sendTo(t);
  for (const [who, body] of [['looker', { tag_id: 402 }], ['director', { tag_id: 402 }], ['director', { tag_id: 402 }], ['crew', { tag_id: 401 }], ['director', {}], ['director', { tag_id: 99999 }]]) await go(who, 'POST', '401/tags', body);
  for (const [who, id] of [['looker', 401], ['director', 401], ['director', 401], ['director', 99999], ['crew', 402]]) await go(who, 'DELETE', `401/tags/${id}`);
  for (const [who, task, body] of [['looker', 401, { depends_on_task_id: 402 }], ['director', 401, { depends_on_task_id: 402 }], ['crew', 401, { depends_on_task_id: 405 }], ['crew', 401, { depends_on_task_id: 404 }], ['director', 401, { depends_on_task_id: 99999 }], ['director', 401, {}], ['director', 404, { depends_on_task_id: 406 }]]) await go(who, 'POST', `${task}/dependencies`, body);
  for (const [who, task, id] of [['looker', 410, 401], ['director', 401, 401], ['director', 410, 401], ['director', 410, 401], ['crew', 401, 10001], ['director', 403, 402]]) await go(who, 'DELETE', `${task}/dependencies/${id}`);
});
part('pages', async (t) => {
  for (const who of ['director', 'super', 'looker', 'worker']) for (const id of [241, 242, 243, 246, 14, 99999]) await view(t, who, `/user/${id}`);
  await view(t, 'other', '/user/10');
  // Laravel shows the people of every company.
  await t.test('a person of another company does not exist', async () => { for (const [who, id] of [['super', 10], ['other', 241]]) assert.equal((await people[who][1].send('GET', `/user/${id}`)).status, 404); });
  for (const who of ['director', 'worker']) for (const path of ['/clients', '/clients/201', '/clients/201/edit?a=1&b=2', '/clients?search=x', '/work/pm', '/work/pm/projects', '/work/pm/projects/3?x=1', '/work/pm/execution', '/work/projects', '/work/projects/401?tab=2', '/contact']) await view(t, who, path);
});
// What Laravel gets wrong, or fails on with an error page. Changes NestJS only, so it runs alone.
if (process.env.ONLY?.includes('better')) part('better', async (t) => {
  const nest = Object.fromEntries(Object.entries(people).map(([name, [, visitor]]) => [name, visitor]));
  const link = (task, first) => nest.director.send('POST', `/api/tasks/${task}/dependencies`, { body: { depends_on_task_id: first } });
  const links = () => sql(NEST_DB, 'select count(*) from task_dependencies');
  await t.test('a task never waits for itself, near or far, nor twice for another', async () => {
    const before = links();
    for (const [task, first] of [[401, 401], [401, 403], [410, 401]]) await link(task, first);
    assert.equal(links(), before);
  });
  await t.test('two links sent at once do not close a circle', async () => {
    await Promise.all([link(402, 405), link(405, 402)]);
    assert.equal(sql(NEST_DB, 'select count(*) from task_dependencies where task_id in (402,405)'), '1');
  });
});
else sameRows({
  'task files': `select id,task_id,${bareName('filename')},original_filename,${bareName('file_path')},file_size,mime_type,uploaded_by,view_count,is_completed from task_attachments`, 'part files': `select id,task_subtask_id,original_filename,${bareName('file_path')},file_size,mime_type,uploaded_by,view_count from task_subtask_attachments`,
  'message files': `select id,task_comment_id,original_filename,${bareName('file_path')},file_size,mime_type,type from task_comment_attachments`, 'all links': 'select id,task_id,depends_on_task_id,created_by from task_dependencies',
  projects: "select id,status,progress,stage_states::jsonb,deleted_at is null from projects",
  boqs: 'select id,tenant_id,project_id,number,issued_at,admin_pct,vat_pct,discount,total,items::jsonb,estimated_cost,frozen_by from project_boqs',
  design: 'select tenant_id,project_id,type,status,assignee_id,due_date from project_design_stages',
  tasks: 'select id,name,description,government_entity,city,project_id,assigned_to,priority,status,progress,start_date,due_date,completed_at,created_by,tenant_id,deleted_at is null from tasks',
  subtasks: 'select id,task_id,title,government_entity,city,is_completed,assigned_to,order_index,created_by,tenant_id from task_subtasks',
  tags: 'select task_id,tag_id from task_tag',
  comments: 'select id,task_id,user_id,content,type,is_edited,location_lat,location_lng,location_label,read_at is null,tenant_id from task_comments',
  // The two servers may finish a task on either side of a second.
  'task log': `select task_id,user_id,action,field_name,${['old', 'new'].map((side) => `regexp_replace(${side}_value,'^([0-9]{4}-[0-9]{2}-[0-9]{2}) [0-9:]{8}$','\\1')`)},description,tenant_id from task_activities`,
  'client log': "select client_id,user_id,action,description,old_value,new_value,subject_type,subject_id from client_activities where id > 9000",
  audit: "select action,old_values::jsonb,new_values::jsonb,description from audit_logs where action = 'status_changed'",
  counters: "select to_jsonb(c) - '{id,created_at,updated_at}'::text[] from tenant_work_counters c", days: 'select tenant_id,stat_date,tasks_completed_count from dashboard_daily_metrics where tasks_completed_count <> 0',
  news: 'select tenant_id,type,entity_id,client_id,payload::jsonb from dashboard_event_feed', notifications: NOTIFICATIONS,
});
