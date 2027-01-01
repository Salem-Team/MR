import { randomBytes } from 'node:crypto';
import { open, readFile, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import type { NextFunction, Request, Response } from 'express';
import multer, { diskStorage } from 'multer';
import { Check, text } from './fields';

/** A file sent with a form. It waits in the temporary folder until it is kept, and is gone when the answer has been sent. */
export class Upload {
  constructor(readonly name: string, readonly path: string, readonly size: number, readonly mime: string) {}
  /** As the visitor named it. */
  get extension() { return /\.([^.\\/]+)$/.exec(this.name)?.[1] ?? ''; }
  /** By what is in it, whatever its name says. '' when unknown. */
  get kind() { return EXTENSIONS[this.mime] ?? ''; }
}

const EXTENSIONS: Record<string, string> = {
  'application/pdf': 'pdf', 'image/jpeg': 'jpg', 'image/png': 'png', 'image/gif': 'gif', 'image/webp': 'webp', 'image/svg+xml': 'svg', 'image/bmp': 'bmp', 'image/avif': 'avif', 'image/heic': 'heic', 'image/tiff': 'tif',
  'application/msword': 'doc', 'application/vnd.ms-excel': 'xls', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document': 'docx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet': 'xlsx',
  'application/vnd.openxmlformats-officedocument.presentationml.presentation': 'pptx', 'application/zip': 'zip', 'application/x-rar': 'rar', 'text/plain': 'txt', 'text/csv': 'csv', 'text/html': 'html', 'text/xml': 'xml', 'application/json': 'json',
  'video/mp4': 'mp4', 'video/webm': 'webm', 'video/quicktime': 'mov', 'video/x-m4v': 'm4v', 'audio/mpeg': 'mp3', 'audio/ogg': 'ogg', 'audio/mp4': 'm4a', 'audio/x-m4a': 'm4a', 'audio/x-wav': 'wav', 'image/vnd.dwg': 'dwg', 'application/octet-stream': 'bin', 'application/x-empty': '',
};
const OFFICE: [string, string][] = [['word/', 'wordprocessingml.document'], ['xl/', 'spreadsheetml.sheet'], ['ppt/', 'presentationml.presentation']];
const SIGNATURES: [RegExp, string][] = [
  [/^%PDF-/, 'application/pdf'], [/^\xff\xd8\xff/, 'image/jpeg'], [/^\x89PNG\r\n\x1a\n/, 'image/png'], [/^GIF8[79]a/, 'image/gif'], [/^RIFF[\s\S]{4}WEBP/, 'image/webp'], [/^RIFF[\s\S]{4}WAVE/, 'audio/x-wav'], [/^BM[\s\S]{4}\0\0\0\0/, 'image/bmp'],
  [/^(II\*\0|MM\0\*)/, 'image/tiff'], [/^Rar!\x1a\x07/, 'application/x-rar'], [/^AC10\d\d/, 'image/vnd.dwg'], [/^\x1aE\xdf\xa3[\s\S]*?webm/, 'video/webm'], [/^OggS/, 'audio/ogg'], [/^(ID3|\xff[\xfb\xf3\xf2\xfa])/, 'audio/mpeg'],
  [/^[\s\S]{4}ftypavi[fs]/, 'image/avif'], [/^[\s\S]{4}ftyp(heic|heix|mif1|hevc)/, 'image/heic'], [/^[\s\S]{4}ftypqt {2}/, 'video/quicktime'], [/^[\s\S]{4}ftypM4A /, 'audio/x-m4a'], [/^[\s\S]{4}ftypM4V/, 'video/x-m4v'], [/^[\s\S]{4}ftyp/, 'video/mp4'],
];

/** The type by the first bytes, as PHP's fileinfo tells it for the kinds the system accepts. A name or a header sent with the file proves nothing. */
export function typeOf(head: Buffer): string {
  if (!head.length) return 'application/x-empty';
  const bytes = head.toString('latin1');
  const known = SIGNATURES.find(([pattern]) => pattern.test(bytes));
  if (known) return known[1];
  if (/^PK(\x03\x04|\x05\x06)/.test(bytes)) {
    const office = bytes.includes('[Content_Types].xml') || bytes.includes('_rels/.rels') ? OFFICE.find(([folder]) => bytes.includes(folder)) : undefined;
    return office ? `application/vnd.openxmlformats-officedocument.${office[1]}` : 'application/zip';
  }
  // The two old Office formats share a container; the name of the stream inside tells them apart.
  if (bytes.startsWith('\xd0\xcf\x11\xe0\xa1\xb1\x1a\xe1')) return /W\0o\0r\0d\0D\0o\0c/.test(bytes) ? 'application/msword' : 'application/vnd.ms-excel';
  if (head.includes(0)) return 'application/octet-stream';
  const words = head.toString('utf8').trimStart();
  if (/^(<\?xml[^>]*>\s*)?(<!--[\s\S]*?-->\s*)*(<!DOCTYPE svg[^>]*>\s*)?<svg[\s>]/i.test(words)) return 'image/svg+xml';
  if (/^<(!doctype html|html|head|body|script)/i.test(words)) return 'text/html';
  if (words.startsWith('<?xml')) return 'text/xml';
  return 'text/plain';
}

/** The type a stored file is sent with. */
export const servedAs = (bytes: Buffer) => { const type = typeOf(bytes.subarray(0, 65_536)); return type.startsWith('text/') ? `${type}; charset=utf-8` : type; };

/** Laravel's Str::random(). */
export const randomName = (length: number) => { let name = ''; while (name.length < length) name += randomBytes(length).toString('base64').replace(/[^a-zA-Z0-9]/g, ''); return name.slice(0, length); };
/** Files under these names would run as a page of ours when opened. */
const RUNS = /^(x?html?|shtml|svgz?|xml|m?js|php\d?|phtml|phar)$/i;
/** Its own ending, unless that would make the web server show it as a page. */
export const storedAs = (file: Upload) => { const ending = RUNS.test(file.extension) ? file.kind || 'bin' : file.extension; return `${Math.floor(Date.now() / 1000)}_${randomName(10)}${ending && `.${ending}`}`; };

/** What a web server may run. No form takes these, whatever it asks for. */
const BLOCKED = /^(php\d*|phtml|phps|pht|phar|htaccess)$/i;

/** As Laravel names a file it stores, by what is in it. */
export const namedByKind = (file: Upload) => { const { kind } = file; return `${randomName(40)}${kind && `.${RUNS.test(kind) ? 'bin' : kind}`}`; };

/** Enough for the stream names of an old Office file. A new one lists what is in it at its end. */
const HEAD = 65_536;
async function read(file: Express.Multer.File): Promise<Upload> {
  const handle = await open(file.path);
  try {
    const part = async (from: number) => { const { buffer, bytesRead } = await handle.read(Buffer.alloc(HEAD), 0, HEAD, from); return buffer.subarray(0, bytesRead); };
    const head = await part(0);
    const bytes = head.toString('latin1', 0, 2) === 'PK' && file.size > HEAD ? Buffer.concat([head, await part(Math.max(HEAD, file.size - HEAD))]) : head;
    // A folder in the name is dropped, as PHP does.
    return new Upload(file.originalname.split(/[\\/]/).at(-1)!, file.path, file.size, typeOf(bytes));
  } finally { await handle.close(); }
}

/** photos[], files[f_1][] and rows[2][receipt] land where PHP puts them. */
function place(body: Record<string, unknown>, field: string, file: Upload) {
  const keys = [/^[^[]*/.exec(field)![0], ...[...field.matchAll(/\[([^\]]*)\]/g)].map((part) => part[1]!)];
  if (keys.some((key) => ['__proto__', 'constructor', 'prototype'].includes(key))) return;
  let at = body as Record<string, unknown> | unknown[];
  for (const [i, key] of keys.entries()) {
    const name = key === '' ? String(Array.isArray(at) ? at.length : Object.keys(at).length) : key;
    const box = at as Record<string, unknown>;
    if (i === keys.length - 1) { box[name] = file; return; }
    if (box[name] === null || typeof box[name] !== 'object' || box[name] instanceof Upload) box[name] = keys[i + 1] === '' ? [] : {};
    at = box[name] as Record<string, unknown>;
  }
}

/** Reads a form with files into req.body, each file at its field's place. */
export function uploads(maxBytes: number) {
  const take = multer({
    storage: diskStorage({ destination: tmpdir(), filename: (_req, _file, done) => done(null, `mr-upload-${randomBytes(16).toString('hex')}`) }),
    limits: { fileSize: maxBytes, files: 60, fields: 2000, fieldNestingDepth: 6 }, defParamCharset: 'utf8',
  }).any();
  return (req: Request, res: Response, next: NextFunction) => {
    if (!/^multipart\/form-data/i.test(req.get('content-type') ?? '')) return next();
    take(req, res, (error: unknown) => {
      if (error) {
        const tooBig = (error as { code?: string }).code?.startsWith('LIMIT_');
        res.status(tooBig ? 413 : 400).json({ message: tooBig ? 'الملفات المرسلة أكبر من المسموح.' : 'تعذّر قراءة الملفات المرسلة. حاول مرة أخرى.' });
        return;
      }
      const files = (req.files ?? []) as Express.Multer.File[];
      res.on('close', () => { for (const file of files) void rm(file.path, { force: true }).catch(() => undefined); });
      // Browsers send forms with files as POST only; the form says what it means.
      const body = (req.body ??= {}) as Record<string, unknown>;
      const meant = text(body._method).toUpperCase();
      if (req.method === 'POST' && ['PUT', 'PATCH', 'DELETE'].includes(meant)) req.method = meant;
      Promise.all(files.map(read)).then((read) => {
        if (read.some((file) => BLOCKED.test(file.extension.trim()))) { res.status(422).json({ message: 'نوع الملف غير مسموح برفعه.' }); return; }
        for (const [i, file] of read.entries()) place(body, files[i]!.fieldname, file);
        next();
      }, next);
    });
  };
}

// Checks.
export const file: Check = (value, label) => (value instanceof Upload ? null : `يرجى إرفاق ملف صالح في ${label}.`);
const UNKNOWN_KIND = (label: string) => `صيغة ملف ${label} غير مدعومة.`;
const same = (kinds: string[], kind: string) => kinds.includes(kind) || (kind === 'jpg' && kinds.includes('jpeg')) || (kind === 'jpeg' && kinds.includes('jpg'));
/** By what is in the file: Laravel's `mimes`. */
export const kinds = (...allowed: string[]): Check => (value, label) => (value instanceof Upload && same(allowed, value.kind) && !/^(php\d?|phtml|phar)$/i.test(value.extension) ? null : UNKNOWN_KIND(label));
/** By its name: Laravel's `extensions`, for drawings that no signature tells apart. */
export const named = (...allowed: string[]): Check => (value, label) => (value instanceof Upload && allowed.includes(value.extension.toLowerCase()) ? null : UNKNOWN_KIND(label));
/** Laravel's `image`: no SVG, which can carry a script. */
export const image: Check = (value, label) => (value instanceof Upload && ['jpg', 'png', 'gif', 'bmp', 'webp', 'avif', 'heic'].includes(value.kind) ? null : `${label} يجب أن يكون صورة.`);
export const maxKilobytes = (max: number): Check => (value, label) => (value instanceof Upload && value.size / 1024 > max ? `يجب ألا يتجاوز حجم ${label} ${max} كيلوبايت.` : null);
/** A drawing may carry a script, which would run when its file is opened by itself. */
export const plainDrawing: Check = async (value) => (value instanceof Upload && value.kind === 'svg' && /<(script|foreignObject|iframe|embed|object)|\son\w+\s*=|javascript:|<!ENTITY/i.test((await readFile(value.path)).toString('utf8')) ? 'ملف SVG يحتوي على أوامر برمجية. احفظه كصورة PNG أو ارفع نسخة بدونها.' : null);
