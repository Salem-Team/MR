import { Injectable } from '@nestjs/common';
import { NOT_FOUND_MESSAGE } from '../../common/errors';
import { every, nullable } from '../../common/fields';
import { PublicFiles } from '../../common/public-files';
import { file, kinds, maxKilobytes, namedByKind, servedAs, Upload } from '../../common/uploads';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';

/** The file that may come with a request. */
export const attachment = (kilobytes: number, ...endings: string[]) => nullable(every(file, kinds(...endings), maxKilobytes(kilobytes)));

@Injectable()
export class Attachments {
  constructor(private readonly web: WebService, private readonly files: PublicFiles) {}

  /** Keeps the file while the row is written. If that fails the file goes again, and once it is done the one it replaces does. */
  async with<T>(sent: unknown, folder: string, save: (path: string | undefined) => Promise<T>, old: string | null = null): Promise<T> {
    const path = sent instanceof Upload ? await this.files.keep(sent, folder, namedByKind(sent)) : undefined;
    let saved: T;
    try { saved = await save(path); } catch (error) { await this.files.remove(path); throw error; }
    if (path) await this.files.remove(old);
    return saved;
  }

  has = (path: string) => this.files.has(path);
  remove = (path: string | null) => this.files.remove(path);

  async download(path: string | null, name: string, missing = NOT_FOUND_MESSAGE) {
    if (!path || !(await this.files.has(path))) throw new NotFound(missing);
    const bytes = await this.files.read(path);
    return this.web.download(name, servedAs(bytes), bytes);
  }
}
/** `.pdf` of a stored file, without the dot. */
export const endingOf = (path: string | null) => /\.([^./]+)$/.exec(path ?? '')?.[1] ?? '';
