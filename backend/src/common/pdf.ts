import { execFile } from 'node:child_process';
import { randomUUID } from 'node:crypto';
import { existsSync } from 'node:fs';
import { mkdir, mkdtemp, readFile, rm, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';
import { promisify } from 'node:util';
import { Inject, Injectable, Logger } from '@nestjs/common';
import { ENV, Env } from '../config/env';
import type { Html } from './html';

const run = promisify(execFile);
const PLACES = ['/opt/chromium-pdf-hs/chrome-headless-shell', '/usr/bin/google-chrome-stable', '/usr/bin/google-chrome', '/usr/bin/chromium-browser', '/usr/bin/chromium'];
/** Prints one at a time beyond this: each takes a few hundred megabytes. */
const TOGETHER = 3;
/** The last one waits for the fonts inside the page: without it about one print in four came out with most of its words missing. */
const FLAGS = ['--headless', '--no-sandbox', '--disable-gpu', '--disable-dev-shm-usage', '--disable-crash-reporter', '--disable-background-networking', '--disable-component-update', '--disable-sync', '--no-pdf-header-footer', '--virtual-time-budget=10000'];

/** Prints a page to PDF with Chromium, as App\Support\Pdf\ChromiumPdfRenderer does. Laravel's second engine (DomPDF) is not here, so the server must have Chromium. */
@Injectable()
export class PdfPrinter {
  private readonly log = new Logger('PDF');
  private busy = 0;
  private readonly waiting: (() => void)[] = [];
  constructor(@Inject(ENV) private readonly env: Env) {}

  private get binary() { const { binary } = this.env.pdf; return binary ? (existsSync(binary) ? binary : null) : PLACES.find((place) => existsSync(place)) ?? null; }

  /** null when it could not be made; the reason is in the log. */
  async print(page: Html | string, { landscape = false } = {}): Promise<Buffer | null> {
    const { binary } = this;
    if (!binary || !this.env.pdf.enabled) { this.log.warn('Chromium was not found: no PDF can be made'); return null; }
    if (this.busy >= TOGETHER) await new Promise<void>((go) => this.waiting.push(go));
    this.busy++;
    const folder = await mkdtemp(join(tmpdir(), 'mr-pdf-'));
    try {
      const home = join(folder, 'home');
      await mkdir(home);
      const [source, target] = [join(folder, `${randomUUID()}.html`), join(folder, 'out.pdf')];
      const css = `<style>@page { size: A4 ${landscape ? 'landscape' : 'portrait'}; margin: 10mm 8mm 12mm; }</style>`;
      const text = String(page);
      const end = text.search(/<\/head>/i);
      await writeFile(source, end < 0 ? css + text : text.slice(0, end) + css + text.slice(end));
      await run(binary, [...FLAGS, `--crash-dumps-dir=${home}`, `--user-data-dir=${join(home, 'profile')}`, `--print-to-pdf=${target}`, pathToFileURL(source).href], {
        timeout: this.env.pdf.timeout * 1000, killSignal: 'SIGKILL', env: { ...process.env, HOME: home, XDG_CONFIG_HOME: home, XDG_CACHE_HOME: home, TMPDIR: home },
      });
      const bytes = await readFile(target);
      return bytes.length ? bytes : null;
    } catch (error) {
      this.log.error(`Chromium: ${(error as Error).message.slice(0, 800)}`);
      return null;
    } finally {
      this.busy--;
      this.waiting.shift()?.();
      await rm(folder, { recursive: true, force: true }).catch(() => undefined);
    }
  }
}
