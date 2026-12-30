import { Module } from '@nestjs/common';
import { APP_FILTER, APP_GUARD, APP_INTERCEPTOR, APP_PIPE } from '@nestjs/core';
import { map } from 'rxjs';
import { AuthGuard } from './auth/auth.guard';
import { RateLimiter } from './auth/rate-limiter';
import { ErrorFilter } from './common/errors';
import { serialize } from './common/serialize';
import { LaravelValidationPipe } from './common/validation';
import { ENV, loadEnv } from './config/env';
import { HealthController } from './health/health.controller';
import { BranchesController } from './modules/branches/branches.controller';
import { BranchesService } from './modules/branches/branches.service';
import { Databases, TenantPrisma } from './prisma/databases';
import { Tenancy } from './tenancy/tenancy';

@Module({
  controllers: [HealthController, BranchesController],
  providers: [
    { provide: ENV, useFactory: loadEnv },
    Databases, TenantPrisma, Tenancy, RateLimiter, BranchesService,
    { provide: APP_GUARD, useClass: AuthGuard },
    { provide: APP_PIPE, useClass: LaravelValidationPipe },
    { provide: APP_FILTER, useClass: ErrorFilter },
    { provide: APP_INTERCEPTOR, useValue: { intercept: (_: unknown, next: { handle(): import('rxjs').Observable<unknown> }) => next.handle().pipe(map(serialize)) } },
  ],
})
export class AppModule {}
