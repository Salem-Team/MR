import { join } from 'node:path';
import { Worker } from 'node:worker_threads';

/** What Laravel's CvParserService says when it cannot read a file. */
export class UnreadableCv extends Error {}
const UNREADABLE = 'تعذرت قراءة الملف. قد يكون تالفاً أو محمياً بكلمة مرور — أدخل البيانات يدوياً.';
const NO_TEXT = 'لا يحتوي الملف على نص قابل للقراءة (غالباً صورة ممسوحة ضوئياً) — أدخل البيانات يدوياً.';
const MOST_MILLISECONDS = 15_000;
const MONTHS: Record<string, number> = {
  jan: 1, feb: 2, mar: 3, apr: 4, may: 5, jun: 6, jul: 7, aug: 8, sep: 9, oct: 10, nov: 11, dec: 12,
  يناير: 1, فبراير: 2, مارس: 3, أبريل: 4, ابريل: 4, إبريل: 4, مايو: 5, يونيو: 6, يوليو: 7, أغسطس: 8, اغسطس: 8, سبتمبر: 9, أكتوبر: 10, اكتوبر: 10, نوفمبر: 11, ديسمبر: 12,
};
const SINGLE: [string, string][] = [['single', 'single|[أا]عزب|عزباء|[آا]نس[ةه]'], ['married', 'married|متزوج[ةه]?'], ['divorced', 'divorced|مطلق[ةه]?'], ['widowed', 'widow(?:ed|er)?|[أا]رمل[ةه]?']];
const GENDER: [string, string][] = [['male', 'male|ذكر'], ['female', 'female|[أا]نثى|[أا]نثي']];
const NOT_A_NAME = /curriculum|vitae|resume|profile|summary|objective|personal|information|contact|experience|education|skills|engineer|manager|accountant|developer|designer|specialist|senior|junior|cairo|egypt|address|السير[ةه]|الذاتي[ةه]|بيانات|شخصي|معلومات|مهندس|محاسب|مدير|مصمم|خبر[ةه]|الهدف|الوظيف|العنوان|القاهر[ةه]|الجيز[ةه]|مصر|بسم الله/iu;

const textOf = (bytes: Buffer, word: boolean) => new Promise<string>((resolve, reject) => {
  const worker = new Worker(join(__dirname, 'cv-text.worker.js'), { workerData: { bytes, word }, resourceLimits: { maxOldGenerationSizeMb: 256 } });
  const timer = setTimeout(() => void worker.terminate(), MOST_MILLISECONDS);
  worker.once('message', resolve).once('error', reject).once('exit', () => { clearTimeout(timer); reject(new Error('The file took too long')); });
});

export async function cvText(bytes: Buffer, extension: string): Promise<string> {
  let found: string;
  // The reason is not logged: it may carry part of the CV.
  try { found = await textOf(bytes, extension.toLowerCase() === 'docx'); } catch { throw new UnreadableCv(UNREADABLE); }
  if ((found.match(/\p{L}/gu)?.length ?? 0) < 20) throw new UnreadableCv(NO_TEXT);
  return found;
}

function normalize(text: string): string {
  // shortcut: some PDFs keep Arabic in the order it is drawn, so the whole line is turned round; where that is not enough the fields stay empty.
  const count = (pattern: RegExp, of: string) => of.match(pattern)?.length ?? 0;
  let plain = text.normalize('NFKC');
  if (count(/مسالا|ةربخلا|ةلاحلا|خيرات|لمعلا|ميلعتلا|داليملا/gu, plain) > count(/الاسم|الخبرة|الحالة|تاريخ|العمل|التعليم|الميلاد/gu, plain)) {
    const reverse = (part: string) => [...part].reverse().join('');
    plain = text.split('\n').map((line) => reverse(line).replace(/[A-Za-z0-9٠-٩@._+\-/]{2,}/gu, reverse)).join('\n').normalize('NFKC');
  }
  // Marks above the letters, stretching and the signs of direction.
  return plain.replace(/[٠-٩]/g, (d) => String(d.charCodeAt(0) - 0x660)).replace(/[۰-۹]/g, (d) => String(d.charCodeAt(0) - 0x6f0)).replace(/[\u064B-\u065F\u0640\u200B-\u200F\u202A-\u202E\u2066-\u2069]/gu, '').replace(/[^\S\n]+/gu, ' ');
}

const asName = (line: string) => { const name = line.trim(); return [...name].length > 60 || NOT_A_NAME.test(name) || !/^\p{L}[\p{L}'.-]*(?: \p{L}[\p{L}'.-]*){1,4}$/u.test(name) ? null : name; };
function nameIn(text: string): string | null {
  const labelled = /^ ?(?:الاسم(?: بالكامل| رباعي)?|full name|name) ?[:\-–] ?(.+)$/imu.exec(text);
  const name = labelled && asName(labelled[1]!);
  if (name) return name;
  // The first lines, when they look like a name and not like a heading or a job.
  return text.split('\n').map((line) => line.trim()).filter((line) => line && line !== '0').slice(0, 3).map(asName).find(Boolean) ?? null;
}

