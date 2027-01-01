import { ArgumentsHost, Catch, ExceptionFilter, HttpException, Logger } from '@nestjs/common';
import type { Response } from 'express';
import { WebService } from '../web/web.service';
import { inContext } from './context';
import { NOT_FOUND_MESSAGE } from './errors';

@Catch()
export class ErrorFilter implements ExceptionFilter {
  private readonly log = new Logger('Error');

  constructor(private readonly web: WebService) {}

  async catch(error: unknown, host: ArgumentsHost): Promise<void> {
    const res = host.switchToHttp().getResponse<Response>();
    if (res.headersSent) {
      this.log.error(error instanceof Error ? error.stack : String(error));
      res.destroy();
      return;
    }
    if (inContext()?.web) {
      try {
        return await this.web.fail(error);
      } catch (inner) {
        this.log.error(inner instanceof Error ? inner.stack : String(inner));
        res.status(503).type('html').send('<!DOCTYPE html><html dir="rtl" lang="ar"><meta charset="utf-8"><title>الخدمة غير متاحة</title><p>النظام غير متاح الآن. حاول مرة أخرى بعد قليل.</p></html>');
        return;
      }
    }
    if (error instanceof HttpException) {
      const body = error.getResponse();
      res.status(error.getStatus()).json(error.getStatus() === 404 ? { message: NOT_FOUND_MESSAGE } : typeof body === 'string' ? { message: body } : body);
      return;
    }
    this.log.error(error instanceof Error ? error.stack : String(error));
    res.status(500).json({ message: 'Server Error' });
  }
}
