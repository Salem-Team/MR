// The client's own account: what it opens, what is hidden from it, and where it is sent instead. Runs on any seed that has clients with papers.
import { both, NOTIFICATIONS, part, sameRows, visits } from './steps.mjs';
import { test } from 'node:test';
import { LARAVEL_DB, sql } from './visitors.mjs';

// Internal notes of a ticket stay inside the office. Laravel sends them to the client too.
const SESSION = /^\.body\.props\.(securityPreview\.)?(currentSessionId|events\.\d+\.(session_id|is_current_session))/;
const OURS = new Set(sql(LARAVEL_DB, 'select id from users where tenant_id = 1').split('\n').map(Number));
// Laravel reads these lists in no order of its own.
const byId = (rows) => Array.isArray(rows) && rows.sort((a, b) => a.id - b.id);
const tidyFor = () => (body) => {
  const props = body?.props;
  // Laravel offers the people of every company here.
  if (props?.edit_form) props.edit_form.sales_users = props.edit_form.sales_users.filter(({ id }) => OURS.has(id));
  if (props?.agents) props.agents = props.agents.filter(({ id }) => OURS.has(id));
  // A refusal before the page's own rules run carries less around it there.
  if (body?.component === 'errors/UnifiedErrorPage') body.props = { status: props.statusCode };
  for (const list of [props?.agents, props?.contracts?.data, props?.projects?.data, props?.documents, props?.project?.team_members, props?.project?.attachments, props?.tasks]) byId(list);
  for (const project of props?.projects?.data ?? []) { byId(project.tasks); byId(project.team_members); }
};
// A page closed to the client is refused earlier in Laravel than where it says not to keep the answer, and after it looks for the record in the address.
const { enter, view: seen, step, paper } = visits({ tidy: tidyFor, other: [SESSION, /^\.cache/, /^\.body\.props\.adaptive_ux\.suggestions/], hidden: [/^\.body\.props\.contracts\.data\.\d+\.(client\.|party_user)/, /^\.body\.props\.edit_form\.client\.(assignee|branch|helpers|status|qualifier|lead_status|lead_sub_status|\w+_count)\b/] });
const view = (t, who, path, mode = 'inertia') => seen(t, who, path, mode, tidyFor());
// The client whose file holds most.
const count = (table) => `(select count(*) from ${table} x where x.client_id = c.id)`;
const [CLIENT, OTHER] = sql(LARAVEL_DB, `select c.id from clients c where c.tenant_id = 1 and c.deleted_at is null order by (${count('projects')} > 0)::int + (${count('contracts')} > 0)::int + (${count('invoices')} > 0)::int + (${count('client_boqs')} > 0)::int + (${count('client_documents')} > 0)::int desc, c.id limit 2`).split('\n').map(Number);
const MAY = ['clients.view', 'clients.export', 'clients.boq.view', 'work.projects.view', 'work.contracts.view', 'finance.invoices.view', 'finance.dashboard.view', 'finance.reports.view', 'tickets.view', 'tickets.create', 'tickets.edit', 'notifications.view', 'work.tasks.view', 'clients.history.view'];
const MORE = [...MAY, 'clients.edit', 'clients.boq.edit', 'finance.price_quotes.view', 'finance.estimates.view', 'crm.deals.view', 'work.projects.edit', 'work.tasks.create', 'work.tasks.edit', 'work.contracts.edit', 'work.contracts.create', 'warehouses.movements.view', 'finance.expenses.view', 'finance.progress_claims.view', 'tickets.view_all', 'leads.view', 'finance.invoices.edit'];
both(`update users set portal_client_id=${CLIENT}, permissions='${JSON.stringify(MAY)}' where id=7`);
both(`insert into users (id,name,email,password,role,status,tenant_id,permissions,portal_client_id,created_at,updated_at) select v.id,v.name,v.name||'@parity.test',u.password,'client','active',1,v.can::json,v.client,now(),now() from users u, (values (971,'richclient','${JSON.stringify(MORE)}',${CLIENT}),(972,'mailclient','${JSON.stringify(MAY)}',null),(973,'nobodys','${JSON.stringify(MAY)}',null),(974,'bareclient','[]',${CLIENT})) v(id,name,can,client) where u.id=7`);
both(`update clients set email='MailClient@parity.test' where id=${OTHER}`);
both(`insert into tickets (id,tenant_id,ticket_number,subject,description,status,priority,type,requester_id,client_id,last_response_at,created_at,updated_at) values (991,1,'TKT-A','له','وصف','open','high','support',7,${CLIENT},now(),now()-interval '1 hour',now()),(992,1,'TKT-B','لغيره','وصف','closed','low','bug',7,${OTHER},now(),now()-interval '2 hours',now()),(993,1,'TKT-C','بلا عميل','وصف','resolved','low',null,973,null,now(),now()-interval '3 hours',now())`);
both(`insert into ticket_messages (ticket_id,user_id,message,is_internal,created_at,updated_at) values (991,1,'رد',false,now(),now())`);
const WHO = ['client', 'richclient', 'mailclient', 'nobodys', 'bareclient'];
test('sign in', () => enter(...WHO));

