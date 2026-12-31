import assert from 'node:assert/strict';
import { test } from 'node:test';
import { read } from 'xlsx';
import { readSheets, writeCsv, writeSheets } from '../src/common/sheets';

test('an Excel file comes back as it was written', () => {
  const bytes = writeSheets([{ title: 'تقرير [١]: الأول', columns: ['الاسم', 'التليفون', 'المبلغ'], rows: [['أ & <ب>', '01001234567', '1250.50'], [null, '', 0], ['سطر\nتاني', '=1+1', 5]] }, { title: 'تقرير [١]: الأول', columns: ['x'], rows: [['12']], asText: [0] }]);
  const sheets = readSheets(bytes, 'xlsx');
  assert.deepEqual([...sheets.keys()], ['تقرير ١ الأول', 'تقرير ١ الأول 2']);
  assert.deepEqual([...sheets.values()], [[['الاسم', 'التليفون', 'المبلغ'], ['أ & <ب>', '01001234567', 1250.5], [null, null, null], ['سطر\nتاني', '=1+1', 5]], [['x'], ['12']]]);
  // Written as text: it must not run when the file is opened.
  assert.equal((read(bytes).Sheets['تقرير ١ الأول']!.B4 as { f?: string }).f, undefined);
});
test('CSV keeps phones, and what looks like a formula does not run', () => {
  const text = writeCsv(['a', 'b'], [['=cmd()', 'one, "two"'], [-5, true], ['010', null]]);
  assert.equal(text, '\ufeffa,b\n\'=cmd(),"one, ""two"""\n\'-5,1\n010,\n');
  assert.deepEqual(readSheets(Buffer.from('\ufeffa;b\n010;12\n;true\n'), 'csv').values().next().value, [['a', 'b'], ['010', 12], [null, true]]);
});
test('a file that is not a sheet', () => { assert.throws(() => readSheets(Buffer.from('PK\x03\x04broken'), 'xlsx')); });
