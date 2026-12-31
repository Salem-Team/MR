// Leaves, overtime, permissions and short leaves: the same requests on Laravel and NestJS, then the rows they wrote. Needs seed-hr-time.sql.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { both, NOTIFICATIONS, part, sameRows, visits } from './steps.mjs';
import { idOf, NEST_DB, signIn, sql } from './visitors.mjs';

const { people, enter, view, step } = visits({
  hidden: [/^\.body\.props\.requests\.data\.\d+\.\w+(\.\w+)*$/, /^\.body\.props\.request\.\w+(\.\w+)*$/, /^\.body\.props\.leave\.\w+(\.\w+)*$/, /^\.body\.props\.employees\.\d+\.\w+$/, /^\.body\.props\.leaveBalance\.\d+\.\w+$/],
});
both("update users set status='inactive' where name='other'");
test('sign in', () => enter('chief', 'lead', 'mona', 'watcher', 'aide', 'hrdesk', 'worker', 'super'));

const leaves = ['', '?per_page=-1', '?page=2&per_page=5', '?status=pending', '?status=pending&user_id=123', '?leave_type_id=102&start_date=2027-01-01', '?end_date=2026-12-31', '?date_from=2026-12-27&date_to=2027-01-11', '/create', '/create?attendance=9003', '/create?attendance=99999', '/601', '/602', '/602/edit', '/603', '/604', '/605/edit', '/606', '/607', '/608', '/610'].map((p) => `/hr/leaves${p}`);
const others = ['/hr/overtime', '/hr/overtime?page=2', ...['', '?status=pending&type=other', '?user_id=123', '?start_date=2027-01-04', '?end_date=2027-01-03&per_page=-1', '/create', '/801', '/802', '/803', '/804'].map((p) => `/hr/permission-requests${p}`),
  ...['', '?status=pending_hr_review', '?user_id=124', '?date_from=2027-01-04&date_to=2027-01-05', '?search=MONA', `?search=${encodeURIComponent('سبب 903')}`, '/create', '/901', '/902', '/903', '/904'].map((p) => `/hr/short-leave-requests${p}`)];
part('lscreens', async (t) => { for (const who of Object.keys(people)) for (const path of leaves) await view(t, who, path);
  await view(t, 'chief', '/hr/leaves/99999');
  // Laravel answers 500: it may return only a page from there, not a redirect.
  for (const [id, to] of [[601, 610], [607, 607]]) assert.equal((await people.chief[1].send('GET', `/hr/leaves/${id}/edit`)).location.split('/').pop(), String(to));
});
part('oscreens', async (t) => {
  for (const who of Object.keys(people)) for (const path of others) await view(t, who, path);
  for (const path of ['permission-requests', 'short-leave-requests']) await view(t, 'chief', `/hr/${path}/99999`);
  for (const path of ['/hr/leaves', '/hr/leaves/602', '/hr/overtime', '/hr/permission-requests/801', '/hr/short-leave-requests']) for (const mode of ['html', 'json']) { await view(t, 'chief', path, mode); await view(t, 'worker', path, mode); }
});

