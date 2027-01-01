import { Controller, Get, Inject, Res } from '@nestjs/common';
import type { Response } from 'express';
import { ENV, Env } from '../../config/env';
import type { Brand } from '../../web/brand';
import { Screen } from '../../web/screen';
import { ShellService } from '../../web/shell';
import { WebService } from '../../web/web.service';

const PICTURES: Record<string, string> = { svg: 'image/svg+xml', jpg: 'image/jpeg', jpeg: 'image/jpeg', webp: 'image/webp' };

/** Addresses that programs ask for, not people. */
@Controller()
@Screen('any')
export class DoorsController {
  constructor(@Inject(ENV) private readonly env: Env, private readonly web: WebService, private readonly shell: ShellService) {}

  /** What a phone needs to put the system on its home screen. */
  @Get('branding/manifest.webmanifest')
  async manifest(@Res() _res: Response) {
    const brand = (await this.shell.current()).page.props.branding as Brand; const { colors, logoLightUrl: src } = brand; const lang = this.env.site.locale === 'en' ? 'en' : 'ar';
    const kind = src.startsWith('data:image/svg+xml') ? 'svg' : (/\.([^./?#]+)(?:[?#].*)?$/.exec(src)?.[1] ?? '').toLowerCase();
    return this.web.file('application/manifest+json; charset=UTF-8', JSON.stringify({
      name: brand.mobileAppName || brand.displayName, short_name: brand.shortName || brand.displayName, description: brand.websiteDescription || 'Business management platform.', start_url: '/', display: 'standalone',
      background_color: colors.mobile_splash_color ?? colors.primary_color ?? '#1180ee', theme_color: colors.theme_color_dark ?? colors.secondary_color ?? '#0B2A6F', lang, dir: lang === 'en' ? 'ltr' : 'rtl',
      icons: [{ src, sizes: kind === 'svg' ? 'any' : '512x512', type: PICTURES[kind] ?? 'image/png', purpose: 'any' }], notification_icon: src, notification_badge: brand.faviconUrl,
    }));
  }
  @Get('frontend-test')
  works(@Res() _res: Response) { return this.web.file('text/html; charset=utf-8', '<h1>WORKING</h1>'); }
  /** For monitors. Laravel's own page says the same in more words. */
  @Get('up')
  up(@Res() _res: Response) { return this.web.file('text/html; charset=utf-8', 'Application up'); }
  /** Opens a session and hands out its form token. */
  @Get('sanctum/csrf-cookie')
  token(@Res() _res: Response) { return this.web.json(null, 204); }
}
