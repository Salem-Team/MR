import { Company } from '../common/context';
import { deniesPermission } from '../tenancy/tenancy';

/** Not implied by admin access: only a role or an override can give them. */
const EXPLICIT = ['clients.copy_portal_credentials', 'hr.employees.copy_credentials'];
export const needsExplicitGrant = (slug: string) => EXPLICIT.includes(slug) || slug.startsWith('landing.trusted.') || slug.startsWith('landing.footer.');

const compact = (role: string) => role.toLowerCase().replace(/[\s_-]+/g, '');

export interface UserFacts {
  id: bigint;
  email: string;
  /** users.role as stored. */
  role: string;
  tenantId: bigint | null;
  branchId: bigint | null;
  /** Slugs in user_role. */
  roles: string[];
  /** Granted by roles and overrides, with revoked ones already removed. */
  permissions: Set<string>;
}

/** Same rules as App\Models\User and AuthServiceProvider's Gate::before. */
export class CurrentUser {
  readonly id: bigint;
  readonly tenantId: bigint | null;
  readonly role: string;
  readonly isSuperAdmin: boolean;
  private readonly roles: Set<string>;
  private opened: string[] = [];

  constructor(readonly facts: UserFacts, private readonly company: Company | null, superadminEmails: string[]) {
    this.id = facts.id;
    this.tenantId = facts.tenantId;
    this.role = facts.role;
    const held = [facts.role, ...facts.roles];
    this.roles = new Set(held.map((role) => role.trim().toLowerCase().replaceAll('-', '_')).filter(Boolean));
    this.isSuperAdmin = superadminEmails.includes(facts.email.trim().toLowerCase()) || held.some((role) => compact(role) === 'superadmin');
  }

  get isAdmin() {
    return this.isSuperAdmin || this.roles.has('admin');
  }

  get hasFullAccess() {
    return this.isAdmin || [...this.roles].some((role) => ['owner', 'superuser', 'root'].includes(compact(role)));
  }

  get isPortalClient() {
    return !this.isAdmin && this.roles.has('client');
  }

  /** A branch manager sees only this branch; null means no limit. */
  get branchScope(): bigint | null {
    return this.roles.has('branch_manager') ? this.facts.branchId : null;
  }

  hasRole = (...slugs: string[]) => slugs.some((slug) => this.roles.has(slug));

  /** Where Laravel sends this user after signing in. */
  get homePath(): string {
    if (this.role === 'client' || this.roles.has('branch_manager')) return '/dashboard';
    if (this.role === 'employee' && !this.isSuperAdmin) return '/hr/attendance';
    return this.role === 'technical_office' ? '/technical-office/overview' : '/dashboard';
  }

  /** Extra permissions for this request only. */
  open(slugs: string[]) { this.opened = slugs; }

  get seesAllSalaries() { return this.can('hr.salaries.view_all'); }
  get editsSalaries() { return this.seesAllSalaries && this.can('hr.salaries.edit'); }
  seesSalaryOf = (employeeId: bigint) => employeeId === this.id || this.seesAllSalaries;

  can(slug: string): boolean {
    if (deniesPermission(this.company, slug)) return false;
    if (this.opened.includes(slug)) return true;
    if (this.isSuperAdmin) return true;
    if (this.hasFullAccess && !needsExplicitGrant(slug)) return true;
    return this.facts.permissions.has(slug);
  }
}
