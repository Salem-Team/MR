// Timesheets and roadmaps: every screen as each kind of user, every change, and the rows it left. Needs seed-hours.sql.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { both, NOTIFICATIONS, part, sameRows, visits } from './steps.mjs';
import { LARAVEL_DB, NEST_DB, sql } from './visitors.mjs';

// Laravel offers the people of every company to choose from, and gives some lists no order of their own.
const own = Object.groupBy(sql(NEST_DB, 'select id,tenant_id from users').split('\n').map((row) => row.split('|')), ([, tenant]) => tenant);
const byId = (rows) => Array.isArray(rows) && rows.sort((a, b) => a.id - b.id);
const tidyFor = (who) => (body) => {
  const props = body?.props;
  if (!props) return;
  const ours = new Set(own[who === 'other' ? 2 : 1].map(([id]) => +id));
  if (Array.isArray(props.users)) props.users = props.users.filter(({ id }) => ours.has(id));
  if (body.component.startsWith('Work/')) for (const key of ['projects', 'tasks']) byId(props[key]);
  byId(props.timesheets?.data);
  // What has the same place in the order comes in any order.
  const inOrder = (rows) => rows?.sort?.((a, b) => a.order - b.order || a.id - b.id);
  const tasks = (rows) => inOrder(rows)?.forEach((one) => { byId(one.assignees); tasks(one.subtasks); });
  inOrder(props.roadmap?.phases)?.forEach((phase) => tasks(phase.tasks)); tasks(props.roadmap?.tasks);
};
const { people, enter, view: seen, step } = visits({
  // Saving without a change moves the time of the last change here, not in Laravel.
  tidy: tidyFor, other: [/\.timesheet\.updated_at: "0\/0\/0 0:0 [صم]" <> "0\/0\/0 0:0 [صم]"$/, 
    /^\.body\.props\.adaptive_ux\.suggestions/,
    // Laravel has no words for this rule and shows its key; it writes no company on a roadmap; and its bell shows these messages only after a while. The rows are compared at the end.
    / <> "validation\.required_without"$/, /^\.body\.props\.roadmaps\.data\.\d+\.tenant_id: 1 <> null$/, /^\.body\.props\.notifications\.(notifications\.\d+: \{.* <> undefined|unread_count: \d+ <> \d+)$/s,
  ],
  // Laravel sends the whole person, project and task with each row, where the screens show their names.
  hidden: [/^\.body\.props\.(timesheets|roadmaps)\.data\.\d+\.(user|project|task)\./, /^\.body\.props\.(projects|tasks|users)\.\d+\./],
});
const view = (t, who, path, mode = 'inertia') => seen(t, who, path, mode, tidyFor(who));
test('sign in', () => enter('planner', 'boss', 'hand', 'idler', 'maker', 'super', 'other', 'worker', 'director'));
const at = (t, home) => (who, method, path, body, look = home) => step(t, who, method, path, body, { referer: home, look });

const SHEETS = '/work/timesheet';
part('sheets', async (t) => {
  for (const who of Object.keys(people)) for (const path of ['', '/create', '/501', '/505', '/506', '/501/edit']) await view(t, who, SHEETS + path);
  for (const who of ['planner', 'boss', 'hand']) for (const path of ['?status=pending', '?status=approved', '?status=x', '?page=2&per_page=10', '?page=99', '/502', '/503', '/504', '/507', '/508', '/509', '/510', '/512', '/99999', '/504/edit', '/508/edit', '/510/edit']) await view(t, who, SHEETS + path);
  for (const mode of ['html', 'json']) for (const who of ['planner', 'worker']) await view(t, who, SHEETS, mode);
});
part('writing', async (t) => {
  const go = at(t, `${SHEETS}?per_page=100`);
  const good = { user_id: null, project_id: 401, task_id: 401, date: '2026-12-15', due_date: '', start_time: '09:00', end_time: '17:30', hours: null, description: ' شغل ', progress_percentage: 50, status: 'pending', is_delayed: false, delay_notes: '' };
  for (const who of ['idler', 'boss', 'worker', 'maker']) await go(who, 'POST', SHEETS, good);
  const bad = [{}, { ...good, date: 'x', due_date: 'x', status: 'approved' }, { ...good, start_time: null }, { ...good, start_time: null, end_time: null }, { ...good, end_time: null }, { ...good, hours: 25 }, { ...good, hours: -1 }, { ...good, hours: 'x' },
    { ...good, progress_percentage: 101 }, { ...good, progress_percentage: 'x' }, { ...good, progress_percentage: -1, is_delayed: 'x', delay_notes: 'ا'.repeat(1001), description: 5 }, { ...good, project_id: 99999, task_id: 99999, user_id: 99999 }];
  for (const body of bad) await go('planner', 'POST', SHEETS, body);
  const fine = [good, { ...good, start_time: '22:00', end_time: '06:15' }, { ...good, hours: 3.456 }, { ...good, hours: 0 }, { ...good, start_time: null, end_time: null, hours: 7 }, { ...good, start_time: '08:00', end_time: null, hours: 2 }, { ...good, start_time: null, end_time: null, hours: 0 },
    { date: '2026-12-16', hours: 1, status: 'draft' }, { ...good, user_id: 263, is_delayed: true, delay_notes: 'تأخير', due_date: '2026-12-20', status: 'draft' }];
  for (const body of fine) for (const who of ['planner', 'hand']) await go(who, 'POST', SHEETS, body);
  await go('other', 'POST', SHEETS, { ...good, project_id: 408, task_id: 407 });
  const change = (who, id, body) => at(t, `${SHEETS}/${id}`)(who, 'PUT', `${SHEETS}/${id}`, body);
  for (const [who, id] of [['idler', 507], ['hand', 505], ['planner', 510], ['planner', 512], ['planner', 99999], ['boss', 506]]) await change(who, id, good);
  // The edit form sends back the days it got, whether it was opened by a link or loaded whole.
  for (const mode of ['inertia', 'html']) await t.test(`saving an untouched form keeps the dates, page as ${mode}`, async () => {
    for (const [i, db] of [LARAVEL_DB, NEST_DB].entries()) {
      const days = () => sql(db, 'select date,due_date from timesheets where id=501');
      const { id: _, ...form } = (await people.planner[i].send('GET', `${SHEETS}/501/edit`, { mode })).body.props.timesheet;
      assert.deepEqual([form.date, form.due_date], ['2026-12-05', '2026-12-10']);
      assert.equal((await people.planner[i].send('PUT', `${SHEETS}/501`, { body: form })).location, `BASE${SHEETS}/501`);
      assert.equal(days(), '2026-12-05|2026-12-10');
    }
  });
  await change('hand', 501, {}); await change('hand', 501, { ...good, user_id: 261, hours: 4 }); await change('hand', 502, { date: '2026-12-06', hours: 0, status: 'pending' }); await change('hand', 502, { date: '2026-12-06', status: 'pending' });
  await change('hand', 502, { date: '2026/12/6 12:00 ص', hours: 2, status: 'draft' });
  for (const id of [503, 504, 509]) await change('hand', id, good);
  await change('boss', 509, { ...good, user_id: 264, hours: 1.5 }); await change('planner', 507, { ...good, user_id: 263 }); await change('planner', 507, { date: '2026-12-09', hours: 6, status: 'draft' }); await change('super', 508, { ...good, start_time: '09:00:30', end_time: '10:00' });
  for (const [who, id] of [['idler', 507], ['hand', 505], ['boss', 506], ['hand', 503], ['planner', 503], ['hand', 511], ['hand', 511], ['planner', 510], ['boss', 504]]) await go(who, 'DELETE', `${SHEETS}/${id}`);
});
part('deciding', async (t) => {
  const decide = (who, id, how) => at(t, `${SHEETS}/${id}`)(who, 'POST', `${SHEETS}/${id}/${how}`, {}, SHEETS);
  for (const [who, id] of [['hand', 501], ['boss', 505], ['boss', 506], ['idler', 501], ['worker', 501], ['maker', 501], ['planner', 506], ['planner', 510], ['planner', 512], ['planner', 99999]]) for (const how of ['approve', 'reject']) await decide(who, id, how);
  for (const [who, id, how] of [['boss', 504, 'approve'], ['boss', 501, 'approve'], ['boss', 501, 'reject'], ['planner', 501, 'approve'], ['planner', 502, 'approve'], ['planner', 505, 'reject'], ['planner', 507, 'approve'], ['super', 506, 'approve'], ['boss', 504, 'reject'], ['other', 510, 'approve']]) await decide(who, id, how);
  await view(t, 'planner', `${SHEETS}/501`);
});

const MAPS = '/work/roadmap';
// Someone of another company sees every roadmap in Laravel: see the last part.
const local = () => Object.keys(people).filter((who) => who !== 'other');
part('maps', async (t) => {
  for (const who of local()) for (const path of ['', '/create', '/502', '/501/edit']) await view(t, who, MAPS + path);
  for (const who of ['planner', 'boss', 'hand', 'idler']) for (const path of ['/501', '/503', '/504', '?type=company', '?status=active&type=project', '?project_id=401', '?status=x', '?page=2&per_page=10', '?page=9', '/506', '/99999', '/502/edit']) await view(t, who, MAPS + path);
  await view(t, 'planner', `${MAPS}/506/edit`);
  for (const path of ['/501', '/503']) await view(t, 'planner', MAPS + path);
  for (const mode of ['html', 'json']) for (const who of ['planner', 'worker']) await view(t, who, MAPS, mode);
});
part('drawing', async (t) => {
  const go = at(t, MAPS);
  const good = { name: ' خارطة جديدة ', description: '', type: 'project', project_id: 402, status: 'draft', start_date: '2026-12-01', end_date: '2027-02-01' };
  const bad = [{}, { ...good, project_id: null }, { ...good, type: 'x', status: 'x', project_id: 99999 }, { ...good, name: 'ا'.repeat(256), start_date: 'x' }, { ...good, end_date: '2026-12-01' }, { ...good, end_date: 'x', description: 5 }];
  for (const who of ['boss', 'idler', 'worker']) await go(who, 'POST', MAPS, good);
  for (const body of bad) await go('planner', 'POST', MAPS, body);
  for (const body of [good, { ...good, type: 'company', project_id: null, status: 'active', end_date: '', description: 'وصف' }, { name: 'أقل ما يكفي', type: 'company', status: 'completed', start_date: '2026-12-02' }]) await go('planner', 'POST', MAPS, body);
  await go('maker', 'POST', MAPS, good, `${MAPS}/create`);
  const change = (who, id, body) => at(t, `${MAPS}/${id}`)(who, 'PUT', `${MAPS}/${id}`, body);
  for (const [who, id, body] of [['idler', 501, good], ['planner', 506, good], ['planner', 99999, good], ['planner', 501, {}], ['planner', 501, good], ['hand', 501, { ...good, status: 'cancelled' }], ['boss', 502, { name: 'خطة', type: 'company', status: 'active', start_date: '2026-01-05' }], ['boss', 503, { ...good, type: 'company', project_id: null, end_date: null }]]) await change(who, id, body);
  for (const [who, id] of [['boss', 505], ['planner', 505], ['planner', 505], ['planner', 99999]]) await go(who, 'DELETE', `${MAPS}/${id}`);
});
part('phases', async (t) => {
  const on = (id) => (who, method, path, body) => at(t, `${MAPS}/${id}`)(who, method, `${MAPS}/${id}/phases${path}`, body);
  const [villa, firm, old] = [on(501), on(502), on(503)];
  const good = { name: ' مرحلة ', description: '', target_date: '2027-01-20', order: 5 };
  for (const who of ['idler', 'worker', 'maker']) await villa(who, 'POST', '', good);
  for (const body of [{}, { ...good, target_date: 'x', order: 'x' }, { ...good, name: 'ا'.repeat(256), description: 5 }]) { await villa('planner', 'POST', '', body); await villa('planner', 'PUT', '/501', body); }
  await villa('planner', 'POST', '', good); await villa('boss', 'POST', '', { name: 'بلا ترتيب', target_date: '2027-01-21' }); await villa('planner', 'POST', '', { ...good, order: null, description: 'وصف' }); await firm('planner', 'POST', '', good);
  await villa('planner', 'PUT', '/501', { ...good, status: 'x' }); await villa('planner', 'PUT', '/503', good); await villa('planner', 'PUT', '/99999', good); await villa('idler', 'PUT', '/501', good);
  await villa('planner', 'PUT', '/501', good); await villa('planner', 'PUT', '/502', { ...good, order: 0, status: 'completed' }); await villa('planner', 'PUT', '/504', { ...good, status: 'pending' }); await old('planner', 'PUT', '/503', { ...good, order: 1 }); await old('hand', 'PUT', '/503', { ...good, order: 1, status: 'completed' });
  both("update roadmap_tasks set progress=100, status='completed' where phase_id in (501,504)");
  await villa('planner', 'PUT', '/501', { ...good, order: 2 }); await villa('boss', 'PUT', '/504', { ...good, status: 'cancelled' });
  for (const [who, id] of [['idler', 504], ['planner', 503], ['planner', 504], ['planner', 504], ['boss', 502]]) await villa(who, 'DELETE', `/${id}`);
  await old('planner', 'DELETE', '/503');
});
part('tasks', async (t) => {
  const on = (id) => (who, method, path, body) => at(t, `${MAPS}/${id}`)(who, method, `${MAPS}/${id}/tasks${path}`, body);
  const [villa, firm, old] = [on(501), on(502), on(503)];
  const good = { name: ' مهمة ', description: '', phase_id: 501, parent_task_id: null, start_date: '2026-12-01', due_date: '2027-01-20', priority: 'medium', status: 'todo', assignees: [263, 262] };
  for (const who of ['idler', 'worker']) await villa(who, 'POST', '', good);
  for (const body of [{}, { ...good, priority: 'x', due_date: '2026-11-01', phase_id: 503, parent_task_id: 508 }, { ...good, start_date: 'x', due_date: 'x', order: 'x', task_id: 99999 }, { ...good, assignees: [99999, 263] }, { ...good, assignees: 'x', name: 'ا'.repeat(256), description: 5 }]) {
    await villa('planner', 'POST', '', body); await villa('planner', 'PUT', '/506', { ...body, status: 'x' });
  }
  for (const body of [good, { ...good, phase_id: null, assignees: [] }, { ...good, parent_task_id: 502, order: 9, task_id: 402 }, { ...good, parent_task_id: 501, phase_id: null }, { name: 'أقل ما يكفي', priority: 'low' }]) await villa('planner', 'POST', '', body);
  await old('planner', 'POST', '', { ...good, phase_id: 503 }); await firm('hand', 'POST', '', { ...good, phase_id: null, parent_task_id: 509, start_date: null });
  const edit = (id, more) => ['PUT', `/${id}`, { name: `مهمة ${id}`, description: null, priority: 'high', start_date: '', due_date: '', assignees: [263], ...more }];
  await villa('planner', ...edit(508)); await villa('planner', ...edit(99999)); await villa('idler', ...edit(506));
  for (const [id, more] of [[506, { status: 'review' }], [506, { status: 'completed', assignees: [264, 262] }], [506, { status: 'todo' }], [506, {}], [504, { status: 'completed' }], [505, { status: 'completed' }], [503, { status: 'completed' }], [503, { status: 'todo' }], [502, { status: 'todo', assignees: undefined }], [502, { status: 'completed', due_date: '2026-08-30' }], [507, { status: 'in_progress', due_date: '2026-01-01' }], [507, { status: 'cancelled', due_date: '2026-01-01' }]]) await villa('planner', ...edit(id, more));
  // What the page got goes back unchanged when only the status is chosen, whether it was opened by a link or loaded whole.
  for (const mode of ['inertia', 'html']) await t.test(`choosing a status keeps the dates, page as ${mode}`, async () => {
    for (const [i, db] of [LARAVEL_DB, NEST_DB].entries()) {
      const dates = () => sql(db, 'select start_date,due_date,status from roadmap_tasks where id=502');
      const [start, due] = dates().split('|').map((date) => date || null);
      const page = (await people.planner[i].send('GET', `${MAPS}/501`, { mode })).body;
      const task = page.props.roadmap.phases.flatMap((phase) => phase.tasks).find(({ id }) => id === 502);
      assert.deepEqual([task.start_date, task.due_date, page.props.roadmap.start_date, page.props.roadmap.phases.find(({ id }) => id === 501).target_date], [start, due, ...sql(db, 'select start_date,(select target_date from roadmap_phases where id=501) from roadmaps where id=501').split('|')]);
      await people.planner[i].send('PUT', `${MAPS}/501/tasks/502`, { body: { name: task.name, description: '', status: 'review', priority: task.priority, start_date: task.start_date, due_date: task.due_date, assignees: task.assignees.map(({ id }) => id) } });
      assert.equal(dates(), `${start ?? ''}|${due}|review`);
    }
  });
  // A date that is none is refused.
  await villa('planner', ...edit(506, { status: 'review', due_date: '2027/1/5 12:00 ص' }));
  await firm('planner', ...edit(508, { status: 'in_progress', due_date: '2026-12-01', assignees: [262, 264] })); await firm('boss', ...edit(508, { status: 'completed', due_date: '2026-12-31', assignees: [] })); await firm('planner', ...edit(511, { status: 'completed' })); await firm('planner', ...edit(509, { status: 'completed', due_date: '2026-12-31' }));
  for (const [who, id] of [['boss', 506], ['planner', 508], ['planner', 506], ['planner', 506], ['planner', 502], ['planner', 501]]) await villa(who, 'DELETE', `/${id}`);
  await firm('planner', 'DELETE', '/511'); await firm('planner', 'DELETE', '/508');
});
// Better than Laravel, so not compared: there each company sees and changes the roadmaps of all the others, a null for a column that needs a value stops with an error 500, and so does a time that is none or a person named twice.
part('giving', async (t) => {
  const go = (who, method, path, body) => at(t, `${MAPS}/501`)(who, method, `${MAPS}/${path}`, body);
  for (const [who, path, body] of [['idler', '501/tasks/504', { user_id: 262, role: 'primary' }], ['planner', '501/tasks/504', { user_id: 262, role: 'primary' }], ['planner', '501/tasks/504', { user_id: 262, role: 'secondary' }], ['planner', '501/tasks/504', { user_id: 263, role: 'secondary' }], ['planner', '501/tasks/504', {}], ['planner', '501/tasks/504', { user_id: 99999, role: 'x' }], ['planner', '501/tasks/508', { user_id: 262, role: 'primary' }], ['planner', '501/tasks/99999', { user_id: 262, role: 'primary' }]]) await go(who, 'POST', `${path}/assign`, body);
  for (const [who, path] of [['idler', '501/tasks/504/unassign/262'], ['planner', '501/tasks/504/unassign/262'], ['planner', '501/tasks/504/unassign/262'], ['planner', '501/tasks/508/unassign/262']]) await go(who, 'DELETE', path);
  const sheet = { date: '2026-12-15', start_time: '09:00', end_time: '12:00', description: 'تعديل', status: 'pending' };
  for (const who of ['planner', 'worker']) await at(t, SHEETS)(who, 'PATCH', `${SHEETS}/501`, sheet);
});
part('better', async (t) => {
  const nest = Object.fromEntries(Object.entries(people).map(([who, [, ours]]) => [who, ours]));
  const last = (table) => sql(NEST_DB, `select max(id) from ${table}`);
  sql(NEST_DB, "insert into roadmaps (id,name,type,status,start_date,created_by,created_at) values (601,'أجنبية','company','draft','2026-01-01',10,now()); insert into roadmaps (id,name,type,status,start_date,created_at) values (602,'بلا صاحب','company','draft','2026-01-01',now())");
  await t.test('roadmaps keep to their company', async () => {
    const seen = async (who) => (await nest[who].send('GET', MAPS)).body.props.roadmaps.data.map(({ id }) => id);
    assert.deepEqual(await seen('other'), [601]); assert.ok(!(await seen('planner')).some((id) => id > 600));
    for (const [method, path, body] of [['GET', '/501'], ['GET', '/501/edit'], ['PUT', '/501', {}], ['DELETE', '/501'], ['POST', '/501/phases', {}], ['PUT', '/501/phases/501', {}], ['POST', '/501/tasks', {}], ['DELETE', '/501/tasks/501']]) assert.equal((await nest.other.send(method, MAPS + path, { body })).status, 404, `${method} ${path}`);
    const answer = await nest.other.send('POST', MAPS, { mode: 'json', body: { name: 'x', type: 'project', project_id: 401, status: 'draft', start_date: '2026-01-01' } });
    assert.deepEqual([answer.status, Object.keys(answer.body.errors)], [422, ['project_id']]);
    await nest.planner.send('POST', MAPS, { body: { name: 'جديدة', type: 'company', status: 'draft', start_date: '2026-01-01' } });
    assert.equal(sql(NEST_DB, `select tenant_id from roadmaps where id=${last('roadmaps')}`), '1');
  });
  await t.test('wrong values are named, or leave what was there', async () => {
    const sheet = { date: '2026-12-15', status: 'pending', start_time: 'x', end_time: '25:00', user_id: 10, project_id: 408, task_id: 407 };
    const answer = await nest.planner.send('POST', SHEETS, { mode: 'json', body: sheet });
    assert.deepEqual([answer.status, Object.keys(answer.body.errors).sort()], [422, ['end_time', 'project_id', 'start_time', 'task_id', 'user_id']]);
    await nest.planner.send('PUT', `${MAPS}/501/phases/501`, { body: { name: 'التأسيس', target_date: '2026-09-01', status: null, order: null } });
    assert.equal(sql(NEST_DB, 'select status,"order" from roadmap_phases where id=501'), 'in_progress|2');
    await nest.planner.send('PUT', `${MAPS}/501/tasks/502`, { body: { name: 'صب', status: null, priority: null, order: null, assignees: [263, 263, '263'] } });
    assert.equal(sql(NEST_DB, 'select status,priority,"order",(select count(*) from roadmap_task_assignees where roadmap_task_id=502) from roadmap_tasks where id=502'), 'in_progress|urgent|1|1');
  });
  await t.test('many changes at once leave the right averages', async () => {
    await Promise.all([501, 506, 510, 507].map((id) => nest.planner.send('PUT', `${MAPS}/501/tasks/${id}`, { body: { name: 'معا', status: 'completed' } })));
    assert.equal(sql(NEST_DB, "select progress = (select round(avg(progress)) from roadmap_phases where roadmap_id=501) from roadmaps where id=501"), 't');
  });
  await t.test('two decisions at once: one stands', async () => {
    const answers = await Promise.all(['approve', 'reject'].map((how) => nest.super.send('POST', `${SHEETS}/501/${how}`, { body: {} })));
    assert.ok(answers.every(({ status }) => status < 400)); assert.match(sql(NEST_DB, 'select status,approved_by is null from timesheets where id=501'), /^(approved\|f|rejected\|t)$/);
  });
});

if (!process.env.ONLY?.includes('better')) sameRows({
  timesheets: 'select id,tenant_id,user_id,project_id,task_id,date,due_date,start_time,end_time,hours,description,progress_percentage,status,is_delayed,delay_notes,approved_by,approved_at is null,deleted_at is null from timesheets',
  roadmaps: 'select id,name,description,type,project_id,status,progress,start_date,end_date,created_by,deleted_at is null from roadmaps', phases: 'select id,roadmap_id,name,description,target_date,progress,status,"order" from roadmap_phases',
  tasks: 'select id,roadmap_id,phase_id,parent_task_id,task_id,name,description,progress,status,start_date,due_date,priority,"order",created_by,deleted_at is null from roadmap_tasks',
  assignees: 'select id,roadmap_task_id,user_id,assigned_by,role from roadmap_task_assignees', notifications: NOTIFICATIONS,
});
