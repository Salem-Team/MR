import { Module } from '@nestjs/common';
import { APP_FILTER, APP_GUARD, APP_INTERCEPTOR, APP_PIPE } from '@nestjs/core';
import { map } from 'rxjs';
import { AuthGuard } from './auth/auth.guard';
import { RateLimiter } from './auth/rate-limiter';
import { SignInController } from './auth/sign-in.controller';
import { SignInService } from './auth/sign-in.service';
import { UsersService } from './auth/users.service';
import { ActivityService } from './common/activity.service';
import { ErrorFilter } from './common/error.filter';
import { serialize } from './common/serialize';
import { LaravelValidationPipe } from './common/validation';
import { ENV, loadEnv } from './config/env';
import { Stores } from './laravel/stores';
import { HealthController } from './health/health.controller';
import { NotificationsService } from './common/notifications.service';
import { BranchScreensController } from './modules/branches/branch-screens.controller';
import { BranchesController } from './modules/branches/branches.controller';
import { BranchesService } from './modules/branches/branches.service';
import { DepartmentsController } from './modules/hr/departments.controller';
import { EmployeeFormReader } from './modules/hr/employee-form';
import { EmployeesController } from './modules/hr/employees.controller';
import { EmployeesService } from './modules/hr/employees.service';
import { PayrollService } from './modules/hr/payroll.service';
import { StatementController } from './modules/hr/statement.controller';
import { PermissionsController } from './modules/roles/permissions.controller';
import { RolesController } from './modules/roles/roles.controller';
import { RolesService } from './modules/roles/roles.service';
import { UserAccessController } from './modules/roles/user-access.controller';
import { Databases, TenantPrisma } from './prisma/databases';
import { Tenancy } from './tenancy/tenancy';
import { SharedProps } from './web/shared-props';
import { ShellService } from './web/shell';
import { WebService } from './web/web.service';

@Module({
  controllers: [HealthController, SignInController, RolesController, PermissionsController, UserAccessController, BranchesController, BranchScreensController, DepartmentsController, EmployeesController, StatementController],
  providers: [
    { provide: ENV, useFactory: loadEnv },
    Databases, TenantPrisma, Tenancy, RateLimiter, Stores, UsersService, ActivityService, ShellService, SharedProps, WebService, SignInService, RolesService, BranchesService, NotificationsService, EmployeesService, EmployeeFormReader, PayrollService,
    { provide: APP_GUARD, useClass: AuthGuard },
    { provide: APP_PIPE, useClass: LaravelValidationPipe },
    { provide: APP_FILTER, useClass: ErrorFilter },
    { provide: APP_INTERCEPTOR, useValue: { intercept: (_: unknown, next: { handle(): import('rxjs').Observable<unknown> }) => next.handle().pipe(map(serialize)) } },
  ],
})
export class AppModule {}
