import { existsSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import catalogue from '../tenancy/modules.json';

/** The company's name, logo and colours as the screens get them: App\Services\Branding\BrandingService. */
type Colors = Record<string, string>;
interface Words {
  displayName: string; displayNameAr: string; shortName: string; logoLightUrl: string; logoDarkUrl: string; faviconUrl: string; websiteTitle: string; websiteDescription: string; exportPrefix: string; mobileAppName: string; releaseVersion: string; domain: string | null;
}
export type Brand = Words & { colors: Colors };
type Part = Partial<Words> & { colors?: Colors };
type Json = Record<string, unknown>;

const NAMELESS = 'Default Company'; const NAMELESS_AR = 'الشركة الافتراضية'; const ABOUT = 'Business management platform.';
const PLAIN: Omit<Brand, 'releaseVersion'> = {
  displayName: NAMELESS, displayNameAr: NAMELESS_AR, shortName: 'Company', logoLightUrl: '/branding/default-logo.svg', logoDarkUrl: '/branding/default-logo.svg', faviconUrl: '/branding/default-favicon.svg',
  colors: { primary_color: '#1180ee', secondary_color: '#0B2A6F', accent_color: '#4AA3DF', primary_hover: '#0B5FBF', theme_color_light: '#1180ee', theme_color_dark: '#0B2A6F', mobile_splash_color: '#1180ee' },
  websiteTitle: NAMELESS, websiteDescription: ABOUT, exportPrefix: 'EXPORT', mobileAppName: NAMELESS, domain: null,
};

const word = (value: unknown) => (typeof value === 'string' ? value : typeof value === 'number' ? String(value) : '');
const part = (value: unknown) => (value !== null && typeof value === 'object' && !Array.isArray(value) ? (value as Json) : {});
/** Leaves out what is empty, so that a later source does not wipe an earlier one. */
const told = (words: Record<string, unknown>): Part => Object.fromEntries(Object.entries(words).map(([name, value]): [string, string] => [name, word(value)]).filter(([, value]) => value));

function hex(value: unknown): string | null {
  const color = word(value).trim();
  const short = /^#([0-9a-f])([0-9a-f])([0-9a-f])$/i.exec(color);
  if (short) return `#${short.slice(1).map((digit) => digit + digit).join('')}`;
  return /^#?[0-9a-f]{6}$/i.test(color) ? `#${color.replace('#', '').toLowerCase()}` : null;
}
const ALIASES: Record<string, string> = { primary: 'primary_color', secondary: 'secondary_color', accent: 'accent_color' };
const colorsOf = (colors: unknown): Colors => Object.fromEntries(Object.entries(part(colors)).flatMap(([name, value]) => { const color = hex(value); return color ? [[ALIASES[name] ?? name, color]] : []; }));
/** [{name, value}] as the installer writes its colours. */
const named = (list: unknown): Json => Object.fromEntries((Array.isArray(list) ? list : []).map(part).filter((item) => item.name && item.value).map((item) => [word(item.name), item.value]));

export interface StoredBrand {
  display_name: string | null; display_name_ar: string | null; short_name: string | null; logo_light: string | null; logo_dark: string | null; favicon: string | null; colors: unknown; website_title: string | null;
  website_description: string | null; export_prefix: string | null; mobile_app_name: string | null; domain: string | null;
}
const fromTable = (row: StoredBrand | null): Part => (row ? {
  ...told({
    displayName: row.display_name, displayNameAr: row.display_name_ar, shortName: row.short_name, logoLightUrl: row.logo_light, logoDarkUrl: row.logo_dark, faviconUrl: row.favicon, websiteTitle: row.website_title,
    websiteDescription: row.website_description, exportPrefix: row.export_prefix, mobileAppName: row.mobile_app_name, domain: row.domain,
  }), colors: colorsOf(row.colors),
} : {});

class Folder {
  constructor(private readonly root: string) {}
  has = (path: string) => existsSync(join(this.root, path));
  text = (path: string) => { try { return readFileSync(join(this.root, path), 'utf8'); } catch { return ''; } };
  json(path: string): Json { try { return part(JSON.parse(this.text(path))); } catch { return {}; } }
  /** KEY=value lines. */
  settings = (path: string): Record<string, string> => Object.fromEntries(this.text(path).split(/\r?\n/).flatMap((line) => {
    const [, key, value] = /^\s*([A-Z0-9_]+)\s*=(.*)$/.exec(line) ?? [];
    return key ? [[key, value!.trim().replace(/^(["'])(.*)\1$/, '$2')]] : [];
  }));
}

/** branding/*.json. */
function fromFiles(folder: Folder): Part {
  const [brand, colors, assets, seo] = ['brand', 'colors', 'assets', 'seo'].map((name) => folder.json(`branding/${name}.json`)) as [Json, Json, Json, Json];
  const out: Part = told({ displayName: brand.display_name, displayNameAr: brand.display_name_ar, shortName: brand.short_name, exportPrefix: brand.export_prefix, mobileAppName: brand.mobile_app_name, domain: brand.domain });
  if (Object.keys(colors).length) out.colors = colorsOf(colors);
  for (const [name, asset, spare] of [['logoLightUrl', 'logo_light', 'fallback_logo'], ['logoDarkUrl', 'logo_dark', 'fallback_logo'], ['faviconUrl', 'favicon', 'fallback_favicon']] as const) {
    const url = word(assets[asset]); if (!url) continue;
    const missing = !url.startsWith('http') && !folder.has(`public/${url.split(/[?#]/)[0]!.replace(/^\/+/, '')}`);
    out[name] = (missing && word(assets[spare])) || url;
  }
  return { ...out, ...told({ websiteTitle: seo.website_title, websiteDescription: word(seo.website_description_ar) || seo.website_description }) };
}

/** What the installer left in .rootk, then the environment: the last word. */
function fromInstall(folder: Folder): Part {
  const install = folder.json('.rootk/branding.json'); const [company, logos, colors, seo, pdf, mobile] = ['company', 'logos', 'colors', 'seo', 'pdf', 'mobile'].map((name) => part(install[name])) as [Json, Json, Json, Json, Json, Json];
  const out: Part = told({
    displayName: company.name, displayNameAr: company.nameAr, shortName: company.shortName, logoLightUrl: logos.light, logoDarkUrl: word(logos.dark) || logos.light, faviconUrl: logos.favicon, websiteTitle: seo.title, websiteDescription: seo.description,
    domain: install.domain, exportPrefix: pdf.exportPrefix ?? pdf.export_prefix, mobileAppName: mobile.appName ?? mobile.app_name ?? mobile.name,
  });
  const tenant = folder.json('.rootk/tenant.json'); const own = part(tenant.colors); const logo = tenant.logoUrl ?? tenant.logo_url ?? tenant.logo;
  Object.assign(out, told({ displayName: tenant.displayName, displayNameAr: tenant.displayNameAr, domain: tenant.domain, logoLightUrl: logo, logoDarkUrl: logo }));
  const chosen: Json = {
    ...colorsOf({ ...told({ primary: colors.primary, secondary: colors.secondary, accent: colors.accent }), ...named(install.variables) }),
    ...told({ primary_color: tenant.primaryColor ?? tenant.primary_color ?? own.primary, secondary_color: tenant.secondaryColor ?? tenant.secondary_color ?? own.secondary, accent_color: tenant.accentColor ?? tenant.accent_color ?? own.accent }),
    ...named(tenant.brandColors ?? tenant.brand_colors),
  };

  const runtime = folder.json('.rootk/runtime-config.json'); if (runtime.domain) out.domain = word(runtime.domain);
  const given = Array.isArray(runtime.runtimeVariables) ? named(runtime.runtimeVariables) : part(runtime.runtimeVariables);
  const files: Json = { ...given, ...folder.settings('.rootk/deployment.env'), ...folder.settings('.rootk/tenant.env') };
  const env = (...names: string[]) => names.map((name) => word(files[name] ?? process.env[name]).trim()).find(Boolean);
  const [name, title] = ['ROOTK_TENANT_DISPLAY_NAME', 'BRAND_WEBSITE_TITLE'] as const;
  Object.assign(out, told({
    displayName: env(name, title), displayNameAr: env('ROOTK_TENANT_DISPLAY_NAME_AR'), logoLightUrl: env('ROOTK_TENANT_LOGO_URL', 'BRAND_LOGO_LIGHT'), logoDarkUrl: env('BRAND_LOGO_DARK', 'ROOTK_TENANT_LOGO_URL'), faviconUrl: env('BRAND_FAVICON'),
    websiteTitle: env(title, name), exportPrefix: env('BRAND_EXPORT_PREFIX'), mobileAppName: env('BRAND_MOBILE_APP_NAME', name), domain: env('ROOTK_TENANT_DOMAIN'), shortName: env('BRAND_SHORT_NAME'),
    websiteDescription: env('BRAND_WEBSITE_DESCRIPTION'), releaseVersion: env('ROOTK_RELEASE_VERSION', 'APP_VERSION', 'BRAND_RELEASE_VERSION'),
  }));
  const app = env('APP_NAME');
  if (app) { out.displayName ??= app; out.websiteTitle ??= app; out.mobileAppName ??= app; }
  const colored: Json = told({
    primary_color: env('BRAND_PRIMARY_COLOR', 'ROOTK_TENANT_PRIMARY_COLOR'), secondary_color: env('BRAND_SECONDARY_COLOR', 'ROOTK_TENANT_SECONDARY_COLOR'), accent_color: env('BRAND_ACCENT_COLOR'), primary_hover: env('BRAND_PRIMARY_HOVER'),
    theme_color_light: env('BRAND_THEME_COLOR_LIGHT'), theme_color_dark: env('BRAND_THEME_COLOR_DARK'), mobile_splash_color: env('BRAND_MOBILE_SPLASH_COLOR'),
  });
  try { Object.assign(colored, named(JSON.parse(env('ROOTK_TENANT_BRAND_COLORS') ?? '[]'))); } catch { /* not a list of colours */ }
  out.colors = { ...(chosen as Colors), ...colorsOf(colored) };
  if (out.displayName && !out.displayNameAr) out.displayNameAr = out.displayName;
  return out;
}

const letters = (text: string, most: number) => [...text].slice(0, most).join('');
const channels = (color: string) => [1, 3, 5].map((at) => parseInt(color.slice(at, at + 2), 16));
const darken = (color: string, factor: number) => `#${channels(color).map((value) => Math.round(value * factor).toString(16).padStart(2, '0')).join('')}`;
/** Contrast of white text on the colour, as WCAG counts it. */
const contrast = (color: string) => {
  const [r, g, b] = channels(color).map((value) => (value / 255 <= 0.04045 ? value / 255 / 12.92 : ((value / 255 + 0.055) / 1.055) ** 2.4)) as [number, number, number];
  return 1.05 / (0.2126 * r + 0.7152 * g + 0.0722 * b + 0.05);
};
/** Side bars and page heads carry white text, so a light choice is darkened until that text can be read. */
export function panelColor(color: string) { while (Math.max(...channels(color)) > 0 && contrast(color) < 7) color = darken(color, 0.92); return color; }

export interface CompanyLook { name: string; slug: string; domain: string | null; logo_path: string | null; primary_color: string; secondary_color: string; accent_color: string }
/** A company on a shared server has its own look, and none of the first company's: PlatformTenant::brand. */
function fromCompany({ name, slug, logo_path, primary_color: primary, secondary_color: secondary, accent_color: accent }: CompanyLook, host: string): Part {
  const first = letters(name, 1).toUpperCase().replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[c]!);
  const logo = logo_path ? `/storage/${logo_path}` : `data:image/svg+xml;base64,${Buffer.from(
    `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" rx="14" fill="${primary}"/><text x="32" y="43" font-family="Cairo,Tahoma,Arial,sans-serif" font-size="32" font-weight="700" fill="#fff" text-anchor="middle">${first}</text></svg>`,
  ).toString('base64')}`;
  const panel = panelColor(secondary);
  return {
    displayName: name, displayNameAr: name, shortName: letters(name, 32), websiteTitle: name, mobileAppName: name, exportPrefix: slug.toUpperCase(), domain: host, logoLightUrl: logo, logoDarkUrl: logo, faviconUrl: logo,
    colors: { primary_color: primary, secondary_color: panel, accent_color: accent, panel_color: panel, highlight_color: accent, primary_hover: darken(primary, 0.8), mobile_splash_color: primary, theme_color_light: primary, theme_color_dark: secondary },
  };
}

const version = (raw: string) => (/^v/i.test(raw) ? raw : `v${raw}`);
const address = (url: string) => (!url ? PLAIN.logoLightUrl : /^(?:https?:\/\/|data:)/.test(url) ? url : `/${url.replace(/^\/+/, '')}`);

function tidy(merged: Part, ownVersion: string): Brand {
  const displayName = (merged.displayName ?? NAMELESS).trim();
  let displayNameAr = (merged.displayNameAr ?? NAMELESS_AR).trim();
  if (displayName && displayName !== NAMELESS && (!displayNameAr || displayNameAr === NAMELESS_AR) && /\p{Script=Arabic}/u.test(displayName)) displayNameAr = displayName;
  const name = displayName || NAMELESS; const arabic = displayNameAr || displayName;
  let shortName = (merged.shortName ?? '').trim();
  if (!shortName || shortName === 'Company') shortName = [NAMELESS, NAMELESS_AR].includes(arabic) ? 'Company' : letters(arabic, 32);
  const websiteTitle = (merged.websiteTitle ?? '').trim() || displayName;
  return {
    displayName: name, displayNameAr: arabic, shortName, logoLightUrl: address(merged.logoLightUrl!), logoDarkUrl: address(merged.logoDarkUrl!), faviconUrl: address(merged.faviconUrl!), colors: colorsOf(merged.colors),
    websiteTitle: websiteTitle || arabic, websiteDescription: (merged.websiteDescription ?? '').trim(), exportPrefix: (merged.exportPrefix ?? '').trim() || 'EXPORT', mobileAppName: (merged.mobileAppName ?? '').trim() || displayName,
    releaseVersion: version((merged.releaseVersion ?? '').trim() || ownVersion), domain: merged.domain || null,
  };
}

/** @param root Laravel's own folder, where branding/ and .rootk/ lie. */
export function brandOf(root: string, { company = null, host = '', stored = null, panel = false }: { company?: CompanyLook | null; host?: string; stored?: StoredBrand | null; panel?: boolean }): Brand {
  const folder = new Folder(root);
  const parts = panel ? [catalogue.brand] : company ? [fromCompany(company, host)] : [fromTable(stored), fromFiles(folder), fromInstall(folder)];
  const ownVersion = word(folder.json('package.json').version) || '1.1.0';
  return tidy(Object.assign({}, PLAIN, ...parts, { colors: Object.assign({}, PLAIN.colors, ...parts.map((some) => some.colors)) as Colors }) as Part, ownVersion);
}

/** The colours as CSS variables. Two names for each, as the screens of two ages ask for them. */
export function cssVariables(colors: Colors): string {
  const lines = Object.entries(colors).filter(([name]) => /^[a-zA-Z][a-zA-Z0-9_-]*$/.test(name)).map(([name, value]) => `--brand-${name.replaceAll('_', '-')}: ${value};`);
  for (const [alias, name, theirs] of [['primary', 'primary_color', 'primary'], ['secondary', 'secondary_color', 'primary-dark'], ['accent', 'accent_color', 'accent']] as const) {
    const color = colors[name]; if (!color) continue;
    const rgb = channels(color).join(', ');
    lines.push(`--brand-${alias}-rgb: ${rgb};`, `--ds-brand-${theirs}-rgb: ${rgb};`, ...(alias === 'primary' ? [`--ds-primary-rgb: ${rgb};`] : []));
  }
  const { primary_color: primary = '#1180ee', secondary_color: secondary = '#0B2A6F', accent_color: accent = '#4AA3DF', primary_hover: hover = '#0B5FBF' } = colors;
  return `:root{${lines.join('')}--brand-primary: ${primary};--brand-secondary: ${secondary};--brand-accent: ${accent};--brand-primary-hover: ${hover};--ds-brand-primary: ${primary};--ds-brand-primary-dark: ${secondary};--ds-brand-accent: ${accent};--ds-primary: ${primary};}`;
}
