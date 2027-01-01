import type { Prisma } from '@prisma/client';

/** Waits until every other transaction that gave this name is done. For "the last number plus one", which two at once would both make. */
export const inTurn = (tx: Prisma.TransactionClient, name: string) => tx.$executeRaw`select pg_advisory_xact_lock(hashtext(${name}))`;
/** Taken before any account is locked and before an entry is numbered, always in this order, so that two postings never wait for each other. */
export const booksInTurn = (tx: Prisma.TransactionClient) => inTurn(tx, 'journal_entries');
