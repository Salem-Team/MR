import { Company } from '../common/context';
import { deniesPermission } from '../tenancy/tenancy';

/** Not implied by admin access: only a role or an override can give them. */
const EXPLICIT = ['clients.copy_portal_credentials', 'hr.employees.copy_credentials'];
const needsExplicitGrant = (slug: string) => EXPLICIT.includes(slug) || slug.startsWith('landing.trusted.') || slug.startsWith('landing.footer.');

const compact = (role: string) => role.toLowerCase().replace(/[\s_-]+/g, '');

export interface UserFacts {
  id: bigint;
  email: string;
  tenantId: bigint | null;
  branchId: bigint | null;
  /** users.role plus the slugs in user_role. */
  roles: string[];
  /** Granted by roles and overrides, with revoked ones already removed. */
  permissions: Set<string>;
}

/** Same rules as App\Models\User and AuthServiceProvider's Gate::before. */
export class CurrentUser {
  readonly id: bigint;
  readonly tenantId: bigint | null;
  readonly isSuperAdmin: boolean;
  private readonly roles: Set<string>;

  constructor(private readonly facts: UserFacts, private readonly company: Company | null, superadminEmails: string[]) {
    this.id = facts.id;
    this.tenantId = facts.tenantId;
    this.roles = new Set(facts.roles.map((role) => role.trim().toLowerCase().replaceAll('-', '_')).filter(Boolean));
    this.isSuperAdmin = superadminEmails.includes(facts.email.trim().toLowerCase()) || facts.roles.some((role) => compact(role) === 'superadmin');
  }

  private get isAdmin() {
    return this.isSuperAdmin || this.roles.has('admin');
  }

  private get hasFullAccess() {
    return this.isAdmin || [...this.roles].some((role) => ['owner', 'superuser', 'root'].includes(compact(role)));
  }

  get isPortalClient() {
    return !this.isAdmin && this.roles.has('client');
  }

  /** A branch manager sees only this branch; null means no limit. */
  get branchScope(): bigint | null {
    return this.roles.has('branch_manager') ? this.facts.branchId : null;
  }

  can(slug: string): boolean {
    if (deniesPermission(this.company, slug)) return false;
    if (this.isSuperAdmin) return true;
    if (this.hasFullAccess && !needsExplicitGrant(slug)) return true;
    return this.facts.permissions.has(slug);
  }
}
