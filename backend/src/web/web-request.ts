import type { Request, Response } from 'express';
import type { Account } from '../auth/users.service';
import type { Cache } from '../laravel/stores';
import type { Session } from './session';

/** One request for a screen, opened by WebService.open(). */
export interface WebRequest {
  req: Request;
  res: Response;
  session: Session;
  cache: Cache;
  account: Account | null;
  /** The account came from the "remember me" cookie, so this request signs it in. */
  remembered: boolean;
  /** scheme://host[:port] as the visitor typed it. */
  origin: string;
  ip: string;
  agent: string;
  inertia: boolean;
  /** Laravel's wantsJson() and expectsJson(). */
  wantsJson: boolean;
  expectsJson: boolean;
  /** A call with a token instead of a session: nothing of a session is kept, and every answer is JSON. */
  api?: { token: string | null; tokenId: bigint | null };
  /** How long browsers may keep this answer. Never applied to a page of someone signed in, or to an error. */
  keepFor?: string;
  /** Extra cookies to send; a null value removes the cookie. */
  cookies: Map<string, string | null>;
}
