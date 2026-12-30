import { context, currentUser } from '../../common/context';
import { TenantPrisma } from '../../prisma/databases';

/** Company accounts, without those of clients and partners. */
export const ROSTER = { role: { notIn: ['client', 'partner'] } };
export const NAMED = { id: true, name: true } as const;

/** Active staff of the company, for the pickers. */
export const staff = () => context().db.users.findMany({ where: { AND: [ROSTER, { tenant_id: currentUser().tenantId, status: 'active', deleted_at: null }] }, orderBy: { name: 'asc' }, select: NAMED });
/** Rows a picker may point at. */
export const ownUser = () => ({ tenant_id: currentUser().tenantId, deleted_at: null });

/** Names of the enabled options of a kind. */
export const optionNames = async (prisma: TenantPrisma, type: string) => (await prisma.db.crm_options.findMany({ where: { type, is_active: true }, orderBy: [{ sort_order: 'asc' }, { id: 'asc' }], select: { name: true } })).map((o) => o.name);