const list = { referer: '/hr/leaves' };
part('asking', async (t) => {
  const ask = { leave_type_id: 102, start_date: '2027-04-04', end_date: '2027-04-06', reason: 'سفر' };
  for (const [who, body] of [
    ['mona', {}], ['mona', { leave_type_id: 99999, start_date: 'x', end_date: '2027-01-01', user_id: 'x', reason: 'r'.repeat(1001) }], ['mona', { ...ask, end_date: '2027-04-01' }], ['mona', ask], ['mona', { ...ask, leave_type_id: 103 }], ['mona', { ...ask, leave_type_id: 104 }],
    ['mona', { ...ask, start_date: '2026-12-01', end_date: '2026-12-02' }], ['mona', { ...ask, start_date: '2027-01-11', end_date: '2027-01-15' }], ['mona', { ...ask, end_date: '2027-04-30' }], ['mona', { ...ask, start_date: '2027-05-01', end_date: '2027-05-20' }], ['mona', { ...ask, leave_type_id: 106, end_date: '2027-04-04', reason: null }], ['mona', { ...ask, user_id: 124 }], ['mona', { ...ask, user_id: 123, start_date: '2026-12-24', end_date: '2026-12-25' }], ['mona', { ...ask, start_date: '2026-12-23', end_date: '2026-12-25' }],
    ['watcher', ask], ['chief', { ...ask, user_id: 124 }], ['chief', { ...ask, user_id: 126 }], ['chief', { ...ask, user_id: 99999 }], ['chief', { ...ask, user_id: 124, leave_type_id: 106, start_date: '2026-12-31', end_date: '2026-12-31' }], ['aide', ask],
  ]) await step(t, who, 'POST', '/hr/leaves', body, { referer: '/hr/leaves/create', look: '/hr/leaves' });
  const change = async (who, id, body) => step(t, who, 'PUT', `/hr/leaves/${id}`, body, { referer: `/hr/leaves/${id}/edit`, look: `/hr/leaves/${id}` });
  for (const [who, id, body] of [
    ['mona', 602, { ...ask, start_date: '2026-12-29', end_date: '2026-12-30' }], ['mona', 602, { reason: 'فقط السبب' }], ['mona', 602, { start_date: null }], ['mona', 602, { ...ask, leave_type_id: 101, start_date: '2027-01-03', end_date: '2027-01-04' }], ['mona', 602, { start_date: '2027-01-11' }], ['mona', 602, { end_date: '2027-01-10' }], ['mona', 603, { leave_type_id: 103 }], ['mona', 603, { reason: 'معدلة' }],
    ['mona', 604, ask], ['watcher', 605, ask], ['chief', 605, { ...ask, leave_type_id: 106 }], ['chief', 604, { ...ask, leave_type_id: 104 }], ['mona', 607, ask], ['mona', 601, { reason: 'السبب فقط' }], ['mona', 601, { ...ask, start_date: '2027-06-01', end_date: '2027-06-02' }], ['mona', 99999, ask],
  ]) await change(who, id, body);
  await step(t, 'mona', 'POST', '/hr/leaves/610/cancel', undefined, { ...list, look: '/hr/leaves/601' });
  for (const body of [{ ...ask, start_date: '2027-01-12', end_date: '2027-01-14' }, { ...ask, start_date: '2027-01-12', end_date: '2027-02-10' }]) await change('mona', 601, body);
});

part('answering', async (t) => {
  const act = (who, id, what, body) => step(t, who, 'POST', `/hr/leaves/${id}/${what}`, body, { ...list, look: '/hr/leaves' });
  for (const [who, id, what, body] of [
    ['mona', 602, 'manager-approve'], ['watcher', 602, 'manager-reject', { rejection_reason: 'لا' }], ['chief', 602, 'approve'], ['chief', 602, 'reject', {}], ['lead', 602, 'manager-reject', { rejection_reason: 'x'.repeat(501) }], ['lead', 602, 'manager-approve'], ['lead', 602, 'manager-approve'], ['lead', 602, 'approve'],
    ['chief', 602, 'approve', { admin_notes: 'n'.repeat(1001) }], ['chief', 602, 'approve', { admin_notes: 'تمام' }], ['chief', 602, 'approve'], ['chief', 603, 'approve'], ['chief', 608, 'approve'], ['chief', 608, 'reject', {}], ['chief', 605, 'approve'], ['chief', 605, 'reject', { rejection_reason: 'لا رصيد', admin_notes: 'x' }], ['chief', 605, 'reject', {}],
    ['chief', 604, 'reject', { rejection_reason: 'r'.repeat(1001) }], ['chief', 604, 'approve'], ['chief', 610, 'approve'], ['chief', 610, 'approve'], ['lead', 609, 'manager-reject', { rejection_reason: 'مشغول' }], ['lead', 609, 'manager-reject', {}], ['chief', 99999, 'approve'],
  ]) await act(who, id, what, body);
  for (const [who, body] of [['chief', {}], ['chief', { ids: ['x'] }], ['lead', { ids: [606, 611, 602] }], ['chief', { ids: [608, 606, 611, 99999, 601] }]]) await step(t, who, 'POST', '/hr/leaves/bulk-approve', body, list);
  for (const [who, id] of [['watcher', 611], ['mona', 610], ['mona', 610], ['mona', 607], ['chief', 604]]) await act(who, id, 'cancel');
  for (const [who, id] of [['watcher', 606], ['mona', 602], ['aide', 606], ['chief', 607], ['chief', 603], ['chief', 604], ['chief', 604]]) await step(t, who, 'DELETE', `/hr/leaves/${id}`, undefined, list);
});

