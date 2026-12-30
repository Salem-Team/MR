import { ArgumentsHost, Catch, ExceptionFilter, HttpException, Logger } from '@nestjs/common';
import type { Response } from 'express';

export const NOT_FOUND_MESSAGE = 'الصفحة أو المورد غير موجود. قد يكون الرابط قديماً، أو السجل غير مدرج في هذه القائمة، أو تم حذفه.';

export class ApiError extends HttpException {
  constructor(status: number, message: string, extra: Record<string, unknown> = {}) {
    super({ message, ...extra }, status);
  }
}

export class ValidationError extends HttpException {
  constructor(errors: Record<string, string[]>) {
    const all = Object.values(errors).flat();
    const more = all.length - 1;
    super({ message: more > 0 ? `${all[0]} (and ${more} more error${more > 1 ? 's' : ''})` : all[0], errors }, 422);
  }
}

@Catch()
export class ErrorFilter implements ExceptionFilter {
  private readonly log = new Logger('Error');

  catch(error: unknown, host: ArgumentsHost): void {
    const res = host.switchToHttp().getResponse<Response>();
    if (error instanceof HttpException) {
      const body = error.getResponse();
      res.status(error.getStatus()).json(error.getStatus() === 404 ? { message: NOT_FOUND_MESSAGE } : typeof body === 'string' ? { message: body } : body);
      return;
    }
    this.log.error(error instanceof Error ? error.stack : String(error));
    res.status(500).json({ message: 'Server Error' });
  }
}