const phoneIn = (text: string) => { const found = /(?<![\d])(?:(?:\+|00)?\(?2\)?[ \-.]?)?\(?0?\)?[ \-.]?\(?1[0125](?:[ \-.()]{0,2}\d){8}(?!\d)/.exec(text); return found && `0${found[0].replace(/\D/g, '').slice(-10)}`; };

const monthOf = (word: string) => MONTHS[word] ?? MONTHS[word.slice(0, 3).toLowerCase()] ?? 0;
function birthDate(text: string, now: Date): string | null {
  const label = '(?<!\\p{L})(?:date of birth|birth ?date|d\\.?o\\.?b\\.?|born(?: on| in)?|تاريخ الميلاد|تاريخ ميلاد|مواليد)(?!\\p{L}) ?[:\\-–]?\\s*';
  const sep = ' ?[/\\-.] ?';
  const find = (rest: string) => new RegExp(label + rest, 'iu').exec(text);
  let [year, month, day] = [0, 0, 0];
  let m: RegExpExecArray | null;
  if ((m = find(`(\\d{4})${sep}(\\d{1,2})${sep}(\\d{1,2})(?!\\d)`))) [year, month, day] = [Number(m[1]), Number(m[2]), Number(m[3])];
  else if ((m = find(`(\\d{1,2})${sep}(\\d{1,2})${sep}(\\d{4})(?!\\d)`))) {
    [day, month, year] = [Number(m[1]), Number(m[2]), Number(m[3])];
    // Day then month is usual, and turned round only when nothing else fits.
    if (month > 12) [day, month] = [month, day];
  } else if ((m = find('(\\d{1,2})(?:st|nd|rd|th)?[ \\-]?(\\p{L}+)\\.?,?[ \\-]?(\\d{4})'))) [day, month, year] = [Number(m[1]), monthOf(m[2]!), Number(m[3])];
  else if ((m = find('(\\p{L}+)\\.? (\\d{1,2})(?:st|nd|rd|th)?,? ?(\\d{4})'))) [month, day, year] = [monthOf(m[1]!), Number(m[2]), Number(m[3])];
  else return null;
  const date = new Date(Date.UTC(year, month - 1, day));
  if (date.getUTCMonth() !== month - 1 || date.getUTCDate() !== day) return null;
  const age = now.getUTCFullYear() - year - (now.getUTCMonth() + 1 < month || (now.getUTCMonth() + 1 === month && now.getUTCDate() < day) ? 1 : 0);
  return age >= 15 && age <= 80 ? date.toISOString().slice(0, 10) : null;
}

/** Only a number written beside the word experience; where several differ, nothing. */
function experience(text: string): number | null {
  const found = new Set([
    /(?<![\d.])(\d{1,2}) ?\+? ?(?:years?|yrs?)\.?(?: of)?(?: \p{L}+){0,2}? experience/giu,
    /(?:years of experience|total experience|experience) ?[:\-–] ?(\d{1,2}) ?\+? ?(?:years?|yrs?)?(?![\d/.-])/giu,
    /(?:سنوات|عدد سنوات) الخبر[ةه] ?[:\-–]?\s*(\d{1,2})(?![\d/.-])/gu,
    /خبر[ةه](?: (?:لمدة|مدة|أكثر من|اكثر من))? ?[:\-–]? ?(\d{1,2}) ?\+? ?(?:سنوات|سنة|سنه|عام|أعوام|اعوام)/gu,
    /(?<![\d.])(\d{1,2}) ?\+? ?(?:سنوات|سنة|سنه|عام|أعوام|اعوام)(?: من)?(?: ال)? ?(?:خبر[ةه]|الخبر[ةه])/gu,
  ].flatMap((pattern) => [...text.matchAll(pattern)].map((match) => Number(match[1]))));
  const [years] = found;
  return found.size === 1 && years! <= 60 ? years! : null;
}

/** A value written right after its heading. */
const labelled = (text: string, label: string, values: [string, string][]) => values.find(([, pattern]) => new RegExp(`(?<!\\p{L})(?:${label}) ?[:\\-–]?\\s*(?:${pattern})(?!\\p{L}|\\s*/)`, 'iu').test(text))?.[0] ?? null;

/** The fields that are certain, and `age` where it is written without a date of birth. App\Services\HR\CvParserService. */
export function readCv(text: string, now: Date): Record<string, string | number> {
  // The phones and addresses of referees are not the applicant's.
  const own = normalize(text).split(/^\s*(?:references?|المعرفين|المعرفون|المراجع)\s*:?\s*$/imu)[0]!;
  const fields = {
    name: nameIn(own), phone: phoneIn(own), email: /[A-Za-z0-9._%+-]+@[A-Za-z0-9-]+(?:\.[A-Za-z0-9-]+)*\.[A-Za-z]{2,}/.exec(own)?.[0].toLowerCase() ?? null, date_of_birth: birthDate(own, now), experience_years: experience(own),
    marital_status: labelled(own, 'الحال[ةه] (?:الاجتماعي[ةه]|الإجتماعي[ةه])|marital status|social status', SINGLE), gender: labelled(own, 'النوع|الجنس(?!ي)|gender|sex', GENDER),
  };
  const age = fields.date_of_birth ? null : /(?<!\p{L})(?:age|السن|العمر)\s*[:\-–]?\s*(\d{2})(?!\d)/iu.exec(own)?.[1];
  return Object.fromEntries(Object.entries({ ...fields, age: age ? Number(age) : null }).filter(([, value]) => value !== null)) as Record<string, string | number>;
}