part('overtime', async (t) => {
  const page = { referer: '/hr/overtime' };
  const act = (who, id, what, body) => step(t, who, 'POST', `/hr/overtime/${id}/${what}`, body, page);
  for (const [who, body] of [['chief', {}], ['chief', { month: 13, year: 2019 }], ['chief', { month: 'x', year: 'x' }], ['chief', { month: 1, year: 2027 }], ['lead', { month: 12, year: 2026 }], ['chief', { month: 12, year: 2026 }], ['chief', { month: 11, year: 2026 }], ['chief', { month: 11, year: 2026 }], ['chief', { month: 2, year: 2026 }]]) await step(t, who, 'POST', '/hr/overtime/generate', body, page);
  const [aide, day] = [[126, 11], [127, 12]].map(([user, month]) => idOf('overtime_requests', `user_id=${user} and month=${month}`));
  for (const [who, id, what, body] of [
    ['mona', 701, 'manager-approve'], ['chief', 701, 'approve'], ['chief', 701, 'reject', { rejection_reason: 'x' }], ['chief', 701, 'reject', {}], ['lead', 701, 'manager-approve'], ['lead', 701, 'manager-approve'], ['chief', 701, 'approve'], ['chief', 701, 'approve'], ['lead', 701, 'approve'], ['chief', 704, 'approve'], ['chief', 702, 'approve'], ['chief', 702, 'reject', { rejection_reason: 'سبب' }],
    ['lead', 706, 'manager-reject', {}], ['lead', 706, 'manager-reject', { rejection_reason: 'لا داعي' }], ['lead', 706, 'manager-reject', { rejection_reason: 'لا داعي' }], ['chief', 705, 'reject', { rejection_reason: 'سبب' }], ['chief', 99999, 'approve'],
  ]) await act(who, id, what, body);
  await step(t, 'lead', 'POST', '/hr/overtime/bulk-approve', { ids: [day, aide, 705] }, page); await step(t, 'chief', 'POST', '/hr/overtime/bulk-approve', { ids: [aide, day, 704, 701, 703, 99999] }, page);
});

part('permissions', async (t) => {
  const page = { referer: '/hr/permission-requests' };
  const ask = { type: 'early_leave', title: 'خروج بدري', description: 'ميعاد', start_date: '2026-12-31', end_date: '2027-01-01', start_time: '14:00', end_time: '15:00' };
  for (const [who, body] of [['mona', {}], ['mona', { type: 'x', title: 't'.repeat(256), description: 'd'.repeat(1001), start_date: '2026-12-30', end_date: '2026-12-01', start_time: '25:00', end_time: 'x' }], ['mona', { ...ask, end_date: '2026-12-30', end_time: '13:00' }], ['mona', ask], ['mona', { type: 'other', title: 'بدون', description: 'ميعاد', start_date: null }], ['watcher', ask]]) await step(t, who, 'POST', '/hr/permission-requests', body, page);
  for (const [who, id, what, body] of [['mona', 801, 'approve'], ['chief', 801, 'approve', { admin_notes: 'n'.repeat(501) }], ['chief', 801, 'approve', { admin_notes: 'تم' }], ['chief', 801, 'approve'], ['chief', 801, 'reject'], ['chief', 802, 'reject', { rejection_reason: 'r'.repeat(501) }], ['chief', 802, 'reject', { rejection_reason: 'لا' }], ['chief', 99999, 'reject']]) await step(t, who, 'POST', `/hr/permission-requests/${id}/${what}`, body, page);
  for (const [who, body] of [['chief', {}], ['chief', { request_ids: [804, 805, 99999] }], ['mona', { request_ids: [804] }]]) await step(t, who, 'POST', '/hr/permission-requests/bulk-approve', body, page);
});

part('short', async (t) => {
  const page = { referer: '/hr/short-leave-requests' };
  const ask = { date: '2026-12-31', type: 'early_leave', start_time: '14:00', end_time: '15:30', duration_minutes: 90, reason: 'ميعاد' };
  for (const [who, body] of [['mona', {}], ['mona', { date: '2026-12-30', type: 'x', start_time: 'x', end_time: 'x', duration_minutes: 481, reason: 'r'.repeat(1001) }], ['mona', { ...ask, duration_minutes: 'x', end_time: '10:00' }], ['mona', ask], ['mona', { ...ask, type: { value: 'half_day', title: 'x' }, start_time: null, end_time: null, duration_minutes: null }], ['mona', { ...ask, type: ' other ' }], ['watcher', ask]]) await step(t, who, 'POST', '/hr/short-leave-requests', body, page);
  for (const [who, id, what, body] of [['mona', 901, 'approve-hr'], ['chief', 901, 'approve-admin'], ['chief', 901, 'approve-hr', { notes: 'n'.repeat(1001) }], ['chief', 901, 'approve-hr', { notes: 'نعم' }], ['chief', 901, 'approve-hr'], ['chief', 901, 'reject-admin', {}], ['chief', 901, 'reject-admin', { reason: 'زحمة', notes: 'x' }], ['chief', 902, 'approve-admin'], ['chief', 902, 'reject-hr', { reason: 'x' }], ['chief', 903, 'reject-hr', { reason: 'لا' }], ['chief', 99999, 'approve-hr']]) {
    for (const mode of who === 'mona' ? ['inertia'] : ['json']) await step(t, who, 'POST', `/hr/short-leave-requests/${id}/${what}`, body, { ...page, look: `/hr/short-leave-requests/${id}`, mode });
  }
  for (const [who, body] of [['chief', { ids: [905, 904, 99999] }], ['chief', { ids: [905] }], ['mona', { ids: [905] }]]) await step(t, who, 'POST', '/hr/short-leave-requests/bulk-approve', body, page);
});

