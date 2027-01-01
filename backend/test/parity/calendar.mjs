// The calendar: every view as each kind of user, what comes first, and every change. Needs seed-calendar.sql.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { part, sameRows, visits } from './steps.mjs';
import { NEST_DB, pair, same, sql } from './visitors.mjs';

// Laravel offers the people and options of every company to choose from.
const ours = new Set(sql(NEST_DB, 'select id from users where tenant_id=1').split('\n').map(Number));
const theirs = new Set(sql(NEST_DB, 'select id from users where tenant_id=2').split('\n').map(Number));
const order = (a, b) => b.smart_score - a.smart_score || (a.start < b.start ? -1 : a.start > b.start ? 1 : 0) || String(a.id).localeCompare(String(b.id));
const tidyFor = (who) => (body) => {
  const props = body?.props;
  if (Array.isArray(props?.users)) props.users = props.users.filter(({ id }) => (who === 'other' ? theirs : ours).has(id));
  if (Array.isArray(props?.events)) props.events.sort(order);
  if (Array.isArray(body)) body.sort((a, b) => (a.start < b.start ? -1 : a.start > b.start ? 1 : String(a.id).localeCompare(String(b.id))));
};
const { people, enter, view: seen, step } = visits({ tidy: tidyFor });
const EVERYONE = ['planner', 'guest1', 'reader', 'nocal', 'super', 'other', 'worker', 'director', 'crew', 'pm', 'lead1', 'partner1'];
test('sign in', async () => { await enter(...EVERYONE, 'client'); people.guest = pair(); });
const view = (t, who, path, mode = 'inertia') => seen(t, who, path, mode, tidyFor(who));
const today = new Date(Date.now() + 7_200_000).toISOString().slice(0, 10);
const [year] = today.split('-').map(Number);
const HOME = '/calendar';
const go = (t, who, method, path, body, look = HOME) => step(t, who, method, `/calendar${path}`, body, { referer: HOME, look });

