import { randomBytes } from 'node:crypto';
import { Injectable, Logger } from '@nestjs/common';
import { qr_codes } from '@prisma/client';
import { create } from 'qrcode';
import sharp from 'sharp';
import { context, web } from '../../common/context';
import { PublicFiles } from '../../common/public-files';
import { CalendarService } from '../calendar/calendar.service';

export type Look = Pick<qr_codes, 'size' | 'margin' | 'background_color' | 'foreground_color'>;
export const scanUrl = (id: bigint) => `${web().origin}/qr/${id}/scan`;
const rgb = (hex: string) => [1, 3, 5].map((at) => parseInt(hex.slice(at, at + 2), 16));

/** The picture: whole squares, with what is left of the size added to the margin. */
export async function draw(words: string, { size, margin, background_color, foreground_color }: Look, logo?: { file: Buffer; width: number }, level: 'H' | 'L' = 'H'): Promise<Buffer> {
  const { size: count, data } = create(words, { errorCorrectionLevel: level }).modules;
  const square = Math.floor(size / count);
  if (square < 1) throw new Error('The picture is too small for its words');
  const side = size + 2 * margin;
  const start = Math.floor((side - square * count) / 2);
  const [dark, light] = [rgb(foreground_color), rgb(background_color)];
  const pixels = Buffer.alloc(side * side * 3);
  for (let y = 0; y < side; y++) for (let x = 0; x < side; x++) {
    const [row, column] = [Math.floor((y - start) / square), Math.floor((x - start) / square)];
    const inside = row >= 0 && column >= 0 && row < count && column < count;
    pixels.set(inside && data[row * count + column] ? dark : light, (y * side + x) * 3);
  }
  const image = sharp(pixels, { raw: { width: side, height: side, channels: 3 } });
  if (logo) {
    const { width, height } = await sharp(logo.file).metadata();
    const tall = Math.min(side, Math.max(1, Math.floor((height * logo.width) / width)));
    image.composite([{ input: await sharp(logo.file).resize(logo.width, tall, { fit: 'fill' }).png().toBuffer(), left: Math.floor((side - logo.width) / 2), top: Math.floor((side - tall) / 2) }]);
  }
  return image.png().toBuffer();
}

/** The picture of each code. It holds the address of our own page, so that every scan is counted. */
@Injectable()
export class QrImages {
  private readonly log = new Logger(QrImages.name);
  constructor(private readonly files: PublicFiles, private readonly calendar: CalendarService) {}

  /** Draws the picture and keeps its name. A picture that cannot be drawn does not stop the user's work. */
  async refresh(code: qr_codes): Promise<qr_codes> {
    try {
      const logo = code.logo_path && (await this.files.has(code.logo_path)) ? { file: await this.files.read(code.logo_path), width: Math.max(40, Math.min(Math.round(code.size * 0.3), Math.round((code.size * Math.max(10, Math.min(100, code.logo_size))) / 100))) } : undefined;
      const name = `qr-codes/qr_${randomBytes(12).toString('hex')}.png`;
      await this.files.put(name, await draw(scanUrl(code.id), code, logo));
      const saved = await context().db.qr_codes.update({ where: { id: code.id }, data: { qr_image_path: name, updated_at: this.calendar.now() } });
      if (code.qr_image_path) await this.files.remove(code.qr_image_path);
      return saved;
    } catch (error) {
      this.log.error(`The picture of QR code ${code.id} was not drawn: ${String(error)}`);
      return code;
    }
  }
  /** Draws again a picture whose file was lost. */
  whole = async (code: qr_codes) => (code.qr_image_path && !(await this.files.has(code.qr_image_path)) ? this.refresh(code) : code);
}
