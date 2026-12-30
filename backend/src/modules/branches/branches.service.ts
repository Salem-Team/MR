import { Inject, Injectable } from '@nestjs/common';
import type { Request } from 'express';
import { currentUser } from '../../common/context';
import { wallClockNow } from '../../common/dates';
import { ApiError } from '../../common/errors';
import { pageOf, paginate } from '../../common/paginate';
import { ENV, Env } from '../../config/env';
import { TenantPrisma } from '../../prisma/databases';
import { CreateBranchDto, ListBranchesDto, UpdateBranchDto } from './dto/branch.dto';

const OWN_BRANCH_ONLY = 'مدير الفرع يمكنه إدارة فرعه فقط.';
const isTrue = (value: unknown) => [true, 1, '1'].includes(value as never);

@Injectable()
export class BranchesService {
  constructor(private readonly prisma: TenantPrisma, @Inject(ENV) private readonly env: Env) {}

  async list(req: Request, filters: ListBranchesDto) {
    const scope = currentUser().branchScope;
    const perPage = Number(filters.per_page ?? 15);
    const like = { contains: filters.search ?? '', mode: 'insensitive' as const };
    const where = {
      ...(scope === null ? {} : { id: scope }),
      ...(filters.search ? { OR: [{ name: like }, { code: like }, { address: like }] } : {}),
      ...(filters.is_active == null ? {} : { is_active: isTrue(filters.is_active) }),
    };
    const owned = this.prisma.owned();
    const [total, rows] = await Promise.all([
      this.prisma.db.branches.count({ where }),
      this.prisma.db.branches.findMany({
        where,
        orderBy: [{ created_at: 'desc' }, { id: 'desc' }],
        skip: (pageOf(req) - 1) * perPage,
        take: perPage,
        include: { _count: { select: { users_users_branch_idTobranches: { where: { deleted_at: null } }, clients: { where: owned } } } },
      }),
    ]);
    const managers = await this.managers(rows.map((row) => row.manager_id));
    const data = rows.map(({ _count, ...row }) => ({
      ...row,
      users_count: _count.users_users_branch_idTobranches,
      clients_count: _count.clients,
      manager: managers.get(row.manager_id) ?? null,
    }));
    return paginate(req, data, total, perPage);
  }

  async create(dto: CreateBranchDto) {
    if (currentUser().branchScope !== null) throw new ApiError(403, OWN_BRANCH_ONLY);
    const now = wallClockNow(this.env.timezone);
    const values = this.values(dto);
    const row = await this.prisma.db.branches.create({ data: { ...values, created_at: now, updated_at: now } });
    // Laravel returns only what was sent, plus what it filled in.
    const sent = Object.fromEntries(Object.keys(values).map((key) => [key, row[key as keyof typeof row]]));
    return { ...sent, tenant_id: row.tenant_id, updated_at: row.updated_at, created_at: row.created_at, id: row.id, manager: await this.manager(row.manager_id) };
  }

  async update(id: bigint, dto: UpdateBranchDto) {
    const values = this.values(dto);
    const branch = await this.find(id);
    const changed = Object.entries(values).some(([key, value]) => branch[key as keyof typeof branch] !== value);
    const row = changed ? await this.prisma.db.branches.update({ where: { id }, data: { ...values, updated_at: wallClockNow(this.env.timezone) } }) : branch;
    return { ...row, manager: await this.manager(row.manager_id) };
  }

  async remove(id: bigint) {
    await this.find(id);
    if (currentUser().branchScope !== null) throw new ApiError(403, OWN_BRANCH_ONLY);
    if (Object.values(await this.linked(id)).some((count) => count > 0)) throw new ApiError(422, 'لا يمكن حذف الفرع لأنه مرتبط ببيانات أخرى.');
    const now = wallClockNow(this.env.timezone);
    await this.prisma.db.branches.update({ where: { id }, data: { deleted_at: now, updated_at: now } });
  }

  async linked(id: bigint) {
    const { db } = this.prisma;
    const where = { branch_id: id };
    const [users, custodies, clients] = await Promise.all([db.users.count({ where }), db.custodies.count({ where }), db.clients.count({ where })]);
    return { users_count: users, custodies_count: custodies, clients_count: clients };
  }

  /** 404 outside the tenant; 403 for another branch of the same tenant. */
  async find(id: bigint) {
    const branch = await this.prisma.db.branches.findFirst({ where: { id } });
    if (!branch) throw new ApiError(404, '');
    const scope = currentUser().branchScope;
    if (scope !== null && scope !== id) throw new ApiError(403, 'Unauthorized');
    return branch;
  }

  private values(dto: CreateBranchDto | UpdateBranchDto) {
    const { manager_id: manager, is_active: active, ...text } = dto;
    return {
      ...(Object.fromEntries(Object.entries(text).filter(([, value]) => value !== undefined)) as typeof text & { name: string }),
      ...(manager === undefined ? {} : { manager_id: manager === null ? null : BigInt(manager) }),
      ...(active === undefined ? {} : { is_active: isTrue(active) }),
    };
  }

  private async managers(ids: (bigint | null)[]) {
    const wanted = ids.filter((id) => id !== null);
    const users = wanted.length ? await this.prisma.db.users.findMany({ where: { id: { in: wanted } }, select: { id: true, name: true, email: true } }) : [];
    return new Map<bigint | null, (typeof users)[number]>(users.map((user) => [user.id, user]));
  }

  async manager(id: bigint | null) {
    return (await this.managers([id])).get(id) ?? null;
  }
}
