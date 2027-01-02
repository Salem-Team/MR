import 'reflect-metadata';
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { Prisma } from '@prisma/client';
import { RequestContext, runInContext } from '../src/common/context';
import { ValidationError } from '../src/common/errors';
import { WarehousesController } from '../src/modules/inventory/warehouses.controller';
import { Studies } from '../src/modules/technical-office/studies.service';
import { ProjectForms } from '../src/modules/work/project-form.service';

const refusal = (words: RegExp) => (error: unknown) => error instanceof ValidationError && words.test(JSON.stringify(error.getResponse()));

/** Every table counts nothing but `held`. */
const tables = (held: string, seen: Record<string, unknown> = {}) => new Proxy({}, {
  get: (_, table: string) => ({ count: async ({ where }: { where: unknown }) => { seen[table] = where; return table === held ? 1 : 0; }, findFirst: async () => null, update: async () => { seen.deleted = table; } }),
});

test('a project with anything of the inventory or of suppliers stays', async () => {
  for (const [table, name] of [['warehouses', 'مخازن'], ['supply_orders', 'توريد'], ['damage_records', 'توالف'], ['supplier_invoices', 'فواتير موردين'], ['supplier_payments', 'دفعات موردين'], ['client_materials', 'نواقص']] as const) {
    const seen: Record<string, unknown> = {};
    const self = { records: { transaction: (work: (given: unknown) => unknown) => work({ tx: tables(table, seen) }) } };
    await assert.rejects(ProjectForms.prototype.remove.call(self as unknown as ProjectForms, { id: 1n, name: 'م' } as never), refusal(new RegExp(name)));
    assert.equal(seen.deleted, undefined);
    if (table === 'warehouses') assert.deepEqual(seen.warehouses, { project_id: 1n, deleted_at: null });
  }
});

test('a warehouse with past movements stays', async () => {
  const seen: Record<string, unknown> = {};
  const self = { find: async () => ({ id: 1n }), lookups: { now: () => new Date() }, web: { redirect: () => null } };
  const destroy = (held: string) => runInContext({ db: tables(held, seen) } as unknown as RequestContext, () => WarehousesController.prototype.destroy.call(self as unknown as WarehousesController, null as never, '1'));
  await assert.rejects(destroy('stock_movements'), refusal(/حركات/));
  assert.equal(seen.deleted, undefined);
  await destroy('none');
  assert.equal(seen.deleted, 'warehouses');
});

test('a shortage keeps the project of its client, and its order takes it', async () => {
  const saved: Record<string, any> = {};
  const checked: unknown[] = [];
  const self = Object.assign(Object.create(Studies.prototype), {
    stock: { own: () => ({}), syncMaterial: async () => {} }, supply: { measure: async () => ({ available_qty: 0, availability: 'unavailable' }) },
    journeys: {}, records: { now: () => new Date(), lock: async () => {}, log: async () => {}, tell: () => {} },
    lookups: { projectOfClient: async (...given: unknown[]) => { checked.push(given); } }, nextNumber: async () => 'SO-1', accountants: async () => [], isApproved: () => false,
  }) as Studies;
  const tx = {
    client_materials: { create: async ({ data }: any) => (saved.material = data), findMany: async () => [{ id: 1n, name: 'جبس', project_id: 7n, quantity: new Prisma.Decimal(2), available_qty: new Prisma.Decimal(0) }] },
    supply_orders: { create: async ({ data }: any) => (saved.order = { id: 3n, ...data }) }, $executeRaw: async () => 1,
  };
  const client = { id: 5n, tenant_id: null, name: 'ع' };
  await runInContext({ db: {}, web: { req: { body: { name: 'جبس', quantity: '2', unit: 'م2', project_id: '7' } } }, user: { id: 1n } } as unknown as RequestContext, async () => {
    await self.add({ tx } as never, { client } as never);
    await self.order({ tx } as never, client as never, null);
  });
  assert.deepEqual(checked, [[5n, 7n]]);
  assert.equal(saved.material.project_id, 7n);
  assert.equal(saved.order.project_id, 7n);
});
