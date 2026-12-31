import { HttpException } from '@nestjs/common';

export const NOT_FOUND_MESSAGE = 'الصفحة أو المورد غير موجود. قد يكون الرابط قديماً، أو السجل غير مدرج في هذه القائمة، أو تم حذفه.';

export class ApiError extends HttpException {
  constructor(status: number, message: string, extra: Record<string, unknown> = {}) {
    super({ message, ...extra }, status);
  }
}

export class ValidationError extends HttpException {
  /** `bag`: the form's own name, when a page has more than one. */
  constructor(errors: Record<string, string[]>, readonly bag = 'default') {
    const all = Object.values(errors).flat();
    const more = all.length - 1;
    super({ message: more > 0 ? `${all[0]} (and ${more} more error${more > 1 ? 's' : ''})` : all[0], errors }, 422);
  }
}
