import { readFile } from 'node:fs/promises';
import { extname, join, resolve, sep } from 'node:path';
import { Inject, Injectable } from '@nestjs/common';
import { ENV, Env } from '../config/env';
import { ShellService } from '../web/shell';
import { context } from './context';
import { raw } from './html';
import { typeOf } from './uploads';

const FAMILIES = [['CairoPdf', 'arabic'], ['CairoPdfLatin', 'latin']] as const;
/** These belong to the original company: no other company's papers may carry them. */
const FIRST_COMPANY = ['branding/logo-light.png', 'branding/logo-light.svg', 'branding/logo-dark.png', 'branding/logo-dark.svg', 'branding/favicon.png', 'branding/default-logo.svg', 'logo.svg'];

/** What printed pages carry inside themselves, so that they need nothing from the network: fonts, pictures and the logo. App\Support\Pdf\PdfExportHelper. */
@Injectable()
export class PrintParts {
  private faces?: Promise<string>;
  constructor(@Inject(ENV) private readonly env: Env, private readonly shell: ShellService) {}

  fonts = async () => raw(await (this.faces ??= Promise.all(FAMILIES.flatMap(([family, subset]) => [400, 700].map(async (weight) => {
    const file = await readFile(join(this.env.laravelPath, `resources/fonts/cairo/cairo-${subset}-${weight}-normal.woff2`));
    return `@font-face { font-family: '${family}'; font-weight: ${weight}; src: url(data:font/woff2;base64,${file.toString('base64')}) format('woff2'); }\n`;
  }))).then((faces) => faces.join(''))));

  /** A picture of Laravel's public folder, or null. */
  async picture(name: string): Promise<string | null> {
    const root = join(this.env.laravelPath, 'public');
    const path = resolve(root, name.replace(/^[\\/]+/, ''));
    if (!path.startsWith(root + sep)) return null;
    const file = await readFile(path).catch(() => null);
    return file && `data:${extname(path) === '.svg' ? 'image/svg+xml' : typeOf(file)};base64,${file.toString('base64')}`;
  }
  branding = async () => ((await this.shell.current()).page.props.branding ?? {}) as Record<string, string | null | undefined>;

  /** The company's name as its papers carry it. */
  async office() { const { displayNameAr, displayName } = await this.branding(); return displayNameAr || (displayName ?? ''); }

  /** What a paper of the company's own design needs: its name, logo and colours, first, second and third. */
  async look() {
    const colors = ((await this.branding()).colors ?? {}) as unknown as Record<string, string | undefined>;
    return { office: await this.office(), logo: await this.logo(), colors: [colors.primary_color ?? '#1180ee', colors.secondary_color ?? '#0B2A6F', colors.accent_color ?? '#4AA3DF'] as const };
  }

  async logo(): Promise<string | null> {
    const branding = await this.branding();
    const url = ['logoLightUrl', 'logoDarkUrl', 'logoUrl'].map((key) => branding[key]).find((address) => address && !address.startsWith('http'));
    if (url?.startsWith('data:')) return url;
    for (const name of [...(url ? [decodeURIComponent(url.split(/[?#]/)[0]!)] : []), ...(context().company ? [] : FIRST_COMPANY)]) { const found = await this.picture(name); if (found) return found; }
    return null;
  }
}
