// Attendance, shifts and work sites: the same requests on Laravel and NestJS, then the rows they wrote. Needs seed-hr-time.sql.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { both, part, sameRows, visits } from './steps.mjs';
import { betterThanLaravel, idOf, NEST_DB, signIn, sql } from './visitors.mjs';

const { people, enter, view, step } = visits({
  hidden: [/^\.body\.props\.(attendances|requests)\.data\.\d+\.\w+(\.\w+)?$/, /^\.body\.props\.attendance\.\w+(\.\w+)?$/, /^\.body\.props\.users\.\d+\.\w+$/, /^\.body\.props\.shift\.\w+$/, /^\.body\.props\.shifts\.data\.\d+\.deleted_at$/, /^\.body\.props\.sites\.\d+\.deleted_at$/, /^\.body\.props\.data\.(shifts|workSites\.sites)\.\d+\.deleted_at$/],
  // Laravel's own reader of this column always answers 0.
  other: [/\.overtime_minutes: \d+ <> 0$/, /^\.cache: "no-cache, private" <> "max-age=0/],
});
both("update users set status='inactive' where name='other'");
test('sign in', () => enter('chief', 'lead', 'mona', 'watcher', 'hrsettings', 'hrdesk', 'worker', 'super'));

part('screens', async (t) => {
  const lists = ['', '?page=2&per_page=5', '?user_id=123', '?date_from=2026-12-01&date_to=2026-12-30&status=present&user_id=123', '?department_id=101&is_late=1', '?is_late=0&per_page=100', '?status=nothing', '/create', '/live-map', '/live-map-data', '/9001', '/9001/edit', '/9004', '/9004/edit', '/9005', '/9005/edit',
    '/correction-requests', '/correction-requests?date_from=2026-12-26&date_to=2026-12-29&status=pending', '/correction-requests?user_id=123', '/correction-requests?date_from=y&date_to=2026-01-01&status=x&user_id=99999', '/correction-requests?date_from=2026-12-20&date_to=2026-12-01', '/correction-requests/create'].map((p) => `/hr/attendance${p}`);
  const shifts = ['', '?search=ور', '?is_active=true&search=Night&shift_type=night', '?is_active=false', '/create', '/101', '/101/edit', '/102'].map((p) => `/hr/shifts${p}`);
  for (const who of Object.keys(people)) for (const path of [...lists, ...shifts, '/hr/work-sites']) await view(t, who, path);
  for (const path of ['/hr/attendance/999999', '/hr/attendance/999999/edit', '/hr/shifts/103', '/hr/shifts/999999/edit']) await view(t, 'chief', path);
  for (const path of ['/hr/attendance', '/hr/attendance/9001', '/hr/shifts/101', '/hr/work-sites']) for (const mode of ['html', 'json']) { await view(t, 'chief', path, mode); await view(t, 'worker', path, mode); }
});

part('punch', async (t) => {
  const here = { location: '30.10000000, 31.30000000', lat: 30.1, lng: 31.3, accuracy: 12.6 };
  for (const [who, body] of [
    ['mona', {}], ['mona', { ...here, lat: 91, lng: 'x', accuracy: -1, work_from: 'moon', notes: 'n'.repeat(501), location: 'l'.repeat(501) }], ['mona', { location: 'هنا' }], ['mona', { location: 'هنا', lat: 30.1 }], ['mona', { ...here, lat: 30.11 }], ['mona', { ...here, lat: 30.1017, accuracy: 900 }],
    ['worker', here], ['watcher', here], ['mona', { ...here, notes: 'بداية' }], ['mona', { ...here, work_from: 'field', notes: 'ثانية' }], ['lead', { location: '29.5, 31.5' }], ['chief', { ...here, work_from: 'home' }],
  ]) await step(t, who, 'POST', '/hr/attendance/check-in', body);
  for (const who of ['mona', 'lead', 'chief', 'watcher']) await view(t, who, '/hr/attendance/live-map-data', 'json');
  await step(t, 'watcher', 'POST', '/hr/attendance/check-out', here);
  both("update attendance_logs set check_in_at = date + case when notes = 'ثانية' then '08:50'::time when notes = 'بداية' then '08:40:30' when user_id = 123 then '08:20' when user_id = 122 then '08:35' else '08:25' end where date = now()::date and user_id <> 124");
  // Both leave at the same minute as far as the figures go.
  for (const body of [{}, { ...here, lng: 200, notes: 5 }, { ...here, lat: 31 }, { ...here, notes: 'نهاية' }, { ...here, accuracy: 0 }, here]) await step(t, 'mona', 'POST', '/hr/attendance/check-out', body);
  await step(t, 'lead', 'POST', '/hr/attendance/check-out', { location: 'من غير خريطة' }); await step(t, 'chief', 'POST', '/hr/attendance/check-out', here);
  // A row that was deleted comes back with the next check in.
  both("update attendances set deleted_at = now()::timestamp(0) where user_id = 121 and date = now()::date"); await step(t, 'chief', 'POST', '/hr/attendance/check-in', here);
});

part('rows', async (t) => {
  const row = { user_id: 124, date: '2026-12-29', check_in: '08:40', check_out: '18:00', work_from: 'office', notes: 'يدوي', locations: [{ label: 'موقع أ', work_site_id: 101 }, { label: 'خارجي', work_site_id: null }] };
  for (const [who, body] of [
    ['chief', {}], ['chief', { ...row, user_id: 99999, date: '2027-02-01', check_in: '9', check_out: '07:00', work_from: 'x', status: 'x', notes: 'n'.repeat(501), locations: 'x' }], ['chief', { ...row, check_out: '08:40' }], ['chief', { ...row, locations: [{ label: '' }, { label: 'x', work_site_id: 104 }, { label: 'y', work_site_id: 'z' }] }],
    ['chief', { ...row, locations: Array.from({ length: 11 }, () => ({ label: 'x' })) }], ['mona', row], ['chief', row], ['chief', { ...row, date: '2026-12-28', user_id: 123, check_in: '08:15:30', check_out: '17:00:29' }], ['chief', { ...row, date: '2026-12-27', check_out: null }], ['chief', { ...row, date: '2026-12-26', check_in: null, check_out: null, status: 'casual_leave', locations: [] }],
    ['chief', { ...row, date: '2026-12-25', check_in: null, check_out: '15:00' }], ['chief', { user_id: 124, date: '2026-12-29', status: 'half_day' }],
  ]) await step(t, who, 'POST', '/hr/attendance', body);
  const change = { date: '2026-12-30', check_in: '08:45', check_out: '14:10', work_from: 'remote', notes: 'تعديل', status: 'late', locations: [] };
  for (const [who, id, body] of [['chief', 9001, change], ['chief', 9001, { ...change, check_out: '08:00' }], ['mona', 9001, change], ['chief', 9004, change], ['chief', 9005, { ...change, check_in: '19:00', check_out: '23:00', status: 'present', locations: [{ label: 'أ', work_site_id: 105 }] }], ['chief', 9003, { status: 'on_leave' }]]) {
    await step(t, who, 'PUT', `/hr/attendance/${id}`, body, { referer: `/hr/attendance/${id}/edit` });
  }
  // Laravel loses the hours when only one of the two times is changed, so these are checked at the end.
  for (const [who, id] of [['mona', 9001], ['chief', 9004], ['chief', 9003], ['chief', 9003]]) await step(t, who, 'DELETE', `/hr/attendance/${id}`);
});

part('corrections', async (t) => {
  const ask = { attendance_id: null, date: '2026-12-29', requested_check_in: '08:30', requested_check_out: '16:45', reason: 'نسيت', request_type: 'missing_entry' };
  const form = { referer: '/hr/attendance/correction-requests/create' };
  for (const [who, body] of [['mona', {}], ['mona', { ...ask, date: '2027-01-02', requested_check_in: 'x', requested_check_out: '08:00', request_type: 'x', reason: 'r'.repeat(501), attendance_id: 999999 }], ['mona', { ...ask, requested_check_in: '17:00' }], ['lead', { ...ask, request_type: 'correction', date: '2026-11-01' }],
    ['lead', { ...ask, request_type: 'correction', date: '2026-12-30', requested_check_in: null }], ['lead', { ...ask, date: '2026-12-22' }], ['lead', { ...ask, date: '2026-12-22' }], ['watcher', ask]]) await step(t, who, 'POST', '/hr/attendance/correction-request', body, { ...form, look: who === 'watcher' ? '/hr/attendance' : form.referer });
  const list = { referer: '/hr/attendance/correction-requests' };
  await step(t, 'mona', 'POST', '/hr/attendance/correction-requests/502/approve', undefined, form); await step(t, 'chief', 'POST', '/hr/attendance/correction-requests/99999/approve', undefined, list);
  for (const id of [502, 502, 504]) await step(t, 'chief', 'POST', `/hr/attendance/correction-requests/${id}/approve`, undefined, list);
  for (const [id, body] of [[506, {}], [506, { rejection_reason: 'لا' }], [506, { rejection_reason: 'لا' }]]) await step(t, 'chief', 'POST', `/hr/attendance/correction-requests/${id}/reject`, body, list);
  const [day] = ['2026-12-22'].map((date) => idOf('attendance_requests', `user_id=122 and date='${date}'`));
  for (const body of [{}, { ids: 'x' }, { ids: ['x', 1] }, { ids: [day, 505, 99999, 506] }, { ids: [505] }]) await step(t, 'chief', 'POST', '/hr/attendance/correction-requests/bulk-approve', body, list);
  await step(t, 'mona', 'POST', '/hr/attendance/correction-requests/bulk-approve', { ids: [501] }, form);
});

part('shifts', async (t) => {
  const shift = { name: 'Evening', name_ar: 'مسائي', shift_type: 'regular', start_time: '14:00', end_time: '22:00', duration_minutes: 480, break_start_time: '18:00', break_end_time: '18:45', break_duration_minutes: 45, working_days: ['sunday', 'monday'], color: '#123456', description: 'x', is_active: true };
  const list = { referer: '/hr/shifts' };
  const settings = { referer: '/hr/settings?category=attendance', look: '/hr/shifts' };
  for (const [who, body, where] of [
    ['chief', {}, list], ['chief', { ...shift, name: 'n'.repeat(256), shift_type: 'morning', start_time: '25:00', end_time: 'x', duration_minutes: -1, break_start_time: 'x', break_duration_minutes: 'x', working_days: ['sunday', 'x'], color: '#1234567', is_active: 'x', description: 5 }, list], ['chief', { ...shift, working_days: 'x' }, list],
    ['watcher', shift, { referer: '/hr/attendance' }], ['chief', shift, list], ['chief', { ...shift, name: 'ليل', start_time: '22:30:00', end_time: '06:00:00', duration_minutes: null, break_start_time: '23:50', break_end_time: '00:20', break_duration_minutes: null, working_days: [], description: null }, list], ['hrsettings', { ...shift, name: 'من الإعدادات' }, settings],
  ]) await step(t, who, 'POST', '/hr/shifts', body, where);
  const id = idOf('shifts', "name='Evening'");
  for (const [who, body, where] of [['chief', { ...shift, name_ar: null, is_active: false, working_days: null }, list], ['hrsettings', { ...shift, end_time: '23:00:00', duration_minutes: 540 }, settings], ['chief', { ...shift, start_time: '' }, list], ['watcher', shift, { referer: '/hr/attendance' }]]) { await step(t, who, 'PUT', `/hr/shifts/${id}`, body, where); await view(t, 'chief', `/hr/shifts/${id}`); }
  await step(t, 'chief', 'DELETE', '/hr/shifts/101', undefined, list); await step(t, 'hrsettings', 'DELETE', `/hr/shifts/${id}`, undefined, settings); await step(t, 'chief', 'DELETE', `/hr/shifts/${id}`, undefined, list); await step(t, 'chief', 'DELETE', `/hr/shifts/${id}`, undefined, list);

  const site = { name: 'موقع جديد', lat: '30.0444196', lng: 31.2357116, radius: 120, project_id: 901 };
  const sites = { referer: '/hr/work-sites' };
  for (const [who, body, where] of [['chief', {}, sites], ['chief', { ...site, name: 'n'.repeat(256), lat: 91, lng: 'x', radius: 19, project_id: 99999 }, sites], ['mona', site, { referer: '/hr/attendance' }], ['chief', site, sites], ['hrsettings', { ...site, name: 'من الإعدادات', project_id: null }, { ...settings, look: '/hr/work-sites' }]]) await step(t, who, 'POST', '/hr/work-sites', body, where);
  await betterThanLaravel(people.chief, ['radius', 'project_id'], 'POST', '/hr/work-sites', { body: { ...site, radius: 'x', project_id: 'x' } });
  const made = idOf('work_sites', "name='موقع جديد'");
  await step(t, 'chief', 'PUT', `/hr/work-sites/${made}`, { ...site, name: 'موقع معدل', radius: '5000', project_id: null }, sites); await step(t, 'chief', 'PUT', `/hr/work-sites/${made}`, { ...site, radius: 5001 }, sites);
  for (const id of [101, 103, 105, made, made]) await step(t, 'chief', 'DELETE', `/hr/work-sites/${id}`, undefined, sites);
});

part('places', async (t) => {
  const sites = { referer: '/hr/work-sites' }; const site = { name: 'من لينك', radius: 100 };
  for (const [n, map_url] of ['30.0444, 31.2357', '30.0444، 31.2357', 'https://www.google.com/maps/place/X/@1.5,2.5,17z/data=!3d30.04!4d31.23', 'https://maps.google.com/?q=30.1,%2031.2', 'https://www.google.com/maps/search/30.0444,+31.2357', 'https://www.google.com/maps/@30.5,31.5,12z', 'https://evil.test/x', 'http://maps.app.goo.gl/abc', '95.5, 31', 'x'.repeat(2001), ' '].entries()) await step(t, 'chief', 'POST', '/hr/work-sites', { ...site, name: `من لينك ${n}`, map_url }, sites);
  await step(t, 'chief', 'PUT', '/hr/work-sites/103', { name: 'موقع ج', lat: 30.07, lng: 31.25, radius: 200, map_url: '30.2, 31.3' }, sites);
  const day = (who, body) => step(t, who, 'POST', '/hr/work-sites/daily', body, sites);
  const one = { user_id: 123, work_site_id: 103, date: '2027-01-01' };
  both("insert into daily_work_sites (tenant_id,user_id,work_site_id,date,created_at,updated_at) values (1,126,101,now()::date - 1,now(),now())");
  const today = sql(NEST_DB, 'select now()::date'); const next = sql(NEST_DB, 'select now()::date + 3');
  for (const [who, body] of [['chief', {}], ['chief', { ...one, work_site_id: 'x', date: 'x' }], ['chief', { user_id: 99999, work_site_id: 104, date: '2026-01-01' }], ['chief', { ...one, date: '1-1-2027' }], ...['1-1-2026', '1-1-2099', '2026/01/01', '2027-02-31'].map((date) => ['chief', { ...one, date }]), ['mona', { ...one, date: today }], ['hrsettings', { ...one, date: today }], ['chief', { ...one, date: today }], ['chief', { ...one, date: today, work_site_id: 102 }], ['chief', { ...one, date: next }], ['chief', { ...one, user_id: 124, date: today }]]) { await day(who, body); both("select setval('daily_work_sites_id_seq', (select max(id) from daily_work_sites))"); }
  for (const who of ['mona', 'watcher', 'lead', 'chief']) await view(t, who, '/hr/attendance');
  // Only the site of the day counts that day.
  for (const body of [{ location: '30.1, 31.3', lat: 30.1, lng: 31.3, accuracy: 5 }, { location: '30.06, 31.24', lat: 30.06, lng: 31.24, accuracy: 5 }]) await step(t, 'mona', 'POST', '/hr/attendance/check-in', body);
  const made = idOf('daily_work_sites', `user_id=124`);
  for (const id of [102, 103]) await step(t, 'chief', 'DELETE', `/hr/work-sites/${id}`, undefined, sites);
  for (const [who, id] of [['mona', made], ['chief', made], ['chief', made]]) await step(t, who, 'DELETE', `/hr/work-sites/daily/${id}`, undefined, sites);
  for (const locations of [[{ label: 'هنا', map_url: 'https://maps.google.com/?q=1,2' }], [{ label: 'هنا', map_url: 'x' }], [{ label: 'هنا', map_url: 'javascript:alert(1)' }], [{ label: 'هنا', map_url: null }]]) await step(t, 'chief', 'POST', '/hr/attendance', { user_id: 124, date: '2026-12-15', check_in: '09:00', check_out: '17:00', work_from: 'office', locations }, { referer: '/hr/attendance/create', look: '/hr/attendance' });
  const page = { referer: '/hr/attendance/correction-requests' };
  for (const [who, body] of [['chief', {}], ['mona', { ids: [501] }], ['chief', { ids: [501, 502, 505, 99999], rejection_reason: 'غير مثبت' }], ['chief', { ids: [504] }], ['chief', { ids: [506], rejection_reason: 'r'.repeat(501) }]]) await step(t, who, 'POST', '/hr/attendance/correction-requests/bulk-reject', body, page);
  // The settings of HR are one page, and a tab opens the lists.
  for (const who of Object.keys(people)) for (const path of ['', '?category=organization&section=penaltyTypes', '?section=x', '?category=attendance']) await view(t, who, `/hr/settings${path}`);
  for (const who of ['chief', 'hrsettings', 'hrdesk', 'worker']) for (const path of ['/system/settings/modules/hr', '/system/settings/modules/crm', '/finance/settings']) await view(t, who, path);
  await step(t, 'hrsettings', 'PUT', '/system/settings/modules/hr', { _partial: true, late_grace_minutes: 7 }, { referer: '/hr/settings' }); await step(t, 'hrsettings', 'PUT', '/system/settings/modules/crm', { _partial: true }, { referer: '/hr/settings' });
});

sameRows({
  daily: 'select user_id,work_site_id,date,tenant_id from daily_work_sites order by 1,3',
  attendances: "select user_id,date,to_char(check_in,'HH24:MI'),to_char(check_out,'HH24:MI'),case when date=now()::date then 0 else total_hours end,case when date=now()::date then 0 else overtime_minutes end,status,is_late,case when date=now()::date and user_id in (121,122) then 0 else late_minutes end,is_early_leave,case when date=now()::date then 0 else early_leave_minutes end,work_from,notes,check_in_ip,check_out_ip,check_in_location,check_out_location,check_in_lat,check_out_lng,locations::jsonb,tenant_id,deleted_at is null from attendances order by 1,2",
  logs: "select user_id,date,to_char(check_in_at,'HH24:MI'),check_out_at is null,check_in_lat,check_in_lng,check_in_accuracy,check_out_lat,check_out_lng,check_out_accuracy,work_from,notes from attendance_logs order by 1,2,3",
  timesheets: "select user_id,project_id,date,start_time,end_time is null,description,status,approved_at is null,approved_by,tenant_id,attendance_log_id from timesheets order by 1,3,4",
  requests: 'select id,user_id,attendance_id,date,requested_check_in,requested_check_out,reason,request_type,status,approved_by,approved_at is null,rejection_reason from attendance_requests order by 1',
  shifts: 'select id,name,name_ar,shift_type,start_time,end_time,duration_minutes,break_start_time,break_end_time,break_duration_minutes,working_days::jsonb,color,description,is_active,tenant_id,deleted_at is null from shifts order by 1',
  sites: 'select id,name,lat,lng,radius,project_id,tenant_id,deleted_at is null from work_sites order by 1',
});

part('better', async (t) => {
  const [, chief] = people.chief;
  const [, mona] = people.mona;
  const send = async (visitor, method, path, body, status = 302) => { const answer = await visitor.send(method, path, { body }); assert.equal(answer.status, status, JSON.stringify(answer.body)); return answer; };
  const row = (where) => sql(NEST_DB, `select check_in,check_out,total_hours,overtime_minutes,is_late,late_minutes,is_early_leave,early_leave_minutes,status from attendances where ${where}`);
  await t.test('changing one time of a past day keeps the hours', async () => {
    await send(chief, 'PUT', '/hr/attendance/9001', { check_out: '17:45' }, 303);
    assert.equal(row('id=9001'), '08:20:00|17:45:00|565|85|f|0|f|0|present');
    // Laravel also forgets that someone left early once anything else on the day is changed.
    await send(chief, 'PUT', '/hr/attendance/9001', { check_out: '15:00' }, 303); await send(chief, 'PUT', '/hr/attendance/9001', { notes: 'x' }, 303);
    assert.equal(row('id=9001'), '08:20:00|15:00:00|400|0|f|0|t|90|present');
  });
  await t.test('approving a missing time counts the day and books the project', async () => {
    await send(chief, 'POST', '/hr/attendance/correction-requests/501/approve');
    assert.equal(row('id=9002'), '09:05:00|17:00:00|475|0|t|35|f|0|present');
    assert.equal(sql(NEST_DB, "select project_id,hours,status,start_time,end_time from timesheets where user_id=123 and date=(select date from attendances where id=9002)"), '901|7.92|approved|09:05:00|17:00:00');
  });
  await t.test('nobody asks for a change to a colleague\'s day', async () => {
    const answer = await mona.send('POST', '/hr/attendance/correction-request', { mode: 'json', body: { attendance_id: 9005, date: '2026-12-10', reason: 'x', request_type: 'correction' } });
    assert.deepEqual(Object.keys(answer.body.errors), ['attendance_id']);
  });
  await t.test('a shift keeps a length worked out from its new times', async () => {
    await send(chief, 'PUT', '/hr/shifts/102', { name: 'Night', shift_type: 'night', start_time: '21:00', end_time: '03:30' }, 303);
    assert.equal(sql(NEST_DB, 'select duration_minutes,break_duration_minutes from shifts where id=102'), '390|0');
  });
  await t.test('another company sees and changes none of it', async () => {
    both("update users set role='admin', status='active' where name='other'");
    const [, other] = await signIn('other');
    for (const path of ['/hr/attendance/9001', '/hr/attendance/9001/edit', '/hr/shifts/101', '/hr/shifts/101/edit']) await send(other, 'GET', path, undefined, 404);
    for (const [method, path] of [['PUT', '/hr/attendance/9001'], ['DELETE', '/hr/attendance/9001'], ['POST', '/hr/attendance/correction-requests/503/approve'], ['POST', '/hr/attendance/correction-requests/503/reject'], ['DELETE', '/hr/shifts/101'], ['PUT', '/hr/work-sites/101'], ['DELETE', '/hr/work-sites/101']]) await send(other, method, path, {}, 404);
    const props = async (path) => (await send(other, 'GET', path, undefined, 200)).body.props;
    assert.equal((await props('/hr/attendance')).attendances.total, 0); assert.equal((await props('/hr/attendance/correction-requests')).requests.total, 0);
    assert.deepEqual((await props('/hr/attendance')).users.map((u) => u.name), ['other']); assert.deepEqual((await props('/hr/work-sites')).sites.map((s) => s.id), [104]);
    assert.deepEqual((await other.send('GET', '/hr/attendance/live-map-data', { mode: 'json' })).body.users, []);
    const wrong = await other.send('POST', '/hr/attendance', { mode: 'json', body: { user_id: 123, date: '2026-12-20', locations: [{ label: 'x', work_site_id: 101 }] } });
    assert.deepEqual(Object.keys(wrong.body.errors).sort(), ['locations.0.work_site_id', 'user_id']);
    await send(other, 'POST', '/hr/attendance/correction-requests/bulk-approve', { ids: [503] }); assert.equal(sql(NEST_DB, 'select status from attendance_requests where id=503'), 'pending');
  });
});
