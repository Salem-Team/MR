// The settings of the system: every module's page, numbering, the stages of projects and the form of projects. Runs on the data of the journey.
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { both, part, sameRows, visits } from './steps.mjs';
import { FILES } from './visitors.mjs';

// A picture gets a name by chance.
const { enter, view, step } = visits({ other: [/fields\.\d+\.value: "\/storage\/settings\/\w{40}\.(\w+)" <> "\/storage\/settings\/\w{40}\.\1"$/] });
const MODULES = JSON.parse(readFileSync(new URL('../../src/common/module-settings.json', import.meta.url)));
const at = (slug) => `/system/settings/modules/${slug}`;
const nameOf = (field) => field.key.split('.').at(-1);
const good = ({ type, options, default: value, min, nullable, pattern }) => (pattern ? '312345678901233' : ({ bool: '1', int: String((min ?? 0) + 2), decimal: '3.50', string: ' ص-2 ', text: nullable ? '' : 'نص جديد', textarea: nullable ? null : 'سطر\nآخر', select: Object.keys(options ?? {}).at(-1) ?? value, multiselect: [...Object.keys(options ?? {}).slice(0, 2), Object.keys(options ?? {})[0]].filter(Boolean) })[type]);
const all = (fields, value) => Object.fromEntries(fields.filter(({ type }) => type !== 'image').map((field) => [nameOf(field), typeof value === 'function' ? value(field) : value]));
test('sign in', async () => { await enter('super', 'crmboss', 'worker', 'matother', 'admin'); });

const saving = (slugs) => async (t) => {
  for (const slug of slugs) {
    const { fields } = MODULES[slug]; const look = { referer: at(slug) };
    await view(t, 'super', at(slug)); await view(t, 'crmboss', at(slug));
    for (const body of [{}, all(fields, ({ type }) => 'x'.repeat(['string', 'text'].includes(type) ? 256 : 3)), all(fields.filter(({ rules }) => !rules), ['a']), all(fields, -5), all(fields, '99999999999'), { _partial: '1', [nameOf(fields[0])]: good(fields[0]) }, { _partial: true, nothing: 1 }, all(fields, good), all(fields, (field) => field.default)]) await step(t, 'super', 'PUT', at(slug), body, look);
  }
};
const slugs = Object.keys(MODULES); const half = Math.ceil(slugs.length / 2);
part('modules', saving(slugs.slice(0, half)));
part('more', saving(slugs.slice(half)));
part('general', async (t) => {
  for (const who of ['super', 'admin', 'crmboss', 'worker', 'matother']) for (const path of ['/system/settings', '/system/settings/general', '/system/settings/project-stages', '/system/settings/project-form', at('crm'), at('nothing'), at('constructor')]) await view(t, who, path);
  await step(t, 'worker', 'PUT', '/system/settings', { reset_file_numbering_per_branch: true }, { look: '/notifications' }); await step(t, 'worker', 'PUT', at('hr'), {}, { look: '/notifications' });
  const general = { referer: '/system/settings/general' };
  for (const body of [{ reset_file_numbering_per_branch: true, auto_create_project_from_contract: 'on' }, { reset_file_numbering_per_branch: 'true' }, { auto_create_project_from_contract: false }, {}]) await step(t, 'super', 'PUT', '/system/settings', body, general);
  await step(t, 'matother', 'PUT', '/system/settings', { reset_file_numbering_per_branch: 1 }, general);
  // Without its row. Laravel then adds another one each time it is read.
  both('delete from system_settings'); await view(t, 'super', '/system/settings/general');

  const stages = '/system/settings/project-stages'; const stage = { key: 'visit', title: 'معاينة', visible: true };
  for (const list of [undefined, [], 'x', [{ ...stage, visible: false }], [stage, stage], [{ ...stage, key: 'X!' }], [{ ...stage, key: 'constructor' }], [{ ...stage, title: '' }], [{ ...stage, title: 'ا'.repeat(51), visible: 'z' }], [{}], Array.from({ length: 21 }, (_, i) => ({ ...stage, key: `c_${i}` })), [stage, { key: 'c_new1', title: 'مرحلة', visible: '1' }, { key: 'data', title: 'بيانات', visible: 0, extra: 1 }]]) await step(t, 'super', 'PUT', stages, { stages: list }, { referer: stages });
  await step(t, 'matother', 'PUT', stages, { stages: [stage] }, { referer: stages });

  const form = '/system/settings/project-form'; const look = { referer: form };
  const field = { key: 'name', label: 'الاسم', type: 'text', step: 'one', required: true, visible: true, half: false, options: [] };
  const whole = { steps: [{ key: 'one', title: 'واحد' }], review: false, fields: [field] };
  for (const body of [{}, { ...whole, fields: [{ ...field, key: 'work_type', type: 'select' }] }, { ...whole, fields: [{ ...field, key: 'unit_type', type: 'select' }] }, { ...whole, fields: [{ ...field, key: 'phone' }] }, { ...whole, fields: [{ ...field, key: 'constructor' }] }, { ...whole, lists: { source: ['أ'] } }, { ...whole, lists: { unit_type: [] } },
    { ...whole, lists: { unit_type: ['شقة', 'بدروم'] }, fields: [field, { ...field, key: 'work_type', type: 'select', options: ['أ', 'ب'], required: false }, { ...field, key: 'c_extra1', type: 'date', step: 'one', label: 'تاريخ' }] }]) await step(t, 'super', 'PUT', form, body, look);
  await step(t, 'crmboss', 'PUT', form, whole, look); await step(t, 'matother', 'PUT', form, { ...whole, lists: { unit_type: ['قصر'] } }, look); await view(t, 'super', '/projects/create');
});
part('picture', async (t) => {
  const [slug, { fields }] = Object.entries(MODULES).find(([, { fields: list }]) => list.some(({ type }) => type === 'image')); const name = nameOf(fields.find(({ type }) => type === 'image'));
  for (const file of [['a.pdf', FILES.pdf], ['a.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'], ['big.png', Buffer.concat([FILES.png, Buffer.alloc(2_200_000)])], ['logo.png', FILES.png], ['logo.jpg', FILES.jpg]]) await step(t, 'super', 'POST', at(slug), { _method: 'PUT', _partial: '1' }, { referer: at(slug), files: { [name]: file } });
  await step(t, 'super', 'PUT', at(slug), { _partial: '1', [name]: 'x' }, { referer: at(slug) });
});

sameRows({
  settings: "select key, case when value::jsonb::text like '%settings/%' then regexp_replace(value::jsonb::text, '[A-Za-z0-9]{40}', 'N')  else value::jsonb::text end from module_settings", general: 'select distinct reset_file_numbering_per_branch,auto_create_project_from_contract from system_settings',
  options: 'select tenant_id,type,name,sort_order,is_active from crm_options',
});
