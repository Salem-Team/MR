import { Controller, Get, SetMetadata } from '@nestjs/common';
import { context } from '../common/context';

export const PUBLIC = 'public';

@Controller('nest/health')
export class HealthController {
  @Get() @SetMetadata(PUBLIC, true)
  async check() {
    await context().db.$queryRaw`select 1`;
    return { status: 'ok' };
  }
}
