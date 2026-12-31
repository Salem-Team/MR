// Projects and tasks: every screen as each kind of user, every change, and the rows it left. Needs seed-work.sql.
import { test } from 'node:test';
import { NOTIFICATIONS, part, sameRows, visits } from './steps.mjs';
import { NEST_DB, sql } from './visitors.mjs';

// Laravel lists these in no order of its own, and offers the people of every company to choose from: ours only offers the user's own.
const own = Object.groupBy(sql(NEST_DB, 'select id,tenant_id from users').split('\n').map((row) => row.split('|')), ([, tenant]) => tenant);
const byId = (rows) => Array.isArray(rows) && rows.sort((a, b) => (a.id ?? a) - (b.id ?? b));
const tidyFor = (who) => (body) => {
  const props = body?.props;
  if (!props) return;
  const ours = new Set(own[who === 'other' ? 2 : 1].map(([id]) => +id));
  for (const project of props.projects?.data ?? []) { byId(project.tasks); byId(project.team_members); }
  byId(props.project_form?.team_member_ids); byId(props.project?.team_members);
  byId(props.task?.activities); byId(props.task?.attachments); byId(props.task?.subtasks); props.attachmentsAnalysis?.sort((a, b) => a.attachment_id - b.attachment_id);
  byId(props.issueForm?.items); if (Array.isArray(props.projects)) byId(props.projects);
  props.resources?.sort?.((a, b) => b.count - a.count || (a.name < b.name ? -1 : 1));
  // Laravel offers another company's assets and items here.
  if (who === 'other') { delete props.assignForm; delete props.issueForm; }
  for (const [holder, key] of [[props.project_form, 'users'], [props, 'designUsers']]) if (holder?.[key]) holder[key] = holder[key].filter(({ id }) => ours.has(id));
};
const { people, enter, view: seen, step } = visits({ tidy: tidyFor, other: [/^\.body\.props\.adaptive_ux\.suggestions/] });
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

sameRows({
  projects: "select id,status,progress,stage_states::jsonb,deleted_at is null from projects",
  boqs: 'select id,tenant_id,project_id,number,issued_at,admin_pct,vat_pct,discount,total,items::jsonb,estimated_cost,frozen_by from project_boqs',
  design: 'select tenant_id,project_id,type,status,assignee_id,due_date from project_design_stages',
  tasks: 'select id,name,description,government_entity,city,project_id,assigned_to,priority,status,progress,start_date,due_date,completed_at,created_by,tenant_id,deleted_at is null from tasks',
  subtasks: 'select id,task_id,title,government_entity,city,is_completed,assigned_to,order_index,created_by,tenant_id from task_subtasks',
  tags: 'select task_id,tag_id from task_tag', files: 'select id,is_completed,view_count from task_attachments', links: 'select id,task_id from task_dependencies',
  comments: 'select id,task_id,user_id,content,type,is_edited,location_lat,location_lng,location_label,read_at is null,tenant_id from task_comments',
  // The two servers may finish a task on either side of a second.
  'task log': `select task_id,user_id,action,field_name,${['old', 'new'].map((side) => `regexp_replace(${side}_value,'^([0-9]{4}-[0-9]{2}-[0-9]{2}) [0-9:]{8}$','\\1')`)},description,tenant_id from task_activities`,
  'client log': "select client_id,user_id,action,description,old_value,new_value,subject_type,subject_id from client_activities where id > 9000",
  audit: "select action,old_values::jsonb,new_values::jsonb,description from audit_logs where action = 'status_changed'",
  counters: "select to_jsonb(c) - '{id,created_at,updated_at}'::text[] from tenant_work_counters c", days: 'select tenant_id,stat_date,tasks_completed_count from dashboard_daily_metrics where tasks_completed_count <> 0',
  news: 'select tenant_id,type,entity_id,client_id,payload::jsonb from dashboard_event_feed', notifications: NOTIFICATIONS,
});
