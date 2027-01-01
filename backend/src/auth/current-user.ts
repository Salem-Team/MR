import { Company } from '../common/context';
import { isBaseStage } from '../modules/clients/stages';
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
  /** Restrictions held by the role in users.role, whatever roles are attached. */
  restrictions: Set<string>;
  /** The client a portal account belongs to. */
  clientId?: bigint | null;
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

  /** The same person, seen from a company. */
  of = (tenantId: bigint) => new CurrentUser({ ...this.facts, tenantId }, this.company, []);

  /** The one client a portal account may see. null: it belongs to none, and sees nothing. */
  get clientId(): bigint | null { return this.facts.clientId ?? null; }

  /** A branch manager sees only this branch; null means no limit. */
  get branchScope(): bigint | null {
    return this.roles.has('branch_manager') ? this.facts.branchId : null;
  }

  get isBranchManager() { return this.roles.has('branch_manager'); }

  /** A restriction is a permission that takes something away. Admins are never restricted. */
  private restricted(slug: string) {
    return (!['superadmin', 'admin'].includes(this.role) && this.facts.restrictions.has(slug)) || (!this.hasFullAccess && this.facts.permissions.has(slug));
  }
  /** Sees no amounts. */
  get isMoneyBlind() { return this.restricted('finance.figures.hidden'); }
  /** Sees only their own clients. */
  get isSalesOnly() { return !this.isPortalClient && this.restricted('clients.own_only'); }
  /** Works from the technical office's own page instead of client files. */
  get hidesProfiles() { return this.restricted('clients.profile.hidden'); }
  get seesOffer() { return !this.isMoneyBlind || this.can('finance.price_quotes.view'); }
  get canOpenClients() { return this.can('clients.view') || this.can('leads.view'); }
  canBoq = (action: 'view' | 'edit' = 'view') => this.can('clients.boq.edit') || (action === 'view' && this.can('clients.boq.view'));
  /** Stages a company added have no permissions of their own. */
  canStage = (key: string, action: string) => !isBaseStage(key) || this.can(`clients.stage.${key}.${action}`);

  /** Sees only projects they manage or are on the team of. */
  get limitedToOwnProjects() { return !this.isAdmin && this.hasRole('employee', 'staff', 'partner', 'branch_manager'); }

  /** Sees only clients they work on: assigned, helping, holding a stage, or on a project of theirs. */
  get limitedToOwnWork(): boolean {
    if (this.isAdmin) return false;
    if (['employee', 'sales', 'site_engineer', 'owner_secretary', 'designer_2d', 'designer_3d', 'technical_office'].includes(this.role)) return true;
    return this.role !== 'branch_manager' && this.roles.has('employee') && !this.hasRole('superadmin', 'admin', 'manager', 'branch_manager', 'staff', 'accountant');
  }

  /** Nobody answers a request of their own, except a super admin. */
  isBarredFrom = (ownerId: bigint | null) => ownerId === this.id && !this.isSuperAdmin;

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
