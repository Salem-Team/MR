// The papers in an employee's file: adding, opening and removing them. Needs seed-hr.sql.
import { both, NOTIFICATIONS, part, sameRows, visits } from './steps.mjs';
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { FILES, idOf, same } from './visitors.mjs';

const { people, enter, step, view, allow } = visits({ hidden: [/^\.body\.props\.(employee|payrollPreview)\./] });
both("update users set status='inactive' where name='other'");
test('sign in', () => enter('super', 'hrboss', 'hrdesk', 'branchboss', 'worker'));

part('documents', async (t) => {
  const at = '/hr/employees/111'; const to = `${at}/documents`; const pdf = ['أ ب.pdf', FILES.pdf, 'application/pdf']; const paper = { document_type: 'contract', name: ' عقد ', notes: 'ملاحظة' };
  const send = (who, body, file, path = to, look = at) => step(t, who, 'POST', path, body, { referer: at, look, files: { file } });
  for (const file of [['x.pdf', FILES.text, 'application/pdf'], ['x.html', FILES.html, 'text/html'], pdf]) await send('super', paper, file);
  await send('super', { document_type: 'x', name: 'n'.repeat(256), notes: 'n'.repeat(2001) }, pdf); await send('super', { document_type: 'cv' }, ['صورة.PNG', FILES.png, 'image/png']); await step(t, 'super', 'POST', to, paper, { referer: at });
  for (const who of ['hrboss', 'hrdesk', 'branchboss', 'worker']) await send(who, paper, pdf); await send('branchboss', paper, pdf, '/hr/employees/112/documents', '/hr/employees/112'); await send('super', paper, pdf, '/hr/employees/99999/documents');
  const id = idOf('employee_documents', "id = (select min(id) from employee_documents where id < 101)");
  const open = (who, path) => t.test(`${path} as ${who}`, () => same(people[who], 'GET', path, { mode: 'html', allow: (found) => allow(found).filter((line) => !/^\.cache: /.test(line)) }));
  for (const who of Object.keys(people)) for (const end of ['view', 'download']) await open(who, `${to}/${id}/${end}`);
  // Laravel has a plain page for what is not there. NestJS shows the not-found screen of the system.
  const missing = (who, path) => t.test(`${path} is missing for ${who}`, async () => { const [a, b] = await Promise.all(people[who].map((visitor) => visitor.send('GET', path, { mode: 'html' }))); assert.equal(b.status, a.status); assert.ok(b.status >= 400); });
  for (const path of [`${to}/101/view`, `${to}/99999/view`, `/hr/employees/112/documents/${id}/view`, `/hr/employees/112/documents/${id}/download`, `/hr/employees/99999/documents/${id}/view`]) await missing('super', path);
  for (const [who, path] of [['worker', `${to}/${id}`], ['hrdesk', `${to}/${id}`], ['branchboss', `/hr/employees/112/documents/${id}`], ['super', `${to}/${id}`], ['super', `${to}/${id}`], ['super', `/hr/employees/112/documents/${id + 1}`], ['hrboss', `${to}/101`]]) await step(t, who, 'DELETE', path, undefined, { referer: at });
  await missing('super', `${to}/${id}/view`); await view(t, 'super', at);
});
sameRows({
  documents: "select id,user_id,document_type,name,original_filename,regexp_replace(file_path,'[0-9]{9,}_[A-Za-z0-9]{10,12}','R'),file_size,mime_type,uploaded_by,notes,tenant_id,deleted_at is null from employee_documents",
  audit: "select model_type,model_id,action,user_id,description,old_values::jsonb,new_values::jsonb from audit_logs where action not in ('login','logout') and model_type<>'web_request'", notifications: NOTIFICATIONS,
});
