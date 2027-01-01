import { CallHandler, ExecutionContext, Injectable, NestInterceptor } from '@nestjs/common';
import type { Request } from 'express';
import { tap } from 'rxjs';
import { Broadcasts } from './broadcasts';
import { context } from './context';

/** What the calendar shows comes from these places. */
const SHOWN = /^\/(api\/(v1\/)?)?(calendar|clients|crm|work|tasks|projects|contracts|roadmaps?|finance\/(invoices|payments|client-files|price-quotes|quotes)|hr\/(attendance|leaves|shifts)|attendance|leaves|shifts)(\/|$)/;

/** Calendars that are open read their events again after any change that may be in them. */
@Injectable()
export class CalendarNews implements NestInterceptor {
  constructor(private readonly broadcasts: Broadcasts) {}
  intercept(at: ExecutionContext, next: CallHandler) {
    const { method, path } = at.switchToHttp().getRequest<Request>();
    if (!this.broadcasts.on || ['GET', 'HEAD'].includes(method) || !SHOWN.test(path)) return next.handle();
    const key = context().user?.tenantId ?? 0;
    return next.handle().pipe(tap({ complete: () => void this.broadcasts.send(`calendar.tenant.${key}`, 'calendar.updated', { at: new Date().toISOString() }) }));
  }
}
