// What the HR suites share: opening a screen, sending a form and looking at the screen after it, and comparing the rows both systems wrote.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { test } from 'node:test';
import { LARAVEL_DB, NEST_DB, same, signIn, sql } from './visitors.mjs';

/** A page in short: without its styles, its scripts, the space between its tags and the time it was made. */
export const bare = (page) => page.replace(/<(style|script)\b.*?<\/\1>/gs, '').replace(/<!--.*?-->/gs, '').replace(/<meta [^>]*>/g, '').replace(/<\/?tbody>/g, '').replace(/\s+/g, ' ').replace(/\s*(<[^>]*>)\s*/g, '$1').replace(/\s+>/g, '>').replace(/\s*\/>/g, '>').replace(/ class=""/g, '').replace(/ (onclick="[^"]*"|data-print|data-close)/g, '').replace(/"(data:image\/png;base64,)[^"]*" alt="QR"/g, '"$1" alt="QR"').replace(/\b\d\d:\d\d(:\d\d)?( [صم])?/g, 'TIME');
/** The words of an answer: of a PDF as pdftotext reads them, of a page without how it looks. */
export async function written(visitor, path) {
  const res = await fetch(visitor.base + path, { redirect: 'manual', headers: { Accept: 'text/html', Cookie: Object.entries(visitor.cookies).map((c) => c.join('=')).join('; ') } });
  const bytes = Buffer.from(await res.arrayBuffer());
  const type = (res.headers.get('content-type') ?? '').toLowerCase();
  const words = type.includes('/pdf') ? execFileSync('pdftotext', ['-layout', '-', '-'], { input: bytes, maxBuffer: 1e8 }).toString().replace(/[\u064B-\u0652\u200E\u200F\u202A-\u202E\u2066-\u2069]/g, '') : bytes.toString('utf8');
  return { status: res.status, type, name: res.headers.get('content-disposition')?.replace(/\d{2}-\d{2}-\d{2}/g, ''), words: bare(words).replaceAll(visitor.base, 'BASE').split(/(?=<)|(?<= )/), nest: !res.headers.get('x-powered-by')?.includes('PHP') };
}
/** A page to print or a PDF: what it says, in order, not how it is drawn. */
export async function samePaper(visitors, path) {
  const [expected, actual] = await Promise.all(visitors.map((visitor) => written(visitor, path)));
  assert.ok(actual.nest, `NestJS must answer ${path} itself`);
  assert.deepEqual({ ...actual, nest: 0 }, { ...expected, nest: 0 });
}

export const both = (text) => { for (const db of [LARAVEL_DB, NEST_DB]) sql(db, text); };
/** Both servers read the clock on their own, so a time made just now may be some seconds apart. */
const seconds = (text) => { const m = /^"(\d\d):(\d\d):(\d\d)"$/.exec(text); return m ? m[1] * 3600 + m[2] * 60 + +m[3] : /^\d+$/.test(text) ? +text : null; };
const sameMoment = (path, a, b) => /(check_(in|out)(_at)?|_seconds(_today)?|_since)$/.test(path) && ((seconds(a) !== null && Math.abs(seconds(a) - seconds(b)) <= 5) || (/ [صم]"$/.test(a) && a.slice(0, 10) === b.slice(0, 10)));

/** Laravel forgets the filters in some lists' page links. NestJS keeps them. */
const keptFilters = (path, a, b) => /(_page_url|\.links\.(\d+\.url|first|last|prev|next))$/.test(path) && /[?&](\w+=\d+)"$/.exec(a)?.[1] === /\?(\w+=\d+)"$/.exec(b)?.[1];
const only = process.env.ONLY?.split(',').filter(Boolean);
/** One part of a suite. ONLY=name runs it alone, so that parts can run side by side on their own databases. */
export const part = (name, work) => test(name, { skip: Boolean(only?.length) && !only.includes(name) }, work);

/** `tidy`: gives what puts a screen's unordered lists in order after a step, for that person. `hidden`: columns Laravel sends though no screen reads them. `other`: differences that are meant, each a pattern of the whole line. */
export function visits({ hidden = [], other = [], tidy: always = () => undefined } = {}) {
  const people = {};
  const allow = (found) => found.filter((line) => {
    const [, path, nest, laravel] = /^(\S+): (.*?) <> (.*)$/s.exec(line) ?? [];
    return !(other.some((p) => p.test(line)) || sameMoment(path, nest, laravel) || keptFilters(path, nest, laravel) || (nest === 'undefined' && hidden.some((p) => p.test(path))) || /^\.body\.props\.notifications\.notifications\.\d+\.id$/.test(path));
  });
  // Laravel lists people in the order the table keeps them, which every change of a row moves.
  const enter = async (...names) => { for (const name of names) people[name] = await signIn(name); both('cluster users using users_pkey'); };
  const view = (t, who, path, mode = 'inertia', tidy = undefined) => t.test(`${path} ${mode} as ${who}`, () => same(people[who], 'GET', path, { mode, allow, tidy }));
  const step = (t, who, method, path, body, { referer = '/hr/attendance', look = referer, mode, files } = {}) => t.test(`${method} ${path} ${JSON.stringify(body)?.slice(0, 160) ?? ''}${files ? ` with ${Object.values(files).flat().filter((name) => typeof name === 'string').map((name) => name.slice(0, 20)).join(' ')}` : ''} as ${who}`, async () => {
    const answer = await same(people[who], method, path, { body, files, mode, headers: (v) => ({ Referer: `${v.base}${referer}` }), allow });
    // Laravel sorts by the second a row was made, so rows of one second come in any order.
    if (method === 'POST' && answer.status < 400) await new Promise((done) => setTimeout(done, 1000 - (Date.now() % 1000)));
    await same(people[who], 'GET', look, { allow, tidy: always(who) });
  });
  const paper = (t, who, path) => t.test(`${path} on paper as ${who}`, () => samePaper(people[who], path));
  return { people, enter, view, step, paper, allow };
}

export const sameRows = (rows) => test('both wrote the same rows', () => {
  const found = Object.entries(rows).flatMap(([name, text]) => {
    const [laravel, nest] = [LARAVEL_DB, NEST_DB].map((db) => sql(db, text).split('\n').sort());
    return [...nest.filter((r) => !laravel.includes(r)).map((r) => `${name} NestJS: ${r}`), ...laravel.filter((r) => !nest.includes(r)).map((r) => `${name} Laravel: ${r}`)];
  });
  assert.equal(found.length, 0, `\n${found.slice(0, 24).join('\n')}`);
});
export const NOTIFICATIONS = "select type,notifiable_id,regexp_replace(data::text,'127.0.0.1:[0-9]+','P','g')::jsonb,read_at is null from notifications order by 2,3::text";
