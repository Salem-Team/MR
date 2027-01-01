// Reads the text of a CV in a thread of its own: a broken or hostile file may keep it busy for ever, and then only the thread is stopped.
import { parentPort, workerData } from 'node:worker_threads';
import { CFB as Container } from 'xlsx';

const CFB = Container as { read: (bytes: Buffer, options: { type: 'buffer' }) => object; find: (zip: object, path: string) => { content: Uint8Array } | null };
// It has no form for `import` under this project's module settings.
// eslint-disable-next-line @typescript-eslint/no-require-imports
const { extractText, getDocumentProxy } = require('unpdf') as { extractText: (pdf: unknown, options: { mergePages: true }) => Promise<{ text: string }>; getDocumentProxy: (bytes: Uint8Array, options: object) => Promise<unknown> };
const MAX_XML_BYTES = 10 * 1024 * 1024;
const MAX_PART_BYTES = 50 * 1024 * 1024;

const pdfText = async (bytes: Buffer) => (await extractText(await getDocumentProxy(new Uint8Array(bytes), { isEvalSupported: false, verbosity: 0 }), { mergePages: true })).text;

const ENTITIES: Record<string, string> = { lt: '<', gt: '>', quot: '"', apos: "'", amp: '&' };
function docxText(bytes: Buffer): string {
  // The size a file claims is read before it is unpacked: a small one can unpack to gigabytes.
  for (let at = bytes.indexOf('PK\x01\x02', 0, 'latin1'); at >= 0; at = bytes.indexOf('PK\x01\x02', at + 4, 'latin1')) if (bytes.length >= at + 28 && bytes.readUInt32LE(at + 24) > MAX_PART_BYTES) throw new Error('Too large');
  const zip = CFB.read(bytes, { type: 'buffer' });
  if (!CFB.find(zip, '/word/document.xml')) throw new Error('Not a Word file');
  // The personal details are often in the header of the page.
  return ['header1', 'header2', 'header3', 'document'].map((name) => {
    const part = CFB.find(zip, `/word/${name}.xml`);
    if (!part) return '';
    if (part.content.length > MAX_XML_BYTES) throw new Error('Too large');
    return `${Buffer.from(part.content).toString('utf8').replace(/<\/w:p>|<w:br\b[^>]*>/g, '\n').replace(/<w:tab\b[^>]*>/g, ' ').replace(/<[^>]*>/g, '')
      .replace(/&(?:#x([\da-f]+)|#(\d+)|(\w+));/gi, (whole, hex?: string, decimal?: string, name?: string) => (name ? ENTITIES[name] ?? whole : String.fromCodePoint(Math.min(hex ? parseInt(hex, 16) : Number(decimal), 0x10ffff))))}\n`;
  }).join('');
}

const { bytes, word } = workerData as { bytes: Uint8Array; word: boolean };
void (async () => parentPort!.postMessage(word ? docxText(Buffer.from(bytes)) : await pdfText(Buffer.from(bytes))))();
