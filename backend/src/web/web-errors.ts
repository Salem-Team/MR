/** abort(403): the visitor sees the reason, if there is one, and stays on the page after a form. */
export class Refused extends Error {}
/** A missing permission: the visitor sees the standard "not allowed" screen. */
export class Denied extends Error {}
export class NotSignedIn extends Error {}
export class PageExpired extends Error {}
export class NotFound extends Error {}
export class TooManyRequests extends Error {
  constructor(readonly limit: number) { super('Too Many Attempts.'); }
}
/** Stops the request and sends the visitor somewhere else. */
export class RedirectTo extends Error {
  constructor(readonly path: string, readonly flash: Record<string, string> = {}) { super(path); }
}
/** Signed out just now because the account was closed. */
export class AccountDisabled extends Error {}
