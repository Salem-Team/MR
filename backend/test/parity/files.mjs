// The files that the import tests send.
import { utils, write } from 'xlsx';
import { both } from './steps.mjs';

/** An Excel file with these pages, as Excel itself would keep the cells. */
export const book = (pages, bookType = 'xlsx') => { const file = utils.book_new(); for (const [name, rows] of Object.entries(pages)) utils.book_append_sheet(file, utils.aoa_to_sheet(rows), name); return write(file, { type: 'buffer', bookType }); };
export const csv = (rows) => `\ufeff${rows.map((row) => row.map((cell) => (/[",\n]/.test(String(cell ?? '')) ? `"${String(cell).replaceAll('"', '""')}"` : cell ?? '')).join(',')).join('\n')}\n`;
export const times = (n, make) => Array.from({ length: n }, (_, i) => make(i));
/** Sends one file after the other to the same screen. `tables`: those it writes, whose numbers go on from what is stored. `files`: [the rows after the first line, its kind or its bytes, its name]. */
export const sender = (step, tables) => async function send(t, who, path, head, files, { look, referer = look, body = {} } = {}) {
  for (const [name, rows, kind = 'xlsx'] of files) {
    // A row that was undone still takes its number.
    both(tables.map((table) => `select setval('${table}_id_seq', (select coalesce(max(id), 1) from ${table}))`).join(';'));
    const bytes = Buffer.isBuffer(rows) || typeof rows === 'string' ? rows : kind === 'csv' ? csv([head, ...rows]) : book({ Sheet1: [head, ...rows] }, kind);
    await step(t, who, 'POST', path, body, { files: { file: [`${name}.${kind}`, bytes] }, look, referer });
  }
}
/** Files that no sheet screen takes. */
export const BROKEN = [['ليس ملف', 'PK\x03\x04 broken', 'xlsx'], ['صورة', '%PDF-1.4\n', 'xlsx'], ['نص', 'just words\n', 'txt'], ['فارغ', [], 'xlsx'], ['صفوف فاضية', [['', '  ', ''], []], 'xlsx']];
export const bad = (width) => [...BROKEN, ['كتير', times(501, (i) => times(width, () => i)), 'csv'], ['أعمدة غلط', csv([['x', 'y'], [1, 2]]), 'csv']];
