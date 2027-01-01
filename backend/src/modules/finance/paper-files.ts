import { NOT_FOUND_MESSAGE } from '../../common/errors';
import { Check } from '../../common/fields';
import type { PublicFiles } from '../../common/public-files';
import { kinds, maxKilobytes, servedAs, Upload } from '../../common/uploads';
import { NotFound } from '../../web/web-errors';
import type { WebService } from '../../web/web.service';

/** A receipt: a PDF or a picture. */
export const receipt = (kilobytes: number): Check => (value, label) => {
  const wrong = value instanceof Upload ? [kinds('pdf', 'jpg', 'jpeg', 'png')(value, label), maxKilobytes(kilobytes)(value, label)].flat().filter((message) => message !== null) as string[] : [`${label} يجب أن يكون ملفاً.`, `صيغة ملف ${label} غير مدعومة.`];
  return wrong.length ? wrong : null;
};
/** Sends a file kept with a paper. */
export async function sendFile(web: WebService, files: PublicFiles, { file_path: path, original_filename: name }: { file_path: string; original_filename: string }, inline = false) {
  if (!(await files.has(path))) throw new NotFound(NOT_FOUND_MESSAGE);
  const bytes = await files.read(path);
  return web.download(name, servedAs(bytes), bytes, { inline });
}
