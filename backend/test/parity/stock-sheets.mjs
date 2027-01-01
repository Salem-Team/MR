// The Excel files of the stock, the assets and the technical office, out and in. The part "office" needs seed-office.sql, the others seed-assets.sql.
import { test } from 'node:test';
import { bad, sender } from './files.mjs';
import { both, NOTIFICATIONS, part, sameRows, visits } from './steps.mjs';

// Laravel lists categories that are as many in any order.
const tidy = (body) => { body?.props?.categories?.sort?.((a, b) => (a.name < b.name ? -1 : 1)); };
const { enter, view, step } = visits({ tidy: () => tidy, hidden: [/^\.body\.props\.(auth|items|inventoryItems)\./], other: [/^\.cache: /] });
const OFFICE = process.env.ONLY === 'office';
const STAFF = ['super', 'stockboss', 'stockblind', 'stockbranch', 'stockview', 'buyer', 'tech', 'worker'];
const send = sender(step, ['inventory_items', 'warehouses', 'suppliers', 'stock_movements', 'client_material_returns', 'client_materials', 'supply_orders', 'journal_entries', 'journal_entry_lines', 'assets', 'asset_custody_logs']);
const files = async (t, people, path) => { for (const who of people) for (const kind of ['export', 'template']) await view(t, who, `${path}/${kind}`, 'html'); };
test('sign in', async () => { await enter('super', 'worker', 'stockbranch', 'tech', ...(OFFICE ? ['surveyor', 'mathead', 'mathelp', 'matview', 'matafter'] : ['stockboss', 'stockblind', 'stockview', 'buyer', 'keeper', 'asthold', 'astblind', 'astlook'])); });