part('views', async (t) => {
  for (const who of [...EVERYONE.filter((name) => !['other', 'partner1'].includes(name)), 'guest']) await view(t, who, HOME);
  for (const who of ['planner', 'guest1', 'super', 'crew']) for (const query of ['view=day', `cursor=${today}&view=day`, `cursor=${today}&view=week`, `view=year&year=${year}`, 'month=11&view=month&year=2026']) await view(t, who, `/calendar?${query}`);
  for (const query of ['view=x', 'month=13&year=2026', 'month=0&year=1900', 'cursor=%3F%3F&view=day', 'month=2&view=month&year=2028', 'cursor=2031-01-01&view=day', 'month=6&year=2031']) await view(t, 'planner', `/calendar?${query}`);
  for (const mode of ['html', 'json']) for (const who of ['planner', 'nocal', 'guest']) await view(t, who, HOME, mode);
});
part('events', async (t) => {
  const months = `end=${year}-12-31&start=${year}-01-01`;
  for (const who of [...EVERYONE.filter((name) => !['other', 'partner1'].includes(name)), 'guest']) await view(t, who, `/calendar/events?${months}`, 'json');
  for (const query of ['', '?end=2026-12-01', `?end=${today}&start=${today}`, '?end=2026-01-01&start=2026-12-31']) await view(t, 'planner', `/calendar/events${query}`, 'json');
});
part('opening', async (t) => {
  for (const key of ['calendar|501', 'calendar|501', 'tasks|task_401', 'finance|<b>x', 'ا', '', 'x'.repeat(161), null, 5]) await go(t, 'planner', 'POST', '/track', { event_key: key });
  await go(t, 'planner', 'POST', '/track', {});
  for (const who of ['nocal', 'guest1', 'reader']) await go(t, who, 'POST', '/track', { event_key: 'calendar|503' });
});
const good = { title: 'اجتماع جديد', description: 'تفاصيل', type: 'meeting', meeting_type: 'معاينة موقع', start_date: `${today}T13:00`, end_date: `${today}T14:00`, color: '#abcdef', all_day: false, location: 'الموقع', attendees: [502, 'client_211', 503], notes: 'x', is_recurring: true, recurrence_pattern: 'weekly', recurrence_end_date: `${year + 1}-12-01`, is_public: true };
part('adding', async (t) => {
  for (const who of ['planner', 'guest1', 'reader', 'nocal', 'super']) await go(t, who, 'POST', '', good);
  const small = { title: 'بس', type: 'task', start_date: `${today} 09:00:00`, end_date: `${today} 10:00:00` };
  for (const body of [{}, small, { ...small, meeting_type: 'معاينة موقع', color: null, attendees: null }, { ...small, color: '' }, { ...good, meeting_type: 'مخترع' }, { ...good, meeting_type: 5 }, { ...good, title: 5, type: 'x', start_date: '??', end_date: '??' }, { ...good, title: 'ا'.repeat(256), description: [], location: 'ا'.repeat(256), notes: 5, color: '#12345678' },
    { ...good, end_date: good.start_date }, { ...good, end_date: `${year - 1}-01-01` }, { ...good, attendees: 'x' }, { ...good, attendees: ['x', 502, null] }, { ...good, attendees: [99999, 502] }, { ...good, all_day: 'x', is_public: 'x', is_recurring: 'x' }, { ...good, all_day: '1', is_public: 0 }, { ...good, recurrence_pattern: 'x', recurrence_end_date: `${year - 1}-01-01` }, { ...good, recurrence_end_date: '??' }])
    await go(t, 'planner', 'POST', '', body);
});
part('changing', async (t) => {
  const edit = { ...good, attendees: [502] };
  for (const [who, id] of [['guest1', 501], ['guest1', 504], ['guest1', 505], ['reader', 501], ['super', 503], ['planner', 508], ['planner', 512], ['planner', 99999], ['planner', 502]]) await go(t, who, 'PUT', `/${id}`, edit);
  for (const body of [{}, { ...edit, attendees: [99999] }, { ...edit, attendees: [] }, { title: 'مختصر', type: 'other', start_date: good.start_date, end_date: good.end_date }, { ...edit, type: 'task' }]) await go(t, 'planner', 'PUT', '/501', body);
  await go(t, 'planner', 'PATCH', '/501', edit);
  for (const [who, id] of [['reader', 510], ['guest1', 510], ['planner', 511], ['super', 511], ['planner', 510], ['planner', 510], ['planner', 508], ['nocal', 501]]) await go(t, who, 'DELETE', `/${id}`, {});
});
sameRows({
  events: "select id,tenant_id,title,description,type,meeting_type,start_date,end_date,color,all_day,location,user_id,attendees::jsonb,notes,is_recurring,recurrence_pattern,recurrence_end_date,is_public,deleted_at is null from calendar_events",
  audit: "select tenant_id,user_id,action,model_type,model_id,old_values::jsonb,new_values::jsonb from audit_logs where model_type<>'web_request' and action not like '%login%'",
});
part('better', async (t) => {
  await t.test('days that are not dates give an empty answer', async () => assert.deepEqual((await people.planner[1].send('GET', '/calendar/events?end=%3F&start=%3F', { mode: 'json' })).body, []));
  await t.test('a partner keeps their own calendar in Laravel', () => assert.rejects(same(people.partner1, 'GET', HOME), /must answer/));
  await t.test('a client has no calendar of the staff', async () => { for (const visitor of people.client) assert.equal((await visitor.send('GET', HOME)).status, 403); });
  await t.test('an event may lose its guests and its color', async () => {
    const answer = await people.planner[1].send('PUT', '/calendar/501', { body: { title: 'x', type: 'other', start_date: good.start_date, end_date: good.end_date, attendees: null, color: null } });
    assert.deepEqual([answer.status, sql(NEST_DB, 'select attendees is null, color from calendar_events where id=501')], [303, 't|#123456']);
  });
  await t.test('nobody of another company is invited', async () => { await people.planner[1].send('POST', '/calendar', { body: { ...good, attendees: [10, '502'] } }); assert.equal(sql(NEST_DB, 'select attendees from calendar_events order by id desc limit 1'), '[502]'); });
  await t.test('a company sees no roadmap of another', async () => {
    const { events } = (await people.other[1].send('GET', `/calendar?view=year&year=${year}`)).body.props;
    assert.ok(events.length && !events.some(({ id }) => /^(rtask|milestone)_/.test(id)));
  });
  await t.test('an event at the end of the day stays inside that day whatever the zone of the database is', async () => {
    const [, nest] = people.planner;
    const answer = await nest.send('GET', `/calendar/events?end=${today}&start=${today}`, { headers: { Accept: 'application/json' } });
    assert.ok(answer.body.some(({ id }) => id === 513));
  });
});
