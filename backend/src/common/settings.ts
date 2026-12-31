import { context } from './context';
import registry from './module-settings.json';

export interface SettingField {
  key: string; label: string; section?: string; help: string | null; type: 'bool' | 'int' | 'decimal' | 'string' | 'text' | 'textarea' | 'select' | 'multiselect' | 'image'; default: unknown;
  options?: Record<string, string> | 'workflow_stages'; min?: number; max?: number; nullable?: boolean; pattern?: string; rules?: string[];
}
export interface SettingModule {
  parent?: string; group: string; title: string; subtitle: string; icon: string; fields: SettingField[]; links?: { group: string; title: string; description: string; icon: string; href: string; can: string[] }[];
}
/** config/module_settings.php as it stands: `php -r 'echo json_encode(require "config/module_settings.php", 256|64);'`. */
export const MODULES = registry as unknown as Record<string, SettingModule>;
const DEFAULTS = new Map(Object.values(MODULES).flatMap(({ fields }) => fields.map((field) => [field.key, field.default] as const)));

// The defaults describe the company the system was first written for; no other company may show them. From config/platform.php.
const NAMED = ['boq.company_name', 'inspection_card.company_name'];
const BLANK = ['boq.company_tagline', 'boq.footer_address', 'boq.footer_email', 'boq.footer_phone', 'boq.footer_website', 'inspection_card.company_numbers', 'inspection_card.engineer_name'];
const STRIPPED = ' مع المهندس محمد رفعت';

export function settingDefault(key: string): unknown {
  const value = DEFAULTS.get(key);
  const { company } = context();
  if (!company) return value;
  if (NAMED.includes(key)) return company.name;
  if (BLANK.includes(key)) return '';
  return typeof value === 'string' ? value.replaceAll(STRIPPED, '') : value;
}

/** One module setting, read from the table each time so that a change made in Laravel counts at once. */
export async function setting(key: string): Promise<unknown> {
  const row = await context().db.module_settings.findUnique({ where: { key }, select: { value: true } });
  return row ? row.value : settingDefault(key);
}
