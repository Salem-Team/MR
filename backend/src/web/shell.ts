import { createHash, randomBytes } from 'node:crypto';
import { existsSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { Inject, Injectable } from '@nestjs/common';
import names from '../auth/registry.json';
import { context, web } from '../common/context';
import { secondText, wallClockNow } from '../common/dates';
import { ENV, Env } from '../config/env';
import { CompanyRow, Registry } from '../tenancy/registry';
import { deniesPermission, pathRules } from '../tenancy/tenancy';
import { Branch, branchesOf } from './branches';
import { Brand, brandOf, cssVariables } from './brand';
import routes from './routes.json';

export interface PageObject { component: string; props: Record<string, unknown>; url: string; version: string }
interface Shell { html: string; headers: Record<string, string>; nonce: string; page: PageObject; readAt: number;
  /** What the company tells search engines about itself: its name, address and logo. */
  organization: Record<string, unknown>;
}

const MAX_AGE = 30_000;

export const escape = (text: string) => text.replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[c]!);
/** JSON that is safe inside a script, as Laravel's @json writes it. */
const inScript = (value: unknown) => JSON.stringify(value).replace(/\\(.)/g, (pair: string, letter: string) => (letter === '"' ? '\\u0022' : pair)).replaceAll('/', '\\/')
  .replace(/[<>&'\u007f-\uffff]/g, (letter) => `\\u${letter.charCodeAt(0).toString(16).padStart(4, '0')}`);
/** Search engines get no empty facts. */
const known = (node: Record<string, unknown>) => Object.fromEntries(Object.entries(node).filter(([, value]) => value !== null && value !== undefined && value !== '' && !(Array.isArray(value) && !value.length)));
const LOCAL = ['localhost', '127.0.0.1', '::1', '[::1]'];
/** What a company with its own colours puts over the opening picture: its logo may have any shape. */
const ownSplash = (color: string) => `
            #app-splash { background: #fff; }
            .app-splash-mark img { border-radius: 0; padding: 22%; object-fit: contain; }
            .app-splash-mark::before { border-color: rgb(0 0 0 / .1); box-shadow: none; }
            .app-splash-mark::after { background: conic-gradient(transparent 280deg, ${color} 350deg, transparent); }`;
const NOT_BUILT = `
        <div id="vite-setup-required" class="app-vite-setup-required"><span>نفّذ npm run build ثم حدّث الصفحة.</span></div>`;

/**
 * The HTML around every screen, and the values that depend on the host only (name, colours, contact details): app.blade.php, SecurityHeaders and the host's part of HandleInertiaRequests.
 * Reused for 30 seconds: the files and rows behind it hardly ever change.
 */
@Injectable()
export class ShellService {
  private readonly shells = new Map<string, Promise<Shell>>();

  private readonly template = readFileSync(join(__dirname, 'page.html'), 'utf8');
  /** The route() function of the screens, from the package that Laravel uses. */
  private readonly routeFunction = readFileSync(join(__dirname, 'route.umd.js'), 'utf8');

  constructor(@Inject(ENV) private readonly env: Env, private readonly registry: Registry) {}

  async current(): Promise<Shell> {
    const { origin } = web();
    const known = this.shells.get(origin);
    if (known) {
      const shell = await known;
      if (Date.now() - shell.readAt < MAX_AGE) return shell;
    }
    // Another request may have started reading while this one waited.
    if (this.shells.get(origin) !== known) return this.shells.get(origin)!;
    // Host names come from the visitor: do not let invented ones pile up.
    if (this.shells.size >= 200) this.shells.clear();
    const reading = this.read(origin);
    this.shells.set(origin, reading);
    reading.catch(() => { if (this.shells.get(origin) === reading) this.shells.delete(origin); });
    return reading;
  }

  /** The contact details or the name of the articles changed: the next screen must show them. shortcut: this process only, others follow within 30 seconds. */
  forget() { this.shells.delete(web().origin); }

  /** A company's name, colours or logo changed. */
  forgetAll() { this.shells.clear(); }

  render(shell: Shell, page: PageObject, nonce: string, token: string): { html: string; csp: string } {
    const { origin } = web();
    const swap = (text: string) => text.replaceAll(shell.nonce, nonce);
    const here = escape(origin + page.url.split('?')[0]!.replace(/^\/$/, ''));
    // Replaced through functions: "$&" inside the data must stay as it is.
    const html = swap(shell.html)
      .replace(/(<meta name="csrf-token" content=")[^"]*/, (_, start: string) => start + token)
      .replace(/(<link rel="canonical" href=")[^"]*/, (_, start: string) => start + here)
      .replace(/(<meta property="og:url" content=")[^"]*/, (_, start: string) => start + here)
      .replace(/(<div id="app" data-page=")[^"]*/, (_, start: string) => start + escape(JSON.stringify(page)));
    return { html, csp: swap(shell.headers['content-security-policy'] ?? '') };
  }

  /** The look of a company, of the operator's panel, or of the main install. */
  async brand(look: CompanyRow | null, panel = false) {
    const stored = look || panel ? null : await context().db.platform_brands.findFirst({ where: { is_default: true }, orderBy: { id: 'asc' } });
    return brandOf(this.env.laravelPath, { company: look, host: look ? this.registry.host(look) : '', stored, panel });
  }

  /** What the company is called in its mail: BrandingService::displayName. Works outside a request too. */
  async companyName(): Promise<string> {
    const { company } = context();
    if (company) return company.name;
    const { displayName, displayNameAr } = await this.brand(null);
    return this.env.site.locale.startsWith('ar') ? displayNameAr : displayName;
  }

  private async read(origin: string): Promise<Shell> {
    const { company, db, panel } = context(); const { site, schedule: { appUrl } } = this.env;
    const { hostname, port } = new URL(origin);
    const [look, infos, section] = await Promise.all([
      company && this.registry.find({ host: hostname }),
      db.site_contact_infos.findMany({ where: { is_active: true }, orderBy: [{ sort_order: 'asc' }, { id: 'asc' }] }),
      db.blog_section_settings.findUnique({ where: { id: 1n }, select: { section_label: true } }),
    ]);
    const url = look ? this.registry.address(look) : appUrl; const own = Boolean(look ?? panel);
    const brand = await this.brand(look, Boolean(panel));
    const name = site.locale.startsWith('ar') ? brand.displayNameAr : brand.displayName;
    const description = brand.websiteDescription || site.description;
    const logo = /^(?:https?:|data:)/.test(brand.logoLightUrl) ? brand.logoLightUrl : `${brand.domain ? (/^https?:\/\//i.test(brand.domain) ? brand.domain : `https://${brand.domain}`).replace(/\/+$/, '') : origin}${brand.logoLightUrl}`;
    const organization = this.organization(url, name, description, logo, branchesOf(infos.filter((info) => info.type === 'branch'), name), look !== null);
    const { tags, mode, version } = this.scripts(origin, hostname);
    const nonce = randomBytes(16).toString('base64');
    const words: Record<string, string> = {
      lang: site.locale.replaceAll('_', '-'), dir: ['ar', 'he', 'fa', 'ur'].includes(site.locale) ? 'rtl' : 'ltr', name, title: brand.websiteTitle, description, keywords: site.keywords, theme: brand.colors.theme_color_dark ?? brand.colors.secondary_color ?? '#0B2A6F',
      favicon: brand.faviconUrl, logo, origin, mode, now: secondText(wallClockNow(this.env.timezone)), mark: own ? brand.logoLightUrl : `${origin}/branding/logo-splash.png`,
    };
    const html = Object.entries({
      ...Object.fromEntries(Object.entries(words).map(([key, value]) => [key, escape(value)])), live: String(site.live ?? (!look && site.reverb)), organization: inScript({ ...organization, '@context': 'https://schema.org' }), colors: cssVariables(brand.colors),
      keep: this.env.debug ? '<meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">' : '<meta http-equiv="Cache-Control" content="public, max-age=3600">',
      routes: `const Ziggy=${inScript({ url: origin, port: port ? Number(port) : null, defaults: {}, routes })};${this.routeFunction}`, scripts: tags, splash: own ? ownSplash(brand.colors.primary_color!) : '', missing: tags ? '' : NOT_BUILT, nonce,
    }).reduce((page, [key, value]) => page.replaceAll(`{{${key}}}`, () => value), this.template);
    return { html, headers: this.headers(hostname, url, nonce), nonce, page: { component: '', url: '', version, props: this.props(brand, name, infos, section?.section_label) }, organization, readAt: Date.now() };
  }

  private props(brand: Brand, name: string, infos: { id: bigint; type: string; label: string | null; value: string; value_extra: string | null; slug: string | null; locality: string | null; governorate: string | null; telephone: string | null }[], section?: string | null): Record<string, unknown> {
    const { company } = context(); const { site } = this.env;
    return {
      appName: name, branding: brand, locale: site.locale, seo: { site_name: brand.websiteTitle, default_description: brand.websiteDescription || site.description, default_keywords: site.keywords },
      footer_contact_infos: infos.map(({ id, type, label, value, value_extra, slug, locality, governorate, telephone }) => ({ id: Number(id), type, label, value, value_extra, slug, locality, governorate, telephone })),
      blog_section: { section_label: section?.trim() || 'مقالات الموقع' }, ...(company && { tenant_modules: { paths: pathRules(company), denied: Object.keys(names).filter((slug) => deniesPermission(company, slug)) } }),
    };
  }

  /** What the company tells search engines about itself. SeoService::organizationNode. */
  private organization(url: string, name: string, description: string, logo: string, branches: Branch[], isOwn: boolean) {
    const { words, contact } = this.env.site; const base = url.replace(/\/+$/, ''); const [first] = branches;
    const { telephone, email, alternateNames, pages } = isOwn ? { telephone: '', email: '', alternateNames: [], pages: [] } : contact;
    return known({
      '@type': words.types.length === 1 ? words.types[0] : words.types, '@id': `${base}/#organization`, name, alternateName: alternateNames, description, url: base && `${base}/`, logo, image: logo, telephone, email, sameAs: pages,
      areaServed: { '@type': 'Country', name: words.country }, knowsAbout: words.knowsAbout,
      hasOfferCatalog: { '@type': 'OfferCatalog', name: words.catalogue, itemListElement: words.services.map((service) => ({ '@type': 'Offer', itemOffered: { '@type': 'Service', name: service } })) },
      address: first && { '@type': 'PostalAddress', streetAddress: first.address, addressLocality: first.locality, addressRegion: first.governorate, addressCountry: 'EG' },
      contactPoint: known({ '@type': 'ContactPoint', contactType: 'customer service', availableLanguage: ['Arabic', 'English'], telephone, email }),
      subOrganization: branches.map(({ slug }) => ({ '@id': `${base}/locations/${slug}#localbusiness` })),
    });
  }

  /** The built front end, or the development server while public/hot says that it runs. */
  private scripts(origin: string, hostname: string): { tags: string; mode: string; version: string } {
    const folder = join(this.env.laravelPath, 'public');
    const script = (src: string) => `<script type="module" src="${src}" nonce="{{nonce}}"></script>`;
    if (existsSync(join(folder, 'hot'))) {
      const server = readFileSync(join(folder, 'hot'), 'utf8').trim();
      return { tags: script(`${server}/@vite/client`) + script(`${server}/resources/js/main.js`), mode: 'dev', version: 'dev' };
    }
    const path = join(folder, 'build/manifest.json');
    if (!existsSync(path)) return { tags: '', mode: 'build', version: LOCAL.includes(hostname) || this.env.debug ? 'dev' : '' };
    const text = readFileSync(path); const files = JSON.parse(text.toString()) as Record<string, { file: string; css?: string[]; imports?: string[] } | undefined>;
    const main = files['resources/js/main.js']!; const parts = [main, ...(main.imports ?? []).map((name) => files[name]!)];
    const at = (file: string) => `${origin}/build/${file}`;
    const sheets = [...new Set(parts.flatMap((part) => part.css ?? []))].map((file) => `<link rel="stylesheet" href="${at(file)}" nonce="{{nonce}}" />`); const all = files['style.css']?.file;
    return {
      tags: [...parts.map(({ file }) => `<link rel="modulepreload" as="script" href="${at(file)}" nonce="{{nonce}}" />`), ...sheets, script(at(main.file)), ...(all ? [`<link rel="stylesheet" href="${at(all)}" crossorigin>`] : [])].join(''),
      mode: 'build', version: createHash('md5').update(text).digest('hex'),
    };
  }

  /** App\Http\Middleware\SecurityHeaders. On this machine itself the development server's scripts are let in. */
  private headers(hostname: string, url: string, nonce: string): Record<string, string> {
    const { mode } = this.env.site; const isLocal = mode === 'local' || LOCAL.includes(hostname);
    const styles = `'self' 'unsafe-inline' 'unsafe-hashes'`; const vite = 'http://localhost:5173 http://127.0.0.1:5173';
    const scripts = isLocal ? `'self' 'unsafe-inline' 'unsafe-eval' ${vite} https: http:` : `'self' 'nonce-${nonce}' 'strict-dynamic' https: http:`;
    const policy = {
      'default-src': `'self'`, 'script-src': scripts, 'script-src-elem': scripts.replace(` 'unsafe-eval'`, ''), 'connect-src': isLocal ? `'self' wss: ws: ${vite} ${vite.replaceAll('http:', 'ws:')} https: http:` : `'self' https: http: wss: ws:`,
      'style-src': `${styles} https: http:`, 'style-src-elem': `${styles}${isLocal ? ` ${vite}` : ''} https: http:`, 'img-src': `'self' data: blob: https: http:`, 'font-src': `'self' data: https://fonts.bunny.net https: http:`,
      'frame-src': `'self' https://www.openstreetmap.org https://www.google.com`, 'frame-ancestors': isLocal ? '*' : `'self'`, 'base-uri': `'self'`, 'form-action': `'self'`, ...(!isLocal && { 'worker-src': `'self' blob:` }),
    };
    return {
      ...(mode !== 'local' && { 'x-frame-options': 'SAMEORIGIN' }), 'x-content-type-options': 'nosniff', 'x-xss-protection': '1; mode=block', 'referrer-policy': 'strict-origin-when-cross-origin',
      'permissions-policy': 'accelerometer=(), camera=(self), geolocation=(self), gyroscope=(), magnetometer=(), microphone=(self), payment=(), usb=()', 'content-security-policy': Object.entries(policy).map(([name, value]) => `${name} ${value}`).join('; '),
      ...(mode === 'production' && url.startsWith('https:') && { 'strict-transport-security': 'max-age=31536000; includeSubDomains; preload' }),
    };
  }
}
