import { Controller, Get, Res } from '@nestjs/common';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { Screen } from '../../web/screen';
import { WebService } from '../../web/web.service';
import { ModulePages } from '../system/module-pages.service';

/** The settings of accounts, inside accounts. They are saved with the settings of the system. */
@Controller('finance/settings')
@Screen('signed-in')
@RequirePermission('settings.system.view')
export class FinanceSettingsController {
  constructor(private readonly web: WebService, private readonly modules: ModulePages) {}

  @Get()
  async index(@Res() _res: Response) { return this.web.page('Finance/Settings', await this.modules.parts('accounting')); }
}
