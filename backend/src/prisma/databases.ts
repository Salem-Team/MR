import { Inject, Injectable, OnApplicationShutdown } from '@nestjs/common';
import { Prisma, PrismaClient } from '@prisma/client';
import { context, currentUser } from '../common/context';
import { ENV, Env } from '../config/env';

/** One client per company database. */
@Injectable()
export class Databases implements OnApplicationShutdown {
  private readonly clients = new Map<string, PrismaClient>();

  constructor(@Inject(ENV) private readonly env: Env) {}

  /** shortcut: clients stay open until shutdown, close idle ones when companies outnumber PostgreSQL connections. */
  open(database?: string): PrismaClient {
    const url = new URL(this.env.databaseUrl);
    if (database) url.pathname = `/${database}`;
    return this.client(url.toString());
  }

  /** Where a company's database is, for tools that are not Prisma. */
  address = (client: PrismaClient) => [...this.clients].find(([, open]) => open === client)![0];

  registry(): PrismaClient {
    return this.client(this.env.platform!.url);
  }

  private client(address: string): PrismaClient {
    const url = new URL(address);
    // Times are kept as wall clocks. In a database with a zone of its own, a time given to raw SQL would move by that zone's hours.
    url.searchParams.set('options', [url.searchParams.get('options'), '-c TimeZone=UTC'].filter(Boolean).join(' '));
    let client = this.clients.get(address);
    if (!client) this.clients.set(address, (client = new PrismaClient({ datasourceUrl: url.toString() })));
    return client;
  }

  async onApplicationShutdown() {
    await Promise.all([...this.clients.values()].map((client) => client.$disconnect()));
  }
}

const columns = new Map(Prisma.dmmf.datamodel.models.map((model) => [model.name, new Set(model.fields.map((field) => field.name))]));

type Args = { where?: Record<string, unknown>; data?: unknown; create?: Record<string, unknown> };

/** Names each row of an `in` list once: a long list with the same few rows in it would pass the number of values PostgreSQL takes in one query. */
export const once = (where: Record<string, unknown>) => Object.fromEntries(Object.entries(where).map(([key, value]) => {
  const list = (value as { in?: unknown } | null | undefined)?.in;
  return [key, Array.isArray(list) ? { ...(value as object), in: [...new Set<unknown>(list)] } : value];
}));

/**
 * Adds the caller's tenant and "not deleted" to every operation, so a query cannot forget them.
 * It cannot see inside `include`, `_count` or raw SQL: filter those with `owned()`.
 */
export function scopeArgs(model: string, operation: string, args: Args, tenantId: bigint | null): Args {
  const has = columns.get(model)!;
  const tenant = has.has('tenant_id') && tenantId !== null ? { tenant_id: tenantId } : {};
  const live = has.has('deleted_at') ? { deleted_at: null } : {};
  const scoped = { ...args, ...(args.where && { where: once(args.where) }) };

  if (operation === 'create') scoped.data = { ...(args.data as object), ...tenant };
  else if (operation.startsWith('createMany')) scoped.data = [args.data].flat().map((row) => ({ ...(row as object), ...tenant }));
  else scoped.where = { AND: [scoped.where ?? {}, live], ...pickUnique(args.where), ...tenant };
  if (operation === 'upsert') scoped.create = { ...args.create, ...tenant };
  return scoped;
}

/** findUnique, update and delete need the unique field at the top level of `where`. */
const pickUnique = (where?: Record<string, unknown>) => (where && 'id' in where ? { id: where.id } : {});

const scopeTo = (db: PrismaClient, tenantId: bigint | null) => db.$extends({
  query: {
    $allModels: {
      $allOperations: ({ model, operation, args, query }) => query(scopeArgs(model, operation, args, tenantId)),
    },
  },
});
type ScopedClient = ReturnType<typeof scopeTo>;

/** Database access for feature modules: always limited to the signed-in user's tenant. */
@Injectable()
export class TenantPrisma {
  /** The same limits on a transaction, which Prisma cannot extend. */
  within(tx: Prisma.TransactionClient): Prisma.TransactionClient {
    const { tenantId } = currentUser();
    return new Proxy(tx, { get: (target, model: string) => {
      const table = (target as unknown as Record<string, Record<string, (args: Args) => unknown>>)[model]!;
      return columns.has(model) ? new Proxy(table, { get: (_, operation: string) => (args: Args = {}) => table[operation]!(scopeArgs(model, operation, args, tenantId)) }) : table;
    } });
  }

  private readonly scoped = new WeakMap<object, Map<bigint | null, ScopedClient>>();

  get db() {
    const { db } = context();
    // Inside an import everything runs in one transaction, which Prisma cannot extend.
    if (typeof db.$extends !== 'function') return this.within(db) as unknown as ScopedClient;
    const { tenantId } = currentUser();
    let byTenant = this.scoped.get(db);
    if (!byTenant) this.scoped.set(db, (byTenant = new Map<bigint | null, ScopedClient>()));
    let client = byTenant.get(tenantId);
    if (!client) byTenant.set(tenantId, (client = scopeTo(db, tenantId)));
    return client;
  }

  /** For relations inside `include` and `_count`, which the scoped client cannot reach. */
  owned() {
    const { tenantId } = currentUser();
    return { deleted_at: null, ...(tenantId === null ? {} : { tenant_id: tenantId }) };
  }
}
