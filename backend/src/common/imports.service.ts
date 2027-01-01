import { readFile } from 'node:fs/promises';
import { Injectable } from '@nestjs/common';
import type { PrismaClient } from '@prisma/client';
import { WebService } from '../web/web.service';
import { context, RequestContext, runInContext, web } from './context';
import { ValidationError } from './errors';
import { every, plainForm, required, Rule, text } from './fields';
import { Cell, readSheets } from './sheets';
import { file, kinds, maxKilobytes, named, Upload } from './uploads';

export type { Cell } from './sheets';
/** The rows that hold something, by their number in the file. */
export type Lines = Map<number, Cell[]>;
export const MOST_LINES = 500;
/** A sheet of 500 rows goes through the same steps as 500 forms. */
const TIME = 300_000;

export const wrong = (message: string, field = 'file'): never => { throw new ValidationError({ [field]: [message] }); };
/** A cell as PHP writes it. */
export const words = (cell: Cell | undefined): string => (cell === null || cell === undefined || cell === false ? '' : cell === true ? '1' : String(cell));
export const wordsOrNull = (cell: Cell | undefined) => (cell === null || cell === undefined ? null : words(cell));
/** An amount may come as text with commas in it. */
export const numberIn = (cell: Cell | undefined) => (typeof cell === 'string' ? cell.replaceAll(',', '') : cell ?? null);
/** The key behind an Arabic label. Anything else is left for the form to refuse. */
export const keyIn = (labels: Record<string, string>, cell: Cell | undefined): Cell => (cell === null || cell === undefined ? null : Object.keys(labels).find((key) => labels[key] === cell) ?? cell);
/** A day as Excel counts them, as 31/12/2026, or as the forms send it. */
export function dayIn(cell: Cell | undefined): Cell {
  const iso = (time: number) => new Date(time).toISOString().slice(0, 10);
  if (typeof cell === 'number' || (typeof cell === 'string' && /^[+-]?(\d+(\.\d*)?|\.\d+)$/.test(cell))) {
    const days = Number(cell);
    // Excel believes that 1900 had a 29 February.
    const start = days < 1 ? Date.UTC(1970, 0, 1) : Date.UTC(1899, 11, days < 60 ? 31 : 30);
    return Math.abs(days) > 2_958_465 ? cell : iso(start + Math.floor(days) * 86_400_000);
  }
  const [, day, month, year] = /^(\d{1,2})\/(\d{1,2})\/(\d{4})$/.exec(text(cell)) ?? [];
  return year ? iso(Date.UTC(Number(year), Number(month) - 1, Number(day))) : cell ?? null;
}

/** Excel and CSV files read into the system, every row through the steps of its own form: App\Http\Controllers\Concerns\ImportsSheet. */
@Injectable()
export class Imports {
  constructor(private readonly web: WebService) {}

  /** The pages of the file sent with the form. `form`: how the screen words what is wrong, `more`: its other fields. */
  async read(form = plainForm, more: Record<string, Rule> = {}, endings = ['xlsx', 'xls', 'csv'], results = false): Promise<Map<string, Cell[][]>> {
    // Arabic words in a CSV file make it a plain text by its bytes.
    const { file: sent } = await form({ file: required(every(file, kinds(...endings, ...(endings.includes('csv') ? ['txt'] : [])), named(...endings), maxKilobytes(10_240))), ...more });
    try { return readSheets(await readFile((sent as Upload).path), (sent as Upload).extension.toLowerCase(), results); } catch { return wrong('الملف غير صالح أو تالف'); }
  }

  /** All the rows or none: one that is wrong undoes the rest. `head`: the columns the file must begin with. */
  async run(width: number, handle: (lines: Lines, errors: string[]) => Promise<number>, head: string[] = []) {
    const [first = [], ...rows] = (await this.read()).values().next().value ?? [];
    if (rows.length > MOST_LINES) wrong(`الحد الأقصى للاستيراد ${MOST_LINES} صف في الملف الواحد`);
    if (head.some((title, i) => words(first[i]).trim() !== title)) wrong('أعمدة الملف لا تطابق النموذج. نزّل نموذج الاستيراد واستخدم نفس الأعمدة.');
    const lines: Lines = new Map(rows.map((row, i): [number, Cell[]] => [i + 2, Array.from({ length: Math.max(width, row.length) }, (_, x) => { const cell = row[x] ?? null; return typeof cell === 'string' ? cell.trim() || null : cell; })])
      .filter(([, row]) => row.some((cell) => cell !== null)));
    const count = await this.together(async () => {
      const errors: string[] = [];
      const done = await handle(lines, errors);
      if (!done && !errors.length) errors.push('الملف لا يحتوي على صفوف');
      if (errors.length) wrong([...errors.slice(0, 20), ...(errors.length > 20 ? [`و ${errors.length - 20} أخطاء أخرى`] : [])].join('\n'));
      return done;
    });
    return this.web.back({ success: `تم استيراد ${count} صف` });
  }
  rows = (width: number, row: (cells: Cell[], line: number) => Promise<unknown>, head: string[] = []) => this.run(width, (lines, errors) => this.each(lines, errors, row), head);

  /** What is wrong with a row is said with its number, and the rows after it are still read. */
  async each<T>(lines: Map<number, T>, errors: string[], row: (cells: T, line: number) => Promise<unknown>, said = (line: number) => `الصف ${line}: `): Promise<number> {
    let count = 0;
    for (const [line, cells] of lines) {
      try { await row(cells, line); count++; } catch (error) {
        if (!(error instanceof ValidationError)) throw error;
        errors.push(`${said(line)}${Object.values((error.getResponse() as { errors: Record<string, string[]> }).errors).flat()[0]}`);
      }
    }
    return count;
  }

  /** One transaction around everything `work` does, whatever services it calls. What they announce is sent when all is stored. */
  async together<T>(work: () => Promise<T>): Promise<T> {
    const outer = context();
    const after: NonNullable<RequestContext['after']> = [];
    const result = await outer.db.$transaction((tx) => {
      const db = new Proxy(tx as PrismaClient, { get: (target, key) => (key === '$transaction' ? (inner: (tx: unknown) => unknown) => inner(tx) : Reflect.get(target, key) as unknown) });
      return runInContext({ ...outer, db, after }, work);
    }, { timeout: TIME });
    for (const task of after) await task();
    return result;
  }

  /** A row as if its form had been sent. */
  async asForm<T>(data: Record<string, unknown>, work: () => Promise<T>): Promise<T> {
    const { req } = web();
    const sent = req.body as unknown;
    req.body = data;
    try { return await work(); } finally { req.body = sent; }
  }
}