const ids = (table, where) => sql(LARAVEL_DB, `select id from ${table} where deleted_at is null and (${where}) order by id limit 3`).split('\n').filter(Boolean);
const two = (table, root, ...ends) => [...ids(table, `client_id = ${CLIENT}`), ...ids(table, `client_id is distinct from ${CLIENT}`).slice(0, 2)].flatMap((id) => ['', ...ends].map((end) => `${root}/${id}${end}`));
part('pages', async (t) => {
  const paths = ['/leads', `/leads/${CLIENT}`, `/leads/${CLIENT}?edit=1`, `/leads/${OTHER}`, '/leads/99999', `/leads/${CLIENT}/boq`, `/leads/${OTHER}/boq`, '/leads/create', '/projects', '/projects?search=a&status=in_progress', '/projects/overview', ...two('projects', '/projects'),
    '/work/contracts', '/work/contracts?kind=boq', '/work/contracts?kind=3d', '/work/contracts/create', ...two('contracts', '/work/contracts'), '/finance/invoices', `/finance/invoices?client_id=${OTHER}`, '/finance/invoices?status=paid', '/finance/invoices/create', ...two('invoices', '/finance/invoices'),
    '/finance/reports/client-statement', `/finance/reports/client-statement?client_id=${OTHER}&end_date=2027-12-31&start_date=2026-01-01`, '/finance/reports/income-statement', '/tickets', '/tickets?search=TKT&status=open', '/tickets/create', '/tickets/991', '/tickets/992', '/tickets/993', '/tickets/991/edit', '/tickets/export',
    '/account/settings', '/account/security', '/notifications', '/notifications/history', '/dashboard', '/calendar', '/hr/attendance', '/', '/login', '/technical-office', '/system/settings', '/inventory', '/user/confirm-password'];
  for (const who of WHO) for (const path of paths) await view(t, who, path);
  for (const path of ['/dashboard', `/leads/${CLIENT}`, '/work/contracts']) for (const mode of ['html', 'json']) for (const who of path.startsWith('/leads') ? ['client'] : ['client', 'nobodys']) await view(t, who, path, mode);
});
part('prints', async (t) => {
  for (const who of ['client', 'richclient', 'mailclient', 'bareclient']) { if (who !== 'mailclient' && who !== 'bareclient') { await paper(t, who, `/leads/${CLIENT}/export?format=html`); await view(t, who, `/leads/${CLIENT}/export?format=excel`, 'html'); await view(t, who, `/leads/${CLIENT}/boq/export?format=excel`, 'html'); } if (who !== 'bareclient') await view(t, who, `/leads/${OTHER}/export`); await view(t, who, `/leads/${OTHER}/boq/export`); }
  for (const id of ids('contracts', `client_id = ${CLIENT}`)) await paper(t, 'client', `/work/contracts/${id}/print`); for (const id of ids('contracts', `client_id <> ${CLIENT}`).slice(0, 1)) await view(t, 'client', `/work/contracts/${id}/print`);
});
part('changes', async (t) => {
  const ticket = { subject: 'طلب', description: 'تفاصيل', priority: 'high', type: 'support', client_id: OTHER }; const at = { referer: '/tickets', look: '/tickets' };
  for (const who of WHO) { await step(t, who, 'POST', '/tickets', ticket, at); await step(t, who, 'POST', '/tickets', {}, at); }
  for (const who of WHO) for (const id of [991, 992, 993]) await step(t, who, 'POST', `/tickets/${id}/reply`, { message: 'رد العميل', is_internal: true }, { referer: `/tickets/${id}` });
  for (const [method, path, body] of [['PUT', '/tickets/991', ticket], ['DELETE', '/tickets/991'], ['PATCH', '/tickets/991/status', { status: 'closed' }], ['PUT', `/leads/${CLIENT}`, { name: 'x' }], ['DELETE', `/leads/${CLIENT}`], ['POST', '/work/contracts', { subject: 'x' }], ['POST', '/projects', { name: 'x' }], ['POST', '/notifications/read-all'],
    ['POST', `/leads/${CLIENT}/workflow/complete`, {}], ['PATCH', `/projects/${ids('projects', `client_id = ${CLIENT}`)[0]}/status`, { status: 'completed' }]]) for (const who of ['client', 'richclient']) await step(t, who, method, path, body, at);
});
sameRows({
  tickets: "select id,ticket_number,subject,description,status,priority,type,category,assigned_to,requester_id,client_id,tenant_id,deleted_at is null from tickets", messages: 'select ticket_id,user_id,message,is_internal from ticket_messages',
  clients: 'select id,name,status,deleted_at is null from clients', log: "select client_id,user_id,action,description from client_activities where action='ticket_created'", notifications: NOTIFICATIONS,
});
