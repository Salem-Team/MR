import assert from 'node:assert/strict';
import { test } from 'node:test';
import { readCv } from '../src/modules/hr/cv-parser';

test('a CV gives the fields of the form', () => {
  const found = readCv('الاسم: أحمد محمد علي\nتليفون: ٠١٠ ١٢٣٤ ٥٦٧٨\nالبريد: Ahmed.Ali@Mail.com\nتاريخ الميلاد: ١٥/٣/١٩٩٠\nالحالة الاجتماعية: متزوج\nالنوع: ذكر\nخبرة ٧ سنوات في المقاولات', new Date('2027-01-01T10:00:00Z'));
  assert.deepEqual(JSON.parse(JSON.stringify(found)), { name: 'أحمد محمد علي', phone: '01012345678', email: 'ahmed.ali@mail.com', date_of_birth: '1990-03-15', experience_years: 7, marital_status: 'married', gender: 'male' });
});
