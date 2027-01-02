import 'reflect-metadata';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { test } from 'node:test';
import { changeAsked } from '../src/web/changes';
import { Prisma } from '@prisma/client';
import { shown } from '../src/common/log';
import { round, sum } from '../src/common/numbers';
import { once } from '../src/prisma/databases';
import { openapi } from './openapi';
import { routes } from './routes';

/** dist/test, where this runs, back to the sources. */
const source = join(__dirname, '../..');

test('every address names a permission, or is on the list of those that need none', () => {
  const known = JSON.parse(readFileSync(join(source, 'test/open-routes.json'), 'utf8')) as Record<string, string[]>;
  const found: Record<string, string[]> = {};
  for (const route of routes()) {
    // Without an access of its own or a permission, a call only has to be signed in.
    const kind = route.open ? 'nobody signed in' : !route.permission ? route.access ?? 'not said' : route.permission.some((any) => any.length) ? null : 'anyone signed in';
    if (kind && !found[kind]?.includes(route.handler)) (found[kind] ??= []).push(route.handler);
  }
  for (const list of Object.values(found)) list.sort();
  assert.deepEqual(found, known, 'an address changed who may open it: if that is meant, change test/open-routes.json');
});

test('the description of the API is that of its routes', () => {
  assert.equal(readFileSync(join(source, 'openapi.json'), 'utf8'), openapi(), 'run: npm run openapi');
});

test('money comes out as exact decimals would give it', () => {
  const { Decimal } = Prisma;
  // The same numbers every run.
  let seed = 20270101;
  const next = (most: number) => { seed = (seed * 48271) % 2147483647; return seed % most; };
  let apart = 0;
  for (let i = 0; i < 50_000; i++) {
    const [amount, rate, percent] = [next(100_000_000) / 100, next(99_999_999) / 1_000_000, next(10_000) / 100];
    const exact = new Decimal(amount.toFixed(2));
    assert.equal(round((amount * percent) / 100).toFixed(2), exact.mul(percent.toFixed(2)).div(100).toFixed(2, Decimal.ROUND_HALF_UP), `${percent}% of ${amount}`);
    // PHP's round() reads 15 digits, and so does this one: a product just under half a cent goes up. About 2 in a million below a million, always one cent.
    const off = new Decimal(round(amount * rate).toFixed(2)).minus(exact.mul(rate.toFixed(6)).toFixed(2, Decimal.ROUND_HALF_UP)).abs();
    assert.ok(off.lte('0.01'), `${amount} at ${rate}`);
    if (!off.isZero()) apart++;
  }
  assert.ok(apart <= 2, `${apart} products differ`);
  const cents = Array.from({ length: 100_000 }, () => next(100_000_000));
  assert.equal(round(sum(cents.map((n) => (n / 100).toFixed(2)))).toFixed(2), new Decimal(cents.reduce((a, b) => a + b)).div(100).toFixed(2));
});

test('a list asks for each row once', () => {
  assert.deepEqual(once({ id: { in: [3n, 1n, 3n] }, status: 'open' }), { id: { in: [3n, 1n] }, status: 'open' });
});

test('the log never holds what lets someone in', () => {
  assert.equal(shown('/reset-password/abc'), '/reset-password/***');
  assert.equal(shown('/exports/download/abc'), '/exports/download/***');
  assert.equal(shown('/finance/invoices/5'), '/finance/invoices/5');
});

test('the system log names every change asked for, but those with rows of their own', () => {
  const route = (method: string, path: string, pattern = path) => changeAsked(method, path, pattern)?.route;
  assert.equal(route('PUT', '/hr/employees/5', '/hr/employees/:id'), 'hr.employees.update');
  assert.equal(route('POST', '/finance/invoices'), 'finance.invoices.store');
  assert.equal(changeAsked('DELETE', '/hr/work-sites/daily/5', '/hr/work-sites/daily/:id')?.description, 'طلب ويب: DELETE /hr/work-sites/daily/5');
  for (const [method, path] of [['GET', '/hr/employees'], ['POST', '/login'], ['POST', '/logout'], ['POST', '/roles'], ['POST', '/finance/journal-entries'], ['POST', '/broadcasting/auth']] as const) assert.equal(changeAsked(method, path, path), null, path);
  assert.equal(changeAsked('PUT', '/user-access/5', '/user-access/:id'), null);
  assert.equal(changeAsked('DELETE', '/finance/chart-of-accounts/5', '/finance/chart-of-accounts/:id'), null);
});
