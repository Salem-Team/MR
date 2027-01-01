import { CFB, read, utils, WorkSheet } from 'xlsx';
import { Prisma } from '@prisma/client';
import { systemDateTime } from './dates';

/** One page of an Excel file. Without `columns` it has no coloured first row. `asText`: columns, from 0, that Excel must not take for numbers, such as phones; `written`: every text stays one; `choices`: columns, from 0, filled from a list. */
export interface Sheet { title: string; columns: string[] | null; rows: unknown[][]; asText?: number[]; written?: boolean; choices?: Record<number, string[]>; header?: { color: string; framed?: boolean } }
/** The library's own zip files, which it exports without types. */
const zip = (CFB as { utils: { cfb_new(options: object): unknown; cfb_add(file: unknown, name: string, body: Buffer, options: object): void } }).utils;
export type Cell = string | number | boolean | null;

const xml = (text: string) => text.replace(/[\u0000-\u0008\u000b\u000c\u000e-\u001f\ufffe\uffff]/g, '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]!);
const column = (index: number) => utils.encode_col(index);
/** 012 and 1.5e999 stay text: a phone keeps its zero. As PhpSpreadsheet decides. */
const isNumber = (text: string) => /^[+-]?(\d+\.?\d*|\d*\.?\d+)([Ee][-+]?[0-2]?\d{1,3})?$/.test(text) && !/^[+-]?0\d/.test(text) && Number.isFinite(Number(text)) && (text.includes('.') || Math.abs(Number(text)) <= Number.MAX_SAFE_INTEGER);
/** What is put in a cell. As in Laravel's files, nothing and zero leave it empty. */
function cellOf(value: unknown, text: boolean): Cell {
  if (value === null || value === undefined || value === '' || value === false || value === 0) return null;
  if (value instanceof Date) return systemDateTime(value);
  if (typeof value === 'bigint' || value instanceof Prisma.Decimal) return cellOf(Number(value), text);
  // 0.1 + 0.2 is written as 0.3.
  if (typeof value === 'number') return Number(value.toPrecision(14));
  if (typeof value === 'boolean') return value;
  const words = typeof value === 'string' ? value : JSON.stringify(value);
  return !text && isNumber(words) ? Number(words) : words;
}

/** More rows than any import takes. The rest are not read. */
export const MOST_ROWS = 20_000;
const HEAD = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n';
const MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

/** The header and its cells have a style of their own, so there are as many as there are pages, twice. */
function styles(sheets: Sheet[]) {
  const colors = sheets.map(({ header }) => (/^#?([0-9a-f]{6})$/i.exec(header?.color ?? '')?.[1] ?? '475569').toUpperCase());
  const align = (horizontal: string, vertical: string) => `<alignment horizontal="${horizontal}" vertical="${vertical}" wrapText="1"/>`;
  return `${HEAD}<styleSheet xmlns="${MAIN}"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font></fonts>`
    + `<fills count="${2 + sheets.length}"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>${colors.map((color) => `<fill><patternFill patternType="solid"><fgColor rgb="FF${color}"/></patternFill></fill>`).join('')}</fills>`
    + '<borders count="2"><border/><border><left style="thin"/><right style="thin"/><top style="thin"/><bottom style="thin"/></border></borders><cellStyleXfs count="1"><xf/></cellStyleXfs>'
    + `<cellXfs count="${3 + sheets.length}"><xf/><xf applyAlignment="1">${align('right', 'top')}</xf><xf numFmtId="49" applyNumberFormat="1" applyAlignment="1">${align('right', 'top')}</xf>`
    + `${sheets.map(({ header }, i) => `<xf fontId="1" fillId="${2 + i}" borderId="${header?.framed ? 1 : 0}" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">${align(header?.framed ? 'center' : 'right', 'center')}</xf>`).join('')}</cellXfs></styleSheet>`;
}

/** Excel offers these in the cells of a column. It takes 255 letters of them at most, and no list with more. */
function offered(choices: Record<number, string[]>, rows: number) {
  const lists = Object.entries(choices).map(([x, list]) => [column(Number(x)), list.join(',')] as const).filter(([, list]) => list && list.length <= 255);
  return lists.length ? `<dataValidations count="${lists.length}">${lists.map(([x, list]) => `<dataValidation type="list" allowBlank="1" sqref="${x}2:${x}${Math.max(2, rows)}"><formula1>"${xml(list.replaceAll('"', '""'))}"</formula1></dataValidation>`).join('')}</dataValidations>` : '';
}
function page({ columns, rows, asText = [], written = false, choices = {} }: Sheet, headStyle: number) {
  const lines = [...(columns ? [columns] : []), ...rows].map((row, y) => row.map((value, x) => cellOf(value, written || (y > 0 && asText.includes(x)))));
  const width = Math.max(1, ...lines.map((line) => line.length));
  const sizes = Array.from({ length: width }, (_, x) => Math.min(60, Math.max(8, ...lines.map((line) => String(line[x] ?? '').split('\n').reduce((most, part) => Math.max(most, part.length), 0))) + 2));
  const cell = (value: Cell, x: number, y: number) => {
    const at = `r="${column(x)}${y + 1}" s="${y || !columns ? (asText.includes(x) ? 2 : 1) : headStyle}"`;
    if (value === null) return `<c ${at}/>`;
    if (typeof value === 'number') return `<c ${at}><v>${value}</v></c>`;
    if (typeof value === 'boolean') return `<c ${at} t="b"><v>${Number(value)}</v></c>`;
    return `<c ${at} t="inlineStr"><is><t xml:space="preserve">${xml(value.slice(0, 32_767))}</t></is></c>`;
  };
  return `${HEAD}<worksheet xmlns="${MAIN}"><sheetViews><sheetView rightToLeft="1" workbookViewId="0"/></sheetViews><cols>${sizes.map((size, x) => `<col min="${x + 1}" max="${x + 1}" width="${size}" customWidth="1"${asText.includes(x) ? ' style="2"' : ''}/>`).join('')}</cols>`
    + `<sheetData>${lines.map((line, y) => `<row r="${y + 1}">${line.map((value, x) => cell(value, x, y)).join('')}</row>`).join('')}</sheetData>${offered(choices, lines.length)}</worksheet>`;
}

/** An Excel file that opens from right to left, with a coloured first row. The library reads sheets but does not colour them, so they are written here. */
export function writeSheets(sheets: Sheet[]): Buffer {
  const file = zip.cfb_new({ fileType: 'zip' });
  const put = (name: string, body: string) => zip.cfb_add(file, `/${name}`, Buffer.from(body), { unsafe: true });
  const each = (make: (index: number, sheet: Sheet) => string) => sheets.map((sheet, i) => make(i + 1, sheet)).join('');
  const names = new Set<string>();
  const named = (title: string) => { const base = title.replace(/[:\\/?*[\]]/g, '').slice(0, 31) || 'Export'; let name = base; for (let i = 2; names.has(name); i++) name = `${base.slice(0, 28)} ${i}`; names.add(name); return name; };
  put('[Content_Types].xml', `${HEAD}<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>${each((i) => `<Override PartName="/xl/worksheets/sheet${i}.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>`)}</Types>`);
  put('_rels/.rels', `${HEAD}<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="${REL}/officeDocument" Target="xl/workbook.xml"/></Relationships>`);
  put('xl/workbook.xml', `${HEAD}<workbook xmlns="${MAIN}" xmlns:r="${REL}"><bookViews><workbookView/></bookViews><sheets>${each((i, { title }) => `<sheet name="${xml(named(title))}" sheetId="${i}" r:id="rId${i}"/>`)}</sheets></workbook>`);
  put('xl/_rels/workbook.xml.rels', `${HEAD}<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">${each((i) => `<Relationship Id="rId${i}" Type="${REL}/worksheet" Target="worksheets/sheet${i}.xml"/>`)}<Relationship Id="rId${sheets.length + 1}" Type="${REL}/styles" Target="styles.xml"/></Relationships>`);
  put('xl/styles.xml', styles(sheets));
  sheets.forEach((sheet, i) => put(`xl/worksheets/sheet${i + 1}.xml`, page(sheet, 3 + i)));
  return Buffer.from((CFB as { write(file: unknown, options: object): Uint8Array }).write(file, { type: 'buffer', fileType: 'zip', compression: true }));
}

/** A cell that begins like a formula would run when the file is opened. */
export const harmless = (text: string) => (/^\s*[=+\-@]/.test(text) ? `'${text}` : text);
const csvLine = (row: unknown[]) => {
  const field = (value: unknown) => {
    const text = harmless(value === null || value === undefined ? '' : typeof value === 'boolean' ? String(Number(value)) : value instanceof Date ? systemDateTime(value) : value instanceof Prisma.Decimal ? value.toFixed(2) : `${value as string | number}`).replaceAll('"', '""');
    return /[",\n\r]/.test(text) ? `"${text}"` : text;
  };
  return `${row.map(field).join(',')}\n`;
};
export const writeCsv = (columns: string[], rows: unknown[][]) => `\ufeff${[columns, ...rows].map(csvLine).join('')}`;
/** Several tables in one file, each under its title. */
export const writeCsvParts = (parts: { title: string; columns: string[]; rows: unknown[][] }[]) => `\ufeff${parts.map(({ title, columns, rows }) => `${[[title], columns, ...rows].map(csvLine).join('')}\n`).join('')}`;

/** The pages of an Excel or CSV file as rows from the first cell. An empty cell is null. A formula is its text, or with `results` what Excel last found. Throws when the file cannot be read. */
export function readSheets(bytes: Buffer, extension: string, results = false): Map<string, Cell[][]> {
  const csv = extension === 'csv' || extension === 'txt';
  const book = csv ? read(bytes.toString('utf8').replace(/^\ufeff/, ''), { type: 'string', raw: true, sheetRows: MOST_ROWS }) : read(bytes, { type: 'buffer', raw: true, cellFormula: true, sheetRows: MOST_ROWS });
  return new Map(book.SheetNames.map((name) => [csv ? 'Worksheet' : name, cellsOf(book.Sheets[name]!, csv, results)]));
}
function cellsOf(sheet: WorkSheet, csv: boolean, results: boolean): Cell[][] {
  // Only cells that hold something count: a coloured but empty column may reach the last one Excel has.
  const filled = Object.keys(sheet).filter((at) => at[0] !== '!' && (sheet[at] as { v?: unknown; f?: string }).v !== undefined).map((at) => utils.decode_cell(at));
  if (!filled.length) return [];
  const end = filled.reduce((most, { r, c }) => ({ r: Math.max(most.r, r), c: Math.max(most.c, c) }), { r: 0, c: 0 });
  return Array.from({ length: end.r + 1 }, (_, r) => Array.from({ length: end.c + 1 }, (_, c) => {
    const cell = sheet[utils.encode_cell({ r, c })] as { v?: unknown; f?: string; t: string; w?: string } | undefined;
    if (!cell) return null;
    if (cell.f && !results) return `=${cell.f}`;
    if (cell.t === 'e') return cell.w ?? null;
    const { v } = cell;
    if (typeof v !== 'string') return typeof v === 'number' || typeof v === 'boolean' ? v : null;
    if (!csv) return v;
    return /^(true|false)$/i.test(v) ? /^true$/i.test(v) : isNumber(v) ? Number(v) : v || null;
  }));
}