sameRows({
  leaves: 'select id,user_id,leave_type_id,start_date,end_date,total_days,reason,attachment,status,approved_by,approved_at is null,rejection_reason,admin_notes,is_paid,tenant_id,manager_approved_by,manager_approved_at is null,replaces_leave_id,deleted_at is null from leaves order by id',
  balances: 'select user_id,leave_type_id,year,total_allocated,used,remaining,carried_forward,tenant_id from leave_balances order by 1,2,3',
  attendances: "select user_id,date,status from attendances order by 1,2",
  salaries: 'select id,user_id,year,month,base_salary,bonuses,deductions,overtime,net_salary,status,breakdown::jsonb,employer_insurance from salaries order by id',
  overtime: 'select user_id,year,month,minutes,hour_rate,amount,status,manager_approved_by,manager_approved_at is null,approved_by,approved_at is null,rejection_reason,tenant_id from overtime_requests order by 1,2,3',
  permissions: 'select id,user_id,type,title,description,start_date,end_date,start_time,end_time,status,approved_by,approved_at is null,rejection_reason,admin_notes,attachment from permission_requests order by id',
  short: 'select id,user_id,date,start_time,end_time,duration_minutes,type,reason,status,hr_notes,admin_notes,hr_reviewed_by,hr_reviewed_at is null,admin_reviewed_by,admin_reviewed_at is null,rejection_reason,attachment from short_leave_requests order by id',
  answers: 'select approvable_type,approvable_id,approval_level,action,approved_by,notes,rejection_reason from request_approvals order by 2,3', notifications: NOTIFICATIONS,
});

part('better', async (t) => {
  await t.test('another company sees and answers none of it', async () => {
    both("update users set role='admin', status='active' where name='other'");
    const [, other] = await signIn('other');
    const send = async (method, path, body, status = 404) => { const answer = await other.send(method, path, { body }); assert.equal(answer.status, status, `${method} ${path} ${JSON.stringify(answer.body)?.slice(0, 200)}`); return answer; };
    for (const path of ['/hr/leaves/602', '/hr/leaves/602/edit', '/hr/permission-requests/801', '/hr/short-leave-requests/901']) await send('GET', path);
    for (const [method, path] of [['PUT', '/hr/leaves/602'], ['DELETE', '/hr/leaves/602'], ...['leaves/602/approve', 'leaves/602/reject', 'leaves/602/cancel', 'leaves/602/manager-approve', 'overtime/701/approve', 'overtime/701/reject', 'overtime/701/manager-reject', 'permission-requests/801/approve', 'permission-requests/801/reject', 'short-leave-requests/901/approve-hr', 'short-leave-requests/902/reject-admin'].map((p) => ['POST', `/hr/${p}`])]) await send(method, path, { rejection_reason: 'x', reason: 'x' });
    const props = async (path) => (await send('GET', path, undefined, 200)).body.props;
    assert.equal((await props('/hr/leaves')).leaves.meta.total, 0); assert.equal((await props('/hr/leaves')).stats.total, 0);
    for (const path of ['overtime', 'permission-requests', 'short-leave-requests']) assert.equal((await props(`/hr/${path}`)).requests.total, 0);
    for (const [path, key] of [['leaves', 'ids'], ['overtime', 'ids'], ['permission-requests', 'request_ids'], ['short-leave-requests', 'ids']]) await send('POST', `/hr/${path}/bulk-approve`, { [key]: [602, 701, 801, 901] }, 302);
    assert.equal(sql(NEST_DB, "select (select status from leaves where id=602),(select status from overtime_requests where id=701),(select status from permission_requests where id=801),(select status from short_leave_requests where id=901)"), 'pending|pending|pending|pending_hr_review');
    const wrong = await other.send('POST', '/hr/leaves', { mode: 'json', body: { leave_type_id: 102, start_date: '2027-05-01', end_date: '2027-05-01' } }); assert.deepEqual(Object.keys(wrong.body.errors), ['leave_type_id']);
  });
  await t.test('two approvals at once take the days once', async () => {
    const [, chief] = people.chief; const [, monitor] = people.super;
    const answers = await Promise.all([chief, monitor, chief, monitor].map((who) => who.send('POST', '/hr/leaves/604/approve', { mode: 'json' })));
    assert.equal(answers.filter((a) => a.status === 302).length, 1, JSON.stringify(answers.map((a) => a.status)));
    assert.equal(sql(NEST_DB, "select used from leave_balances where user_id=122 and leave_type_id=102 and year=2027"), '3');
  });
});
