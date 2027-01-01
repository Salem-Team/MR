import { randomBytes } from 'node:crypto';
import { access, copyFile, mkdir, readdir, readFile, rename, rm, stat, writeFile } from 'node:fs/promises';
import { dirname, resolve, sep } from 'node:path';
import { Inject, Injectable } from '@nestjs/common';
import { ENV, Env } from '../config/env';
import { context } from './context';
import { storedAs, Upload } from './uploads';

/** Laravel's "public" disk: the files that the web server shows under /storage. Every company has a folder of its own. */
@Injectable()
export class PublicFiles {
  protected readonly disk: string = 'public';
  constructor(@Inject(ENV) private readonly env: Env) {}

  /** The most that one file may weigh. */
  get maxKilobytes() { return this.env.uploadKilobytes; }
  private path(name: string) {
    const { company } = context();
    const root = resolve(this.env.web!.storagePath, 'app', ...(company ? ['tenants', company.slug] : []), this.disk);
    const path = resolve(root, name.replace(/^\/+/, ''));
    if (!path.startsWith(root + sep)) throw new Error('A file outside the storage folder');
    return path;
  }
  /** What a folder holds itself, without the folders inside it. */
  async inside(folder: string): Promise<string[]> {
    const found = await readdir(this.path(folder), { withFileTypes: true }).catch((error: NodeJS.ErrnoException) => { if (error.code === 'ENOENT') return []; throw error; });
    return found.filter((entry) => entry.isFile()).map((entry) => `${folder}/${entry.name}`);
  }
  facts = async (name: string) => { const { size, mtimeMs } = await stat(this.path(name)); return { size, changed: Math.floor(mtimeMs / 1000) }; };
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
  /** Moves a file that came with a form into a folder, under a name of our own. Returns its place there. */
  async keep(file: Upload, folder: string, name = storedAs(file)) {
    const path = this.path(`${folder}/${name}`);
    await mkdir(dirname(path), { recursive: true });
    // The temporary folder may be on another disk, where a rename does not work.
    await copyFile(file.path, `${path}.part`);
    await rename(`${path}.part`, path);
    return `${folder}/${name}`;
  }
  async remove(...names: (string | null | undefined)[]) { for (const name of names) if (name) await rm(this.path(name), { force: true }); }
}

/** Laravel's "local" disk: no address leads to these files, so each goes out through a screen that checks who asks. */
@Injectable()
export class PrivateFiles extends PublicFiles { protected override readonly disk = 'private'; }
