import { Controller, Get, Inject, Post, Res } from '@nestjs/common';
import type { Response } from 'express';
import { OWN_RULE, RequirePermission } from '../../auth/auth.guard';
import { web } from '../../common/context';
import { formBody, text } from '../../common/fields';
import { ENV, Env } from '../../config/env';
import { Screen } from '../../web/screen';
import { WebService } from '../../web/web.service';
import words from './words.json';

const LANGUAGES = { en: 'English', ar: 'العربية' };
type Language = keyof typeof LANGUAGES;

/** HR's words in the language a visitor chose, which is kept with their session. */
@Controller('hr/language')
@Screen('signed-in')
@RequirePermission(OWN_RULE)
export class HrLanguageController {
  constructor(private readonly web: WebService, @Inject(ENV) private readonly env: Env) {}

  @Get('current')
  current(@Res() _res: Response) {
    const language = web().session.string('locale') ?? this.env.site.locale;
    return this.web.json({ current_language: language, supported_languages: LANGUAGES, is_rtl: language === 'ar', translations: words[language as Language] ?? words.en });
  }

  @Post('set')
  set(@Res() _res: Response) {
    const { language = 'en' } = formBody();
    if (!Object.hasOwn(LANGUAGES, text(language))) return this.web.json({ success: false, message: 'Unsupported language' }, 422);
    web().session.put('locale', text(language));
    return this.web.json({ success: true, language, message: 'Language changed successfully' });
  }
}
