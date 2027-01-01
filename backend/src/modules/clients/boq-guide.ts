import { text } from '../../common/fields';
import { setting } from '../../common/settings';

const squish = (words: string) => words.trim().replace(/\s+/gu, ' ');
/** A list kept in the settings, one to a line: 'template', 'expense_types' or 'sources'. */
export const guideLines = async (name: string) => text(await setting(`boq_guide.${name}`)).split(/\r\n|\r|\n/).map((line) => line.trim()).filter((line) => line && line !== '0');

/** The accounts of the guide, each with its lines, which start with a dash in the settings. One that is there twice has the lines of both. App\Support\Boq\BoqAccountGuide. */
export async function guideTrades(): Promise<Map<string, string[]>> {
  const trades = new Map<string, string[]>();
  let lines: string[] | undefined;
  for (const line of await guideLines('template')) {
    if (line.startsWith('-')) lines?.push(line.replace(/^-+/, '').trim());
    else trades.set(squish(line), (lines = trades.get(squish(line)) ?? []));
  }
  return trades;
}
