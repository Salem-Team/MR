import { Inject, Injectable, Logger, OnApplicationBootstrap, OnApplicationShutdown } from '@nestjs/common';
import type { PrismaClient } from '@prisma/client';
import { CurrentUser, UserFacts } from '../auth/current-user';
import { Company, runInContext } from '../common/context';
import { wallClockNow } from '../common/dates';
import { ENV, Env } from '../config/env';
import { Stores } from '../laravel/stores';
import { Tenancy } from '../tenancy/tenancy';
import type { WebRequest } from '../web/web-request';
import { Backup } from './backup.service';
import { ByHand, Options } from './by-hand.service';
import { Brain } from './brain.service';
import { Reminders } from './reminders.service';
import { Upkeep } from './upkeep.service';

interface Job { /** "08:15" each day, or every so many minutes. None: only when asked for. */ at?: string | number; main?: boolean; when?: boolean; run: (options: Options) => Promise<void> }

const SYSTEM: UserFacts = { id: 0n, email: '', role: 'superadmin', tenantId: null, branchId: null, roles: [], permissions: new Set(), restrictions: new Set() };

/** Whether a job's minute has come. */
export const isDue = (at: string | number | undefined, time: string) => at !== undefined && (typeof at === 'string' ? at === time : (Number(time.slice(0, 2)) * 60 + Number(time.slice(3))) % at === 0);

/**
 * The timed work, on for SCHEDULER=true only.
 * shortcut: every process with it on runs every job, so turn it on in one process only.
 */
@Injectable()
export class Jobs implements OnApplicationBootstrap, OnApplicationShutdown {
  private readonly log = new Logger('Jobs');
  private readonly running = new Set<string>();
  private timer?: NodeJS.Timeout;
  readonly all: Record<string, Job>;

  constructor(@Inject(ENV) private readonly env: Env, private readonly tenancy: Tenancy, private readonly stores: Stores, reminders: Reminders, upkeep: Upkeep, backup: Backup, brain: Brain, byHand: ByHand) {
    this.all = {
      figures: { at: 10, run: () => upkeep.figures() }, counters: { at: 60, run: () => upkeep.counters() }, permissions: { at: 5, run: () => upkeep.permissions() }, 'sign-ins': { at: 15, run: () => upkeep.signIns() },
      health: { at: 1, main: true, when: Boolean(env.web?.observability.healthUrl), run: () => upkeep.health() }, backup: { at: '01:00', run: () => backup.run() },
      brain: { at: 15, main: true, run: async () => { await brain.think(60); } }, monitor: { at: 15, main: true, run: () => brain.measure() }, round: { at: '03:00', main: true, run: () => brain.round() },
      'task-deadlines': { at: '08:00', run: () => reminders.taskDeadlines() }, 'project-renewals': { at: '08:05', run: () => reminders.projectRenewals() }, 'document-renewals': { at: '08:15', run: () => reminders.documentRenewals() },
      'file-renewals': { at: '08:20', run: () => reminders.fileRenewals() }, 'overdue-invoices': { at: '09:00', run: () => reminders.overdueInvoices() }, events: { at: 5, run: () => reminders.upcomingEvents() }, 'ended-events': { at: 360, run: () => reminders.endedEvents() },
      salaries: { main: true, run: (options) => byHand.salaries(options) }, 'leave-balances': { main: true, run: (options) => byHand.leaveBalances(options) },
    };
  }

  onApplicationBootstrap() { if (this.env.schedule.on) this.wait(); }
  onApplicationShutdown() { clearTimeout(this.timer); }

  /** Wakes at the start of each minute, so that none is missed or run twice. */
  private wait() {
    this.timer = setTimeout(() => { this.wait(); void this.minute(wallClockNow(this.env.timezone).toISOString().slice(11, 16)); }, 60_050 - (Date.now() % 60_000));
  }
  private minute = (time: string) => Promise.all(Object.entries(this.all).filter(([, job]) => job.when !== false && isDue(job.at, time)).map(([name]) => this.run(name)));

  /** One job for every company, one after the other, or for the one named. A company where it fails does not stop the next. Answers how many failed. */
  async run(name: string, options: Options = {}, company?: string): Promise<number> {
    if (this.running.has(name)) return 0;
    this.running.add(name);
    let failed = 0;
    try {
      const places = this.all[name]!.main && !company ? [this.tenancy.main()] : (await this.tenancy.all()).filter((place) => !company || place.company?.slug === company);
      if (!places.length) throw new Error(`No open company called ${company}`);
      for (const place of places) {
        try { await this.inside(place, () => this.all[name]!.run(options)); } catch (error) {
          failed += 1;
          this.log.error(`${name}${place.company ? ` (${place.company.slug})` : ''}: ${error instanceof Error ? error.stack : String(error)}`);
        }
      }
    } catch (error) { failed += 1; this.log.error(`${name}: ${error instanceof Error ? error.stack : String(error)}`); } finally { this.running.delete(name); }
    return failed;
  }

  /** As if a super admin of every company had asked from its own address. Of the request, only what is given here is there to use. */
  private inside = ({ company, db, origin }: { company: Company | null; db: PrismaClient; origin: string }, work: () => Promise<void>) => runInContext({ company, db, user: new CurrentUser(SYSTEM, company, []), web: { origin, cache: this.stores.cache(company), req: { method: 'GET', path: '/', query: {} } } as unknown as WebRequest }, work);
}
