import { randomBytes } from 'node:crypto';
import { access, mkdir, readFile, rename, rm, writeFile } from 'node:fs/promises';
import { dirname, resolve, sep } from 'node:path';
import { Inject, Injectable } from '@nestjs/common';
import { ENV, Env } from '../config/env';
import { context } from './context';

/** Laravel's "public" disk: the files that the web server shows under /storage. Every company has a folder of its own. */
@Injectable()
export class PublicFiles {
  constructor(@Inject(ENV) private readonly env: Env) {}

  private path(name: string) {
    const { company } = context();
    const root = resolve(this.env.web!.storagePath, 'app', ...(company ? ['tenants', company.slug] : []), 'public');
    const path = resolve(root, name.replace(/^\/+/, ''));
    if (!path.startsWith(root + sep)) throw new Error('A file outside the storage folder');
    return path;
  }
  has = (name: string) => access(this.path(name)).then(() => true, () => false);
  read = (name: string) => readFile(this.path(name));
  /** Written beside its place first, so nobody is served half a file. */
  async put(name: string, body: Buffer) {
    const path = this.path(name);
    const part = `${path}.${randomBytes(6).toString('hex')}`;
    await mkdir(dirname(path), { recursive: true });
    await writeFile(part, body);
    await rename(part, path);
  }
  async remove(...names: (string | null | undefined)[]) { for (const name of names) if (name) await rm(this.path(name), { force: true }); }
}