part('items', async (t) => {
  const path = '/inventory/items'; const look = '/roles';
  const HEAD = ['الكود', 'الصنف', 'الفئة', 'الوحدة', 'المخزن', 'الكمية', 'الماركة', 'الموديل', 'الوصف', 'نسبة الإهلاك', 'سعر الشراء'];
  const row = (over = {}) => { const { code = '', name = 'جبس', kind = 'خامات', unit = 'م2', place = 'W-1', n = 10, brand = '', model = '', words = '', wear = '', price = '' } = over; return [code, name, kind, unit, place, n, brand, model, words, wear, price]; };
  // Laravel shows the items that have no warehouse to every company.
  both('delete from assets where inventory_item_id = 605; delete from inventory_items where id = 605');
  both("update inventory_items set asset_tag='T-1', description='=cmd', purchase_price=12.5, depreciation_rate=7.25 where id=203; update inventory_items set purchase_price=0, depreciation_rate=0 where id=(select min(id) from inventory_items where id<>203)");
  await files(t, STAFF, path);
  await send(t, 'super', `${path}/import`, HEAD, [
    ...bad(11), ['سليم', [row({ price: 50, wear: 5 }), row({ name: 'سلك', code: 'S-9', place: 'مخزن فاضي', brand: 'ماركة', model: 12, words: "'=1+1" }), row({ name: 'بلا مخزن جديد', place: '', n: '' }), row({ code: 'IT-00203', name: '', kind: '', unit: '', place: '', n: 99, brand: 'جديدة' }), row({ code: 'T-1', name: 'رمل ناعم', kind: '', unit: '', place: '', n: '', price: 9.99 }), row({ name: 'بلا مخزن', place: 'W-2', n: '', kind: '' })]],
    ['نصي', [row({ name: 'طوب', n: '15', price: '3.5' })], 'csv'], ['موجود', [row({ name: 'حديد', kind: 'حديد', unit: 'طن', price: 100 })]],
    ['أخطاء', [row({ name: '' }), row({ kind: '' }), row({ name: 'أسمنت', place: '' }), row({ name: 'x', place: 'مخزن' }), row({ name: 'x', place: 'W-3' }), row({ name: 'x', place: 'W-4' }), row({ name: 'x', n: -1 }), row({ name: 'x', n: 1.5 }), row({ name: 'x', n: 'كلام' }), row({ name: 'x', price: -1 }), row({ name: 'x', wear: 101 }), row({ name: 'x'.repeat(300) }), row({ name: 'x', unit: 'y'.repeat(60) }), row({ code: 'IT-999', name: '' })]],
    ['نص سليم', [row({ name: 'كويس' }), row({ name: 'x', n: 'كلام' })]],
  ], { look });
  for (const who of STAFF.slice(1)) await send(t, who, `${path}/import`, who === 'stockblind' ? HEAD.slice(0, 10) : HEAD, [['جديد', [row({ name: `صنف ${who}` }).slice(0, who === 'stockblind' ? 10 : 11)]], ['تعديل', [row({ name: 'مسمار', kind: 'مسامير', price: who === 'stockblind' ? 5 : '' })]]], { look });
});
part('warehouses', async (t) => {
  const path = '/inventory/warehouses'; const HEAD = ['الكود', 'اسم المخزن', 'النوع', 'الموقع', 'السعة', 'العميل', 'الوصف', 'نشط'];
  await files(t, STAFF, path);
  await send(t, 'super', `${path}/import`, HEAD, [
    ...bad(8), ['سليم', [['WH-9', 'مخزن الشمال', 'موقع مشروع', 'الشيخ زايد', 500, 'عميل حصر', 'وصف', 'لا'], ['', 'مخزن الجنوب', '', '', '', 208, '', ''], ['W-1', '', 'sub', 'مكان جديد', '', '', '', ''], ['', 'مخزن فاضي', '', '', '', 'عميل بيانات', '', 'لا'], ['W-3', 'مخزن رجع', '', '', '', '', '', 'نعم']]],
    ['أخطاء', [['', '', 'رئيسي', '', '', '', '', ''], ['W-4', 'محذوف', '', '', '', '', '', ''], ['x', 'x', 'نوع', '', '', '', '', ''], ['x', 'x', '', '', -5, '', '', ''], ['x', 'x', '', '', 'كلام', '', '', ''], ['x', 'x', '', '', '', 'مين', '', ''], ['x', 'x', '', '', '', '', '', 'يمكن'], ['y'.repeat(60), 'x', '', '', '', '', '', ''], ['W-5', 'شركة تانية', '', '', '', '', '', ''], ['W-1', 'x'.repeat(300), '', '', '', '', '', '']]],
  ], { look: path });
  for (const who of STAFF.slice(1)) await send(t, who, `${path}/import`, HEAD, [['جديد', [['', `مخزن ${who}`, '', '', '', '', '', '']]], ['تعديل', [['W-2', '', '', `موقع ${who}`, '', '', '', '']]]], { look: '/roles' });
});
part('suppliers', async (t) => {
  const path = '/inventory/supply/suppliers'; const look = '/roles'; const HEAD = ['اسم المورد', 'الهاتف', 'البريد', 'مسؤول التواصل', 'الفئة', 'العنوان', 'ملاحظات', 'الحالة'];
  await files(t, STAFF, path);
  for (const picked of ['201,203', '206', 'x', '201x,', '%20']) await view(t, 'super', `${path}/export?ids=${picked}`, 'html');
  both("insert into suppliers(id,name,status,tenant_id) values (901,'مورد مكرر','active',1),(902,'مورد مكرر','active',1)");
  await send(t, 'super', `${path}/import`, HEAD, [
    ...bad(8), ['سليم', [['مورد رخام', '01000000001', 'a@b.co', 'أحمد', 'رخام', 'القاهرة', 'ملاحظة', 'غير نشط'], ['مورد خشب', '', '', '', '', '', '', ''], ['مورد أسمنت', 1012345678, '', '', '', '', '', ''], ['مورد محذوف', '', '', '', '', '', '', 'active']]],
    ['أخطاء', [['', '010', '', '', '', '', '', ''], ['x', '', 'بريد', '', '', '', '', ''], ['x', '1'.repeat(60), '', '', '', '', '', ''], ['x', '', '', '', '', '', '', 'حالة'], ['مورد مكرر', '', '', '', '', '', '', ''], ['x'.repeat(256), '', '', '', '', '', '', '']]],
  ], { look });
  for (const who of STAFF.slice(1)) await send(t, who, `${path}/import`, HEAD, [['جديد', [[`مورد ${who}`, '', '', '', '', '', '', '']]], ['تعديل', [['مورد حديد', '', '', who, '', '', '', '']]]], { look: '/roles' });
});
part('movements', async (t) => {
  const path = '/inventory/warehouses/movements'; const HEAD = ['الصنف (كود أو اسم)', 'المخزن', 'النوع', 'الكمية', 'العميل', 'ملاحظات', 'مركز التكلفة'];
  await files(t, STAFF, path);
  for (const query of ['ids=1,2,201', 'type=out', 'warehouse_id=201', 'from_date=2026-12-01&to_date=2026-12-31', 'client_id=208&item_id=201']) await view(t, 'super', `${path}/export?${query}`, 'html');
  await send(t, 'super', `${path}/import`, HEAD, [
    ...bad(7), ['سليم', [['أسمنت', 'W-1', 'إدخال', 5, '', 'وارد', ''], ['IT-00203', '', 'إخراج', 2, 'عميل حصر', '', 'مركز مكتوب'], ['أسمنت', 'مخزن مشروع', 'out', 3, 208, '', ''], ['سيراميك', '', 'تسوية', 55, '', 'جرد', ''], ['رمل', 'مخزن فاضي', 'إدخال', 4, '', '', '']]],
    ['أخطاء', [['', 'W-1', 'إدخال', 5, '', '', ''], ['مفيش', '', 'إدخال', 5, '', '', ''], ['أسمنت', 'W-3', 'إدخال', 5, '', '', ''], ['رمل', '', '', 5, '', '', ''], ['رمل', '', 'تحويل', 5, '', '', ''], ['رمل', '', 'إدخال', 0, '', '', ''], ['رمل', '', 'إدخال', 1.5, '', '', ''], ['رمل', '', 'إخراج', 1, '', '', ''], ['رمل', '', 'إخراج', 5000, 'عميل حصر', '', ''], ['رمل', '', 'إخراج', 1, 'مين', '', ''], ['حديد', 'W-2', 'إخراج', 1, 'عميل حصر', '', ''], ['محذوف', '', 'إدخال', 1, '', '', ''], ['رمل', '', 'إدخال', 1, '', '', 'x'.repeat(160)]]],
    ['نص سليم', [['رمل', '', 'إدخال', 5, '', '', ''], ['رمل', '', 'إخراج', 5000, 208, '', '']]],
  ], { look: '/roles' });
  for (const who of STAFF.slice(1)) await send(t, who, `${path}/import`, HEAD, [['عادي', [['مسمار', '', 'إدخال', 1, '', who, '']]]], { look: '/roles' });
});
part('returns', async (t) => {
  const path = '/inventory/returns'; const HEAD = ['العميل', 'الخامة', 'الوحدة', 'النوع', 'الكمية', 'المخزن', 'ملاحظة'];
  await files(t, STAFF, path);
  await send(t, 'super', `${path}/import`, HEAD, [
    ...bad(7), ['سليم', [['عميل متعاقد', 'أسمنت', 'شيكارة', 'رجعت للمخزن', 2, 'W-1', 'فاضل'], [208, 'حديد', 'طن', 'شراء من الخارج', 1, '', '']]],
    ['أخطاء', [['', 'أسمنت', 'شيكارة', 'returned', 1, 'W-1', ''], ['مين', 'أسمنت', 'شيكارة', 'returned', 1, 'W-1', ''], ['عميل متعاقد', '', '', 'returned', 1, 'W-1', ''], ['عميل متعاقد', 'أسمنت', 'شيكارة', 'نوع', 1, 'W-1', ''], ['عميل متعاقد', 'أسمنت', 'شيكارة', 'returned', 1, '', ''], ['عميل متعاقد', 'أسمنت', 'شيكارة', 'returned', 1, 'W-3', ''], ['عميل متعاقد', 'أسمنت', 'شيكارة', 'returned', 1, 'مكان', ''], ['عميل متعاقد', 'أسمنت', 'شيكارة', 'returned', 9999, 'W-1', ''], ['عميل متعاقد', 'أسمنت', 'شيكارة', 'returned', 'كلام', 'W-1', '']]],
  ], { look: path });
  for (const who of STAFF.slice(1)) await send(t, who, `${path}/import`, HEAD, [['عادي', [['عميل متعاقد', 'أسمنت', 'شيكارة', 'رجعت للمخزن', 1, 'W-1', who]]]], { look: '/roles' });
});
part('assets', async (t) => {
  const path = '/assets'; const people = ['super', 'keeper', 'asthold', 'astblind', 'astlook', 'worker', 'stockbranch']; const HEAD = ['كود الأصل', 'الصنف', 'المخزن', 'الرقم التسلسلي', 'حالة الأصل', 'الوضع', 'المستلم (البريد أو الاسم)', 'الموقع', 'ملاحظات'];
  // Laravel gives every company's assets away, and leaves those of one second in any order.
  both("delete from asset_custody_logs where asset_id=608; delete from assets where id=608; update assets set created_at = timestamp '2026-12-01' + id * interval '1 minute'");
  await files(t, people, path);
  const row = (over = {}) => { const { tag = '', item = 'مولد', place = '', serial = '', shape = 'جديد', state = '', holder = '', at = '', notes = '' } = over; return [tag, item, place, serial, shape, state, holder, at, notes]; };
  await send(t, 'super', `${path}/import`, HEAD, [
    ...bad(9), ['سليم', [row(), row({ tag: 'NEW-1', serial: 77, holder: 'keeper@parity.test', at: 'الموقع', notes: 'x' }), row({ item: 'IT-00601', shape: 'good', state: 'صيانة' }), row({ tag: 'AST-2', item: '', shape: 'تالف', state: 'متعطل', notes: 'اتكسر' }), row({ tag: 'x', serial: 'SN1', item: '', shape: '', at: 'مكان' }), row({ tag: 'AST-3', item: '', shape: '', holder: 'worker' }), row({ item: 'لابتوب', place: 'المخزن الرئيسي' })]],
    ['أخطاء', [row({ item: '' }), row({ item: 'مفيش' }), row({ item: 'أسمنت' }), row({ item: 'كرسي' }), row({ shape: '' }), row({ shape: 'x' }), row({ state: 'x' }), row({ holder: 'محدش' }), row({ holder: 'other@parity.test' }), row({ holder: 'gone@parity.test' }), row({ place: 'x' }), row({ tag: 'AST-000060' }), row({ serial: 'y'.repeat(300) })]],
  ], { look: '/roles' });
  for (const who of people.slice(1)) await send(t, who, `${path}/import`, HEAD, [['جديد', [row({ notes: who })]], ['تعديل', [row({ tag: 'AST-1', item: '', shape: '', notes: who })]]], { look: '/roles' });
});
part('office', async (t) => {
  const HOME = '/technical-office'; const people = ['super', 'surveyor', 'mathead', 'mathelp', 'matview', 'matafter', 'tech', 'worker', 'stockbranch'];
  for (const at of ['', '/shortages', '/supply-orders', '/701', '/703']) await files(t, people, `${HOME}${at}`);
  for (const id of [706, 9999]) for (const kind of ['export', 'template']) await view(t, 'super', `${HOME}/${id}/${kind}`);
  const HEAD = ['العميل', 'الخامة', 'الوحدة', 'الكمية المطلوبة'];
  const errors = [['', 'جبس', 'م2', 5], ['مين', 'جبس', 'م2', 5], [702, '', 'م2', 5], [702, 'جبس', '', 5], [702, 'جبس', 'م2', 0], [702, 'جبس', 'م2', 'كلام'], [702, 12, 'م2', 5], [702, 'x'.repeat(300), 'م2', 5]];
  await send(t, 'super', `${HOME}/import`, HEAD, [...bad(4), ['سليم', [['عميل جديد بلا خامات', 'جبس', 'م2', 100], [702, 'أسمنت', 'شيكارة', 5.5]]], ['بقى ليه', [[702, 'رمل', 'م3', 1]]], ['أخطاء', errors.map((row) => [row[0] === 702 ? 707 : row[0], ...row.slice(1)])]], { look: '/roles' });
  await send(t, 'super', `${HOME}/shortages/import`, HEAD, [['سليم', [[701, 'جبس', 'م2', 300], ['عميل دراسة', 'سلك', 'متر', 9], ['عميل دراسة', 'جديد', 'متر', 2], ['عميل حصر', 'أسمنت', 'شيكارة', 4]]], ['أخطاء', [...errors.map((row) => [row[0] === 702 ? 701 : row[0], ...row.slice(1)]), [701, 'رخام', 'م2', 5], [703, 'جبس', 'م2', 5]]]], { look: '/roles' });
  const [REVIEW, ORDER] = [['#', 'الخامة', 'الوحدة', 'الكمية المطلوبة'], ['العميل', 'الخامة', 'الوحدة']];
  for (const id of [701, 703, 704, 706, 9999]) await send(t, 'super', `${HOME}/${id}/import`, REVIEW, [['سليم', [[1, 'جبس', 'م2', 2], [2, 'رخام', 'م2', 14], ['', 'باب', 'قطعة', 6], [4, 'مادة', 'كجم', 1]]], ['أخطاء', [[1, 'جبس', 'م2', -1], [2, '', '', '']]]], { look: '/roles' });
  await send(t, 'super', `${HOME}/supply-orders/import`, ORDER, [['سليم', [['عميل دراسة', 703, ''], ['عميل دراسة', 'سلك', 'متر'], ['عميل حصر', 'أسمنت', ''], [705, 'رخام', 'م2']]], ['تاني', [['عميل دراسة', 'جديد', ''], ['عميل دراسة', 'جديد', 'متر']]], ['أخطاء', [['مين', 'x', ''], ['عميل دراسة', 'مفيش', ''], ['عميل دراسة', 'جبس', 'م2'], ['عميل حصر', 'أسمنت', ''], ['عميل دراسة', '', '']]]], { look: '/roles' });
  for (const who of people.slice(1)) for (const [at, head, row] of [['', HEAD, [707, 'جبس', 'م2', 1]], ['/shortages', HEAD, ['عميل دراسة', `خامة ${who}`, 'م2', 3]], ['/701', REVIEW, [1, `حصر ${who}`, 'م2', 3]], ['/703', REVIEW, [1, `بعد ${who}`, 'م2', 3]], ['/supply-orders', ORDER, ['عميل دراسة', 'خامة surveyor', '']]]) await send(t, who, `${HOME}${at}/import`, head, [['عادي', [row]]], { look: '/roles' });
});
sameRows({
  items: 'select id,asset_tag,name,category,description,brand,model,quantity,reserved_quantity,purchase_price,depreciation_rate,unit,is_asset,asset_group,warehouse_id from inventory_items order by id',
  warehouses: 'select id,code,name,type,location,capacity,client_id,project_id,description,is_active,tenant_id from warehouses order by id', suppliers: 'select id,name,phone,email,contact_person,category,address,notes,status,kind,tenant_id from suppliers order by id',
  movements: 'select id,number,item_id,warehouse_id,from_warehouse_id,to_warehouse_id,type,quantity,previous_quantity,new_quantity,user_id,client_id,project_id,cost_center,cost_center_id,notes,reference_type,reference_id,reserved_consumed,tenant_id from stock_movements order by id',
  returns: 'select id,client_id,name,unit,type,quantity,warehouse_id,note,user_id,request_qty,available_cut,project_id from client_material_returns order by id', materials: 'select id,client_id,name,spec,unit,quantity,available_qty,availability,supply_order_id,ordered_qty,delivered_qty,reserved_qty,warehouse_id,note from client_materials order by id',
  orders: 'select id,number,client_id,status,requested_by,supplier_id from supply_orders order by id', assets: 'select id,asset_tag,serial_number,inventory_item_id,condition,status,assigned_to,assigned_at is null,location,place,notes from assets order by id', custody: 'select id,asset_id,action,user_id,performed_by,notes from asset_custody_logs order by id',
  entries: 'select id,entry_number,description,status,total_debit,total_credit from journal_entries order by id', lines: 'select journal_entry_id,account_id,debit_amount,credit_amount,cost_center_id from journal_entry_lines order by journal_entry_id,line_order,id',
  activities: "select client_id,user_id,action,description from client_activities order by id", audit: "select model_type,model_id,action from audit_logs where model_type<>'web_request' order by id", notifications: NOTIFICATIONS,
});
