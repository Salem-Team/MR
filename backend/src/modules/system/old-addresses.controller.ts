import { All, Controller, Get, Res } from '@nestjs/common';
import type { Response } from 'express';
import { OWN_RULE, RequirePermission } from '../../auth/auth.guard';
import { web } from '../../common/context';
import { Screen } from '../../web/screen';
import { WebService } from '../../web/web.service';

/** Addresses that pages had before, kept for bookmarks and sent messages. */
@Controller()
@Screen('signed-in')
@RequirePermission(OWN_RULE)
export class OldAddressesController {
  constructor(private readonly web: WebService) {}
  private to(path: string, status = 302) { const { req } = web(); return this.web.redirect(path + (/\?.*$/.exec(req.originalUrl)?.[0] ?? ''), {}, status); }

  @Get(['clients', 'clients/*path'])
  clients(@Res() _res: Response) { return this.to(web().req.path.replace(/^\/clients/, '/leads').replace(/\/+$/, '')); }
  @Get(['work/pm', 'work/pm/*path', 'work/projects', 'work/projects/*path'])
  projects(@Res() _res: Response) { return this.to(web().req.path.replace(/^\/work\//, '/').replace(/^\/pm\/projects/, '/projects/phases').replace(/^\/pm$/, '/projects/overview').replace(/^\/pm\//, '/projects/'), 301); }
  @All('contact')
  contact(@Res() _res: Response) { return this.web.redirect('/site/contact-infos'); }
}
